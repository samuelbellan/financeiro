<?php

namespace App\Services\Concursos;

use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialQuestao;
use App\Models\User;
use App\Services\GeminiCota;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * Comentário e trechos errados das questões em lote, sem esperar o aluno responder:
 *  - pelo Antigravity: exportar() grava lotes JSON em storage/concursos/preparo/lotes, a skill
 *    comentarios-pendentes escreve as respostas em .../respostas e importar() salva no banco;
 *  - pela API, de madrugada: processarApi() usa só os modelos Lite (cota grátis de 500/dia por
 *    conta) e para quando a cota de todas as chaves acaba.
 * As duas frentes começam pelas questões já respondidas, depois as da revisão (caixas 1 a 3).
 */
class PreparoLotes
{
    /** Modelos do lote noturno: os Flash (20/dia) ficam para quando o aluno está respondendo. */
    public const MODELOS_LOTE = ['gemini-3.5-flash-lite', 'gemini-3.1-flash-lite'];

    public const CACHE_ULTIMA = 'concursos:preparo:ultima-api';

    public function __construct(
        private ComentarioGemini $comentario,
        private TrechosErrados $trechos,
        private PreparoQuestao $preparo,
    ) {}

    public static function pasta(string $sub = ''): string
    {
        $base = config('concursos.preparo_dir') ?: storage_path('concursos/preparo');

        return $base . ($sub === '' ? '' : '/' . $sub);
    }

    public static function dono(?string $quem = null): ?User
    {
        return $quem === null
            ? User::where('is_owner', true)->orderBy('id')->first()
            : User::where(ctype_digit($quem) ? 'id' : 'email', $quem)->first();
    }

    /** O que falta na questão: 'comentario' e/ou 'trechos'. */
    public static function falta(MaterialQuestao $q): array
    {
        return array_keys(array_filter([
            'comentario' => PreparoQuestao::faltaComentario($q),
            'trechos' => PreparoQuestao::faltaTrechos($q),
        ]));
    }

    /**
     * Questões com algo a fazer, na ordem de prioridade.
     *
     * @return Collection<int, MaterialQuestao>
     */
    public function pendentes(User $user, array $pular = [], ?int $limite = null): Collection
    {
        $materiais = Material::where('user_id', $user->id)->pluck('id');
        $saida = collect();
        $consulta = MaterialQuestao::whereIn('material_id', $materiais)
            ->when($pular, fn ($w) => $w->whereNotIn('id', $pular))
            ->withExists(['tentativas as respondida' => fn ($t) => $t->where('user_id', $user->id)])
            ->orderByDesc('respondida')
            ->orderByRaw('case when caixa between 1 and 3 then 0 else 1 end')
            ->orderBy('material_id')->orderBy('secao_id')->orderBy('ordem')->orderBy('id');
        foreach ($consulta->lazy(500) as $q) {
            if (self::falta($q)) {
                $saida->push($q);
                if ($limite !== null && $saida->count() >= $limite) {
                    break;
                }
            }
        }

        return $saida;
    }

    /** @return array{comentario: int, trechos: int, questoes: int} */
    public function contagem(User $user): array
    {
        $c = ['comentario' => 0, 'trechos' => 0, 'questoes' => 0];
        foreach ($this->pendentes($user) as $q) {
            foreach (self::falta($q) as $f) {
                $c[$f]++;
            }
            $c['questoes']++;
        }

        return $c;
    }

    /** Ids que estão em lotes do Antigravity ainda sem resposta (a API não mexe neles). */
    public static function idsEmLote(): array
    {
        $ids = [];
        foreach (File::glob(self::pasta('lotes') . '/lote-*.json') as $arq) {
            foreach (json_decode((string) File::get($arq), true)['questoes'] ?? [] as $item) {
                $ids[] = (int) ($item['id'] ?? 0);
            }
        }

        return $ids;
    }

    /** @return array{lotes: int, respostas: int} */
    public static function situacaoArquivos(): array
    {
        return [
            'lotes' => count(File::glob(self::pasta('lotes') . '/lote-*.json')),
            'respostas' => count(File::glob(self::pasta('respostas') . '/*.json')),
        ];
    }

    /**
     * Grava até $lotes lotes novos de $tamanho questões (as que já estão num lote aberto ficam de fora).
     *
     * @return array{lotes: int, questoes: int}
     */
    public function exportar(User $user, int $lotes = 10, int $tamanho = 25): array
    {
        File::ensureDirectoryExists(self::pasta('lotes'));
        File::ensureDirectoryExists(self::pasta('respostas'));
        $questoes = $this->pendentes($user, self::idsEmLote(), $lotes * $tamanho);
        $num = collect(File::glob(self::pasta('lotes') . '/lote-*.json'))
            ->merge(File::glob(self::pasta('importadas') . '/lote-*.json'))
            ->map(fn ($f) => (int) preg_replace('/\D/', '', basename($f)))->max() ?? 0;
        $feitos = 0;
        foreach ($questoes->chunk(max(1, $tamanho)) as $parte) {
            $num++;
            $feitos++;
            File::put(sprintf('%s/lote-%04d.json', self::pasta('lotes'), $num), json_encode(
                ['lote' => $num, 'questoes' => $parte->map(fn ($q) => self::item($q))->values()],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ));
        }

        return ['lotes' => $feitos, 'questoes' => $questoes->count()];
    }

