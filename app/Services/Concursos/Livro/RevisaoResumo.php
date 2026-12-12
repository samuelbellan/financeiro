<?php

namespace App\Services\Concursos\Livro;

use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialAnotacao;
use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialGrifoQuestao;
use App\Models\Concursos\MaterialLacuna;
use App\Models\Concursos\MaterialQuestao;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Revisão do resumo a partir do fim de uma bateria de questões (botão "Revisar o resumo").
 *
 * 1. registrar(): as erradas viram pedidos "verificar" e as marcadas com "📌 Faltou no resumo" já são
 *    pedidos "faltou" (material_lacunas). Devolve o prompt para colar no Antigravity.
 * 2. O agente (skill revisar-resumo) lê os pedidos (concursos:lacunas --ids --json) e o capítulo de
 *    teoria (--ler), e escreve um JSON de resposta, uma entrada por pedido:
 *      coberto    → o resumo já cobre: só liga a questão a um trecho que já está lá;
 *      completado → acrescenta o detalhe que faltou numa seção que já existe;
 *      escrito    → escreve uma seção nova.
 * 3. aplicar(): faz backup do capítulo, insere o markdown, grifa o trecho ligado à questão (marca "l…",
 *    que concursos:importar-grifos não apaga) e marca o pedido como resolvido.
 */
class RevisaoResumo
{
    public const DESFECHOS = ['coberto', 'completado', 'escrito'];

    public function __construct(
        private readonly Documento $documento,
        private readonly Grifador $grifador,
        private readonly GrifosQuestoes $grifos,
    ) {}

    /**
     * @param  list<int>  $erradas  questões erradas na bateria
     * @param  list<int>  $questoes  todas as questões da bateria (para achar as "📌 Faltou no resumo")
     * @return array{ids: list<int>, novos: int, faltou: int, verificar: int, sem_teoria: int, prompt: ?string}
     */
    public function registrar(Material $material, array $erradas, array $questoes): array
    {
        $erradas = array_values(array_unique(array_map('intval', $erradas)));
        $questoes = array_values(array_unique(array_merge(array_map('intval', $questoes), $erradas)));
        $existentes = MaterialLacuna::whereIn('questao_id', $questoes)->get()->keyBy('questao_id');
        $novos = 0;
        $qs = MaterialQuestao::with('capitulo')->where('material_id', $material->id)->whereKey($erradas)->get();
        foreach ($qs as $q) {
            if ($existentes->has($q->id)) {
                continue; // já pedido (faltou/verificar) ou já resolvido
            }
            $existentes[$q->id] = MaterialLacuna::create([
                'material_id' => $material->id, 'questao_id' => $q->id,
                'capitulo_id' => MaterialLacuna::teoriaDa($q), 'tipo' => 'verificar',
            ]);
            $novos++;
        }
        $pendentes = $existentes->filter(fn (MaterialLacuna $l) => $l->resolvida_em === null && $l->material_id === $material->id)
            ->sortBy('id')->values();
        $ids = $pendentes->pluck('id')->all();

        return [
            'ids' => $ids,
            'novos' => $novos,
            'faltou' => $pendentes->where('tipo', 'faltou')->count(),
            'verificar' => $pendentes->where('tipo', 'verificar')->count(),
            'sem_teoria' => $pendentes->whereNull('capitulo_id')->count(),
            'prompt' => $ids ? self::prompt($ids) : null,
        ];
    }

    public static function prompt(array $ids): string
    {
        $lista = implode(',', $ids);

        return 'Use a skill revisar-resumo para conferir no resumo os pedidos ' . $lista
            . ' (questões que errei ou marquei "Faltou no resumo" na bateria). Comece por: php artisan concursos:lacunas --ids=' . $lista . ' --json';
    }

    /** O capítulo em texto, um bloco por linha, para o agente ver o que já está lá e onde encaixar. */
    public function ler(MaterialCapitulo $cap): string
    {
        $linhas = ["# Cap. {$cap->id} · {$cap->titulo}", ''];
        foreach ($this->documento->limpar($cap->conteudo)['content'] ?? [] as $no) {
            $txt = $this->documento->texto(['content' => [$no]]);
            if ($txt === '') {
                continue;
            }
            $linhas[] = match ($no['type'] ?? '') {
                'heading' => "\n" . str_repeat('#', max(1, ($no['attrs']['level'] ?? 2) - 1)) . ' ' . $txt,
                'bulletList', 'orderedList' => implode("\n", array_map(fn ($l) => '- ' . $l, explode("\n", $txt))),
                'blockquote' => implode("\n", array_map(fn ($l) => '> ' . $l, explode("\n", $txt))),
                default => $txt,
            };
        }

        return implode("\n", $linhas) . "\n";
    }

