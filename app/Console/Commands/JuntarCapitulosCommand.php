<?php

namespace App\Console\Commands;

use App\Models\Concursos\MaterialAnotacao;
use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialGrifoQuestao;
use App\Models\Concursos\MaterialLacuna;
use App\Services\Concursos\Livro\Documento;
use App\Services\Concursos\Livro\GrifosQuestoes;
use App\Services\Concursos\Livro\TeoriaPorNome;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Junta um capítulo duplicado do resumo na teoria certa:
 *   php artisan concursos:juntar-capitulos 1070 52
 * O texto do <de> vai para o fim do <para> (numa seção "Complementos — <título>", títulos um nível
 * abaixo), com grifos, anotações e pedidos "Faltou no resumo". O <de> fica vazio e ligado ao <para>
 * (teoria_id), mantendo as questões dele — assim elas aparecem na aba "Onde erro" da teoria.
 * Sem <para>: só mostra se há teoria de mesmo nome. Faz backup dos dois antes.
 */
class JuntarCapitulosCommand extends Command
{
    protected $signature = 'concursos:juntar-capitulos {de : id do capítulo duplicado} {para? : id do capítulo de teoria}';

    protected $description = 'Junta um capítulo duplicado do resumo no capítulo de teoria certo';

    public function handle(Documento $documento, GrifosQuestoes $grifos, TeoriaPorNome $porNome): int
    {
        $de = MaterialCapitulo::find((int) $this->argument('de'));
        if (! $de) {
            $this->error('Capítulo de origem não existe.');

            return self::FAILURE;
        }
        $para = $this->argument('para') ? MaterialCapitulo::find((int) $this->argument('para')) : null;
        if (! $para) {
            $sugestao = $porNome->achar($de);
            $this->line($sugestao
                ? "Teoria de mesmo nome: #{$sugestao->id} · {$sugestao->titulo}\n  php artisan concursos:juntar-capitulos {$de->id} {$sugestao->id}"
                : 'Nenhuma teoria de mesmo nome; informe o id do destino.');

            return $sugestao ? self::SUCCESS : self::FAILURE;
        }
        if ($de->id === $para->id || $de->material_id !== $para->material_id) {
            $this->error('Origem e destino devem ser capítulos diferentes do mesmo material.');

            return self::FAILURE;
        }

        $this->backup($de);
        $this->backup($para);

        DB::connection('concursos_pgsql')->transaction(function () use ($de, $para, $documento, $grifos) {
            $origem = $documento->limpar($de->conteudo)['content'] ?? [];
            $origem = array_values(array_filter($origem, fn ($no) => ! (($no['type'] ?? '') === 'paragraph' && empty($no['content']))));
            if ($origem) {
                $origem = array_map(function ($no) {
                    if (($no['type'] ?? '') === 'heading') {
                        $no['attrs']['level'] = min(6, (int) ($no['attrs']['level'] ?? 3) + 1);
                    }

                    return $no;
                }, $origem);
                $doc = $documento->limpar($para->conteudo);
                $doc['content'][] = ['type' => 'heading', 'attrs' => ['level' => 3], 'content' => [['type' => 'text', 'text' => 'Complementos — ' . $de->titulo]]];
                array_push($doc['content'], ...$origem);
                $para->update(['conteudo' => $doc, 'texto' => $documento->texto($doc)]);
            }

            MaterialAnotacao::where('capitulo_id', $de->id)->update(['capitulo_id' => $para->id]);
            MaterialGrifoQuestao::where('capitulo_id', $de->id)->update(['capitulo_id' => $para->id]);
            MaterialLacuna::where('capitulo_id', $de->id)->update(['capitulo_id' => $para->id]);
            MaterialCapitulo::where('teoria_id', $de->id)->update(['teoria_id' => $para->id]);
            $de->update(['conteudo' => Documento::vazio(), 'texto' => '', 'teoria_id' => $para->id]);

            $para->refresh();
            $grifos->aplicar($para, $documento->limpar($para->conteudo), $para->anotacoes()->get(), salvar: true);
        });

        $this->info("Cap. {$de->id} «{$de->titulo}» juntado em {$para->id} «{$para->titulo}».");

        return self::SUCCESS;
    }

    private function backup(MaterialCapitulo $cap): void
    {
        $dir = storage_path('espelho-drive/concursos/backups/juntar-capitulos-' . now()->format('Y-m-d'));
        File::ensureDirectoryExists($dir);
        File::put("{$dir}/cap-{$cap->id}-" . now()->format('His') . '.json', json_encode([
            'capitulo' => $cap->getAttributes(),
            'anotacoes' => $cap->anotacoes()->get()->toArray(),
            'grifo_questoes' => MaterialGrifoQuestao::where('capitulo_id', $cap->id)->get()->toArray(),
            'lacunas' => MaterialLacuna::where('capitulo_id', $cap->id)->get()->toArray(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