    /**
     * Lotes para REESCREVER o comentário de todas as questões de um caderno do TEC (o que já existe
     * é trocado na importação). Ficam de fora o comentário escrito pelo aluno e o que já está num
     * lote aberto. O lote leva "substituir": true; a skill comentarios-pendentes sabe o que fazer.
     *
     * @return array{lotes: int, questoes: int, caderno: ?string}
     */
    public function exportarCaderno(User $user, string $caderno, int $tamanho = 25): array
    {
        File::ensureDirectoryExists(self::pasta('lotes'));
        File::ensureDirectoryExists(self::pasta('respostas'));
        $materiais = Material::where('user_id', $user->id)->pluck('id');
        $pular = array_flip(self::idsEmLote());
        $nome = null;
        $questoes = collect();
        $consulta = MaterialQuestao::whereIn('material_id', $materiais)->whereNotNull('cadernos_tec')
            ->orderBy('material_id')->orderBy('secao_id')->orderBy('ordem')->orderBy('id');
        foreach ($consulta->lazy(500) as $q) {
            $c = collect($q->cadernos_tec ?? [])->first(fn ($c) => (string) ($c['id'] ?? '') === $caderno);
            if (!$c) {
                continue;
            }
            $nome ??= $c['nome'] ?? null;
            if (!isset($pular[$q->id]) && $q->comentario_fonte !== 'aluno') {
                $questoes->push($q);
            }
        }
        $num = collect(File::glob(self::pasta('lotes') . '/lote-*.json'))
            ->merge(File::glob(self::pasta('importadas') . '/lote-*.json'))
            ->map(fn ($f) => (int) preg_replace('/\D/', '', basename($f)))->max() ?? 0;
        $feitos = 0;
        foreach ($questoes->chunk(max(1, $tamanho)) as $parte) {
            $num++;
            $feitos++;
            File::put(sprintf('%s/lote-%04d.json', self::pasta('lotes'), $num), json_encode([
                'lote' => $num,
                'substituir' => true,
                'caderno' => ['id' => $caderno, 'nome' => $nome],
                'questoes' => $parte->map(fn ($q) => self::item($q, substituir: true))->values(),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        return ['lotes' => $feitos, 'questoes' => $questoes->count(), 'caderno' => $nome];
    }

    /** Uma questão no lote: os dados e só as tarefas que faltam (no modo substituir, sempre o comentário). */
    public static function item(MaterialQuestao $q, bool $substituir = false): array
    {
        $ce = $q->tipo === 'CE';
        $falta = self::falta($q);
        if ($substituir && !in_array('comentario', $falta, true)) {
            array_unshift($falta, 'comentario');
        }
        $marcou = ComentarioGemini::marcou($q);
        $gab = $ce ? ($q->gabarito === 'C' ? 'CERTO' : 'ERRADO') : $q->gabarito;

        return array_filter([
            'id' => $q->id,
            'fazer' => $falta,
            'tipo' => $ce ? 'Certo/Errado' : 'Múltipla escolha',
            'prova' => $q->origem,
            'assunto' => $q->assunto,
            'enunciado' => $q->enunciado,
            'alternativas' => $ce ? null : array_map(fn ($a) => ['letra' => $a['letra'], 'texto' => $a['texto']], $q->alternativas ?? []),
            'gabarito' => $gab,
            'aluno_marcou' => $marcou,
            'desatualizada' => str_contains((string) $q->comentario, 'desatualizada') ?: null,
            'anotacoes_do_caderno' => ComentarioGemini::semComentarioReal($q->comentario) ? null : mb_substr((string) $q->comentario, 0, 1500),
            'comentario_atual' => $substituir && $q->comentario_html
                ? mb_substr(trim(html_entity_decode(strip_tags(preg_replace('/<\/(p|li|blockquote|h\d)>/i', "\n", $q->comentario_html)))), 0, 2500)
                : null,
            'roteiro_comentario' => in_array('comentario', $falta, true) ? trim(ComentarioGemini::roteiro($q)) : null,
            'erradas' => in_array('trechos', $falta, true) ? ($ce ? ['E'] : array_keys(TrechosErrados::textosErrados($q))) : null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Lê as respostas em .../respostas e salva comentário e trechos. Respostas lidas vão para
     * .../importadas, junto do lote. Só preenche o que ainda falta (não apaga o que já existe).
     *
     * @return array{arquivos: int, comentarios: int, trechos: int, ignoradas: int, erros: list<string>}
     */
    public function importar(User $user): array
    {
        $materiais = Material::where('user_id', $user->id)->pluck('id');
        $r = ['arquivos' => 0, 'comentarios' => 0, 'trechos' => 0, 'ignoradas' => 0, 'erros' => []];
        File::ensureDirectoryExists(self::pasta('importadas'));
        foreach (File::glob(self::pasta('respostas') . '/*.json') as $arq) {
            $txt = preg_replace('/^\s*```(?:json)?\s*|\s*```\s*$/', '', (string) File::get($arq));
            $json = json_decode($txt, true);
            if (!is_array($json['questoes'] ?? null)) {
                $r['erros'][] = basename($arq) . ': não é um JSON com "questoes" (' . json_last_error_msg() . ')';
                continue;
            }
            // A marca "substituir" vem do lote gravado pelo app (não da resposta), para a resposta não trocar o que não devia.
            $loteArq = isset($json['lote']) ? sprintf('%s/lote-%04d.json', self::pasta('lotes'), (int) $json['lote']) : null;
            $substituir = $loteArq && File::exists($loteArq) && !empty(json_decode((string) File::get($loteArq), true)['substituir']);
            foreach ($json['questoes'] as $resp) {
                $q = MaterialQuestao::whereIn('material_id', $materiais)->find((int) ($resp['id'] ?? 0));
                if (!$q) {
                    $r['ignoradas']++;
                    continue;
                }
                $md = trim((string) ($resp['comentario'] ?? ''));
                $pode = $substituir ? $q->comentario_fonte !== 'aluno' : PreparoQuestao::faltaComentario($q);
                if ($md !== '' && $pode) {
                    ComentarioGemini::salvarMarkdown($q, $md, 'Antigravity · lote ' . ($json['lote'] ?? basename($arq, '.json')) . ($substituir ? ' (refeito)' : ''));
                    $r['comentarios']++;
                }
                if (is_array($resp['itens'] ?? null) && $resp['itens'] && PreparoQuestao::faltaTrechos($q)) {
                    TrechosErrados::aplicar($q, $resp['itens']);
                    $r['trechos']++;
                }
            }
            $r['arquivos']++;
            $nome = basename($arq);
            File::move($arq, self::pasta('importadas') . '/resposta-' . $nome);
            $lote = $loteArq ?? self::pasta('lotes') . '/' . $nome;
            if (File::exists($lote)) {
                File::move($lote, self::pasta('importadas') . '/' . basename($lote));
            }
        }

        return $r;
    }

    /**
     * Lote pela API: vai preparando até acabar a cota dos modelos Lite, chegar o horário ou o máximo.
     *
     * @param  callable(string): void|null  $avisar
     * @return array{comentarios: int, trechos: int, falhas: int, motivo: string}
     */
    public function processarApi(User $user, int $max = 0, ?\DateTimeInterface $ate = null, int $pausa = 2, ?callable $avisar = null): array
    {
        $r = ['comentarios' => 0, 'trechos' => 0, 'falhas' => 0, 'motivo' => 'acabaram as pendências'];
        $comentario = $this->comentario->usarModelos(self::MODELOS_LOTE, reserva: false);
        $trechos = $this->trechos->usarModelos(self::MODELOS_LOTE, reserva: false);
        $seguidas = 0;
        foreach ($this->pendentes($user, self::idsEmLote()) as $q) {
            if (!GeminiCota::temCota(self::MODELOS_LOTE)) {
                $r['motivo'] = 'acabou a cota dos modelos Lite em todas as chaves';
                break;
            }
            if ($ate !== null && now() >= $ate) {
                $r['motivo'] = 'chegou o horário de parar';
                break;
            }
            if ($max > 0 && $r['comentarios'] + $r['trechos'] >= $max) {
                $r['motivo'] = "chegou ao máximo de {$max}";
                break;
            }
            if ($seguidas >= 5) {
                $r['motivo'] = '5 falhas seguidas (Gemini fora do ar?)';
                break;
            }
            foreach (self::falta($q) as $tarefa) {
                $ok = $this->preparo->comTrava($q, $tarefa, fn () => $tarefa === 'trechos'
                    ? (PreparoQuestao::faltaTrechos($q) ? $trechos->para($q) !== null && !PreparoQuestao::faltaTrechos($q->refresh()) : true)
                    : (PreparoQuestao::faltaComentario($q) ? $comentario->gerar($q) !== null : true));
                if ($ok) {
                    $r[$tarefa === 'trechos' ? 'trechos' : 'comentarios']++;
                    $seguidas = 0;
                } else {
                    $r['falhas']++;
                    $seguidas++;
                }
                $avisar && $avisar("questão {$q->id}: {$tarefa} " . ($ok ? 'ok' : 'falhou'));
                if ($pausa > 0) {
                    sleep($pausa);
                }
            }
        }
        Cache::forever(self::CACHE_ULTIMA, $r + ['em' => now()->toIso8601String()]);
        Log::info('Preparo em lote pela API: ' . json_encode($r, JSON_UNESCAPED_UNICODE));

        return $r;
    }
}