    /**
     * Aplica a resposta do agente.
     *
     * @param  array{pedidos: list<array>}  $resposta
     * @return list<string> uma linha por pedido (feito ou recusado, com o motivo)
     */
    public function aplicar(array $resposta): array
    {
        $saida = [];
        $comBackup = [];
        foreach ($resposta['pedidos'] ?? [] as $p) {
            $id = (int) ($p['id'] ?? 0);
            try {
                $saida[] = "#{$id}: " . $this->aplicarUm($p, $comBackup);
            } catch (RuntimeException $e) {
                $saida[] = "#{$id}: RECUSADO — {$e->getMessage()}";
            }
        }

        return $saida;
    }

    private function aplicarUm(array $p, array &$comBackup): string
    {
        $lacuna = MaterialLacuna::with('questao.ultimaTentativa')->find((int) ($p['id'] ?? 0));
        if (! $lacuna) {
            throw new RuntimeException('pedido não existe');
        }
        if ($lacuna->resolvida_em) {
            throw new RuntimeException('já resolvido (' . $lacuna->resolucao . ')');
        }
        $desfecho = (string) ($p['desfecho'] ?? '');
        if (! in_array($desfecho, self::DESFECHOS, true)) {
            throw new RuntimeException('desfecho deve ser ' . implode(', ', self::DESFECHOS));
        }
        $capId = (int) ($p['capitulo_id'] ?? $lacuna->capitulo_id);
        $cap = $capId ? MaterialCapitulo::find($capId) : null;
        if ($cap?->teoria_id) {
            $cap = MaterialCapitulo::find($cap->teoria_id) ?? $cap; // capítulo de questões: escreve na teoria dele
        }
        if (! $cap) {
            throw new RuntimeException('sem capítulo de teoria: informe capitulo_id');
        }
        $trecho = trim((string) ($p['trecho'] ?? ''));
        if ($trecho === '') {
            throw new RuntimeException('falta o trecho a grifar');
        }
        $md = trim((string) ($p['markdown'] ?? ''));
        if ($desfecho !== 'coberto' && $md === '') {
            throw new RuntimeException("desfecho {$desfecho} precisa de markdown");
        }

        return DB::connection('concursos_pgsql')->transaction(function () use ($lacuna, $cap, $p, $desfecho, $trecho, $md, &$comBackup) {
            $doc = $this->documento->limpar($cap->conteudo);
            if ($md !== '') {
                [$pos] = $this->posicao($doc, $p);
                array_splice($doc['content'], $pos, 0, $this->documento->deMarkdown($md));
            }
            $marca = 'l' . substr(md5(Str::lower(preg_replace('/\s+/u', ' ', $trecho))), 0, 12);
            [$doc, $usada] = $this->grifador->grifar($doc, $this->semMarkdown($trecho), $marca, 'amarelo');
            if ($usada === null) {
                throw new RuntimeException('trecho não achado no capítulo (copie literalmente, sem ** nem marcadores, de um só parágrafo/título/item): “' . Str::limit($trecho, 80) . '”');
            }

            if (! isset($comBackup[$cap->id])) {
                $this->backup($cap);
                $comBackup[$cap->id] = true;
            }
            $q = $lacuna->questao;
            $ult = $q->ultimaTentativa;
            $letra = $ult && ! $ult->acertou && $q->tipo !== 'CE' ? strtoupper(substr((string) $ult->resposta, 0, 1)) ?: null : null;
            $porQue = trim((string) ($p['por_que'] ?? '')) ?: null;
            MaterialGrifoQuestao::updateOrCreate(
                ['capitulo_id' => $cap->id, 'marca' => $usada, 'questao_id' => $q->id],
                ['letra' => $letra, 'por_que' => $porQue ? Str::limit($porQue, 990, '…') : null],
            );
            $existente = MaterialAnotacao::where('capitulo_id', $cap->id)->where('marca', $usada)->first();
            MaterialAnotacao::updateOrCreate(
                ['capitulo_id' => $cap->id, 'marca' => $usada],
                ['cor' => $existente->cor ?? 'amarelo', 'trecho' => $existente->trecho ?? Str::limit($trecho, 1990, ''), 'nota' => $existente->nota ?? ''],
            );
            $cap->update(['conteudo' => $doc, 'texto' => $this->documento->texto($doc)]);
            $cap->refresh();
            $this->grifos->aplicar($cap, $this->documento->limpar($cap->conteudo), $cap->anotacoes()->get(), salvar: true);

            $onde = trim((string) ($p['onde'] ?? '')) ?: ("cap. {$cap->id} · " . ($this->secaoDo($doc, $usada) ?? $cap->titulo));
            $lacuna->update(['resolvida_em' => now(), 'resolucao' => Str::limit($onde, 250, ''), 'desfecho' => $desfecho, 'capitulo_id' => $cap->id]);

            return "{$desfecho} — {$onde} (Q" . ($q->id_externo ?: $q->id) . ')';
        });
    }

