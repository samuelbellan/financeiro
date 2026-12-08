<?php

namespace App\Console\Commands;

use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialAnexo;
use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialQuestao;
use App\Services\Concursos\HtmlComentario;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Importa no material as questões lidas de um PDF de caderno (scripts/concursos/pdf_questoes.py):
 *   php artisan concursos:importar-questoes-pdf storage/concursos/o-que-cai/ctbga/cpc48/questoes.json
 *       --material=ctbga --capitulo="CPC 48 - Instrumentos Financeiros" --secao=tcpc48 --prefixo=cpc
 *
 * Chave de cada questão = <prefixo><nº no caderno com 3 dígitos> (cpc001...). As imagens [[IMG img/x.jpg]]
 * viram anexos do material e entram no HTML do enunciado/alternativas. Reimportar pula as chaves que já
 * existem; com --atualizar reescreve o texto delas (menos as que o aluno editou), sem mexer nas tentativas.
 */
class ImportarQuestoesPdfCommand extends Command
{
    protected $signature = 'concursos:importar-questoes-pdf {arquivo : questoes.json do pdf_questoes.py}
        {--material= : slug do material}
        {--capitulo= : título exato do capítulo do resumo}
        {--secao= : chave da seção de questões (criada se não existir)}
        {--titulo= : título da seção nova (padrão: "Caderno · <nome do caderno>")}
        {--prefixo= : prefixo das chaves das questões}
        {--atualizar : reescreve enunciado/alternativas das que já existem}';

    protected $description = 'Importa as questões de um caderno em PDF (com as tabelas em imagem) para a área de questões de um material.';

    public function handle(): int
    {
        $arquivo = (string) $this->argument('arquivo');
        $arquivo = is_file($arquivo) ? $arquivo : base_path($arquivo);
        $dados = is_file($arquivo) ? json_decode((string) file_get_contents($arquivo), true) : null;
        foreach (['material', 'capitulo', 'secao', 'prefixo'] as $op) {
            if (! $this->option($op)) {
                $this->error("Falta --{$op}.");

                return self::FAILURE;
            }
        }
        if (! is_array($dados['questoes'] ?? null)) {
            $this->error('JSON inválido: esperava {caderno, questoes: [...]} do pdf_questoes.py.');

            return self::FAILURE;
        }
        $material = Material::where('slug', $this->option('material'))->first();
        $cap = $material ? MaterialCapitulo::where('material_id', $material->id)->where('titulo', $this->option('capitulo'))->first() : null;
        if (! $cap) {
            $this->error($material ? 'Capítulo não encontrado: '.$this->option('capitulo') : 'Material não encontrado: '.$this->option('material'));

            return self::FAILURE;
        }
        $pasta = dirname($arquivo);
        $prefixo = (string) $this->option('prefixo');
        $secaoChave = (string) $this->option('secao');

        $r = DB::connection('concursos_pgsql')->transaction(function () use ($dados, $material, $cap, $pasta, $prefixo, $secaoChave) {
            $secao = $material->secoes()->firstOrCreate(['chave' => $secaoChave], [
                'titulo' => $this->option('titulo') ?: 'Caderno · '.($dados['caderno'] ?? $secaoChave),
                'origem' => 'Caderno em PDF: '.($dados['caderno'] ?? '').' ('.count($dados['questoes']).' questões)',
                'ordem' => (int) $material->secoes()->max('ordem') + 1,
            ]);
            $r = ['novas' => 0, 'atualizadas' => 0, 'puladas' => 0, 'sem_gabarito' => 0];
            $existentes = MaterialQuestao::where('material_id', $material->id)->where('chave', 'like', $prefixo.'%')->get()->keyBy('chave');

            foreach ($dados['questoes'] as $i => $q) {
                if (empty($q['gabarito'])) {
                    $r['sem_gabarito']++;

                    continue;
                }
                $chave = $prefixo.str_pad((string) $q['num'], 3, '0', STR_PAD_LEFT);
                $atual = $existentes[$chave] ?? null;
                if ($atual && (! $this->option('atualizar') || $atual->original_questao !== null)) {
                    $r['puladas']++;

                    continue;
                }
                $tipo = $q['tipo'] === 'CE' ? 'CE' : 'ME';
                [$enun, $enunHtml] = $this->comImagens((string) $q['enunciado'], $material, $secaoChave, $pasta);
                $alts = null;
                $altsHtml = null;
                if ($tipo === 'ME') {
                    foreach ($q['alternativas'] ?? [] as $a) {
                        [$texto, $html] = $this->comImagens((string) $a['texto'], $material, $secaoChave, $pasta);
                        $alts[] = ['letra' => $a['letra'], 'texto' => $texto];
                        if ($html !== null) {
                            $altsHtml[$a['letra']] = $html;
                        }
                    }
                }
                $campos = [
                    'origem' => $q['origem'] ?? null, 'assunto' => mb_substr((string) ($q['assunto'] ?? ''), 0, 500) ?: null,
                    'tipo' => $tipo, 'enunciado' => $enun, 'enunciado_html' => $enunHtml,
                    'alternativas' => $alts, 'alternativas_html' => $altsHtml, 'gabarito' => strtoupper($q['gabarito'])[0],
                ];
                if ($atual) {
                    $atual->update($campos);
                    $r['atualizadas']++;
                } else {
                    MaterialQuestao::create($campos + [
                        'material_id' => $material->id, 'chave' => $chave, 'secao_id' => $secao->id,
                        'capitulo_id' => $cap->id, 'ordem' => $i + 1,
                    ]);
                    $r['novas']++;
                }
            }

            return $r + ['secao' => $secao->chave];
        });

        $this->info("Seção {$r['secao']}: {$r['novas']} novas, {$r['atualizadas']} atualizadas, {$r['puladas']} já existiam"
            .($r['sem_gabarito'] ? ", {$r['sem_gabarito']} sem gabarito (fora)" : '').'.');

        return self::SUCCESS;
    }