    /**
     * Onde inserir: "na_secao" (fim da seção com esse título), "depois_de" (logo após o bloco com esse
     * texto) ou, sem nenhum dos dois, no fim do capítulo.
     *
     * @return array{0: int, 1: ?string} [índice em content, título da seção para o "onde"]
     */
    private function posicao(array $doc, array $p): array
    {
        $nos = $doc['content'] ?? [];
        $norm = fn (string $t) => Str::lower(preg_replace('/\s+/u', ' ', trim($t)));
        if ($secao = trim((string) ($p['na_secao'] ?? ''))) {
            foreach ($nos as $i => $no) {
                if (($no['type'] ?? '') === 'heading' && str_contains($norm($this->documento->texto(['content' => [$no]])), $norm($this->semMarkdown($secao)))) {
                    $nivel = $no['attrs']['level'] ?? 2;
                    for ($j = $i + 1; $j < count($nos); $j++) {
                        if (($nos[$j]['type'] ?? '') === 'heading' && ($nos[$j]['attrs']['level'] ?? 2) <= $nivel) {
                            break;
                        }
                    }

                    return [$j, $this->documento->texto(['content' => [$no]])];
                }
            }
            throw new RuntimeException("seção não achada: “{$secao}”");
        }
        if ($depois = trim((string) ($p['depois_de'] ?? ''))) {
            foreach ($nos as $i => $no) {
                if (str_contains($norm($this->documento->texto(['content' => [$no]])), $norm($this->semMarkdown($depois)))) {
                    return [$i + 1, null];
                }
            }
            throw new RuntimeException('bloco não achado para depois_de: “' . Str::limit($depois, 80) . '”');
        }

        return [count($nos), null];
    }

    /** Título da seção onde está o grifo (o último título antes do bloco que o contém). */
    private function secaoDo(array $doc, string $marca): ?string
    {
        $titulo = null;
        $agulha = '"id":"' . $marca . '"';
        foreach ($doc['content'] ?? [] as $no) {
            if (($no['type'] ?? '') === 'heading') {
                $titulo = $this->documento->texto(['content' => [$no]]);
            }
            if (str_contains(json_encode($no, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $agulha)) {
                return $titulo;
            }
        }

        return null;
    }

    /** Tira **, * e marcadores de título/lista, para casar com o texto do livro. */
    private function semMarkdown(string $t): string
    {
        $t = preg_replace('/^\s*(#{1,4}|[-*]|\d+[.)])\s+/u', '', $t);

        return trim(str_replace(['**', '[[', ']]'], '', preg_replace('/(?<![*\w])\*([^*\s][^*]*)\*(?!\*)/u', '$1', $t)));
    }

    private function backup(MaterialCapitulo $cap): void
    {
        $dir = storage_path('espelho-drive/concursos/backups/revisao-resumo-' . now()->format('Y-m-d'));
        File::ensureDirectoryExists($dir);
        File::put("{$dir}/cap-{$cap->id}-" . now()->format('His') . '.json', json_encode([
            'capitulo_id' => $cap->id, 'titulo' => $cap->titulo, 'conteudo' => $cap->conteudo,
            'anotacoes' => $cap->anotacoes()->get()->toArray(),
            'grifo_questoes' => MaterialGrifoQuestao::where('capitulo_id', $cap->id)->get()->toArray(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