    /**
     * Texto com [[IMG img/x.jpg]] → [texto puro com "[tabela]", HTML com <img> do anexo] (HTML null se não há imagem).
     *
     * @return array{0: string, 1: ?string}
     */
    private function comImagens(string $texto, Material $material, string $secao, string $pasta): array
    {
        if (! str_contains($texto, '[[IMG')) {
            return [trim($texto), null];
        }
        $partes = preg_split('/\s*(\[\[IMG [^\]]+\]\])\s*/u', $texto, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $html = '';
        $puro = [];
        foreach ($partes as $p) {
            if (preg_match('/^\[\[IMG (\S+?)(?: \S+)?\]\]$/', $p, $m)) {
                $html .= '<p><img src="'.$this->anexo($m[1], $material, $secao, $pasta).'" alt="tabela da questão"></p>';
                $puro[] = '[tabela]';
            } elseif (trim($p) !== '') {
                $html .= HtmlComentario::deTexto(trim($p));
                $puro[] = trim($p);
            }
        }

        return [implode("\n", $puro), HtmlComentario::limpar($html)];
    }

    /** Copia a imagem para os anexos do material (uma vez por arquivo da seção) e devolve a URL. */
    private function anexo(string $relativo, Material $material, string $secao, string $pasta): string
    {
        $nome = "{$secao} ".basename($relativo);
        $anexo = MaterialAnexo::where('material_id', $material->id)->where('nome', $nome)->first();
        if (! $anexo) {
            $origem = $pasta.DIRECTORY_SEPARATOR.$relativo;
            if (! is_file($origem)) {
                throw new \RuntimeException("Imagem não encontrada: {$origem}");
            }
            $caminho = "concursos/anexos/{$material->user_id}/{$secao}-".basename($relativo);
            Storage::disk('local')->put($caminho, file_get_contents($origem));
            $anexo = MaterialAnexo::create([
                'material_id' => $material->id, 'caminho' => $caminho, 'nome' => $nome,
                'mime' => str_ends_with(strtolower($relativo), '.png') ? 'image/png' : 'image/jpeg', 'tamanho' => filesize($origem),
            ]);
        }

        return route('concursos.material.anexos.show', $anexo, false);
    }
}
