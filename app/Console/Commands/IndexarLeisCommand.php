<?php

namespace App\Console\Commands;

use App\Services\Concursos\Leis\IndiceLeis;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Refaz o índice de pesquisa das normas federais da cópia local do acervo (número, ano, ementa).
 *   php artisan concursos:indexar-leis
 */
class IndexarLeisCommand extends Command
{
    protected $signature = 'concursos:indexar-leis';

    protected $description = 'Indexa as normas federais da cópia local do acervo ctresb/leis para a pesquisa da página de Leis.';

    public function handle(IndiceLeis $indice): int
    {
        $inicio = microtime(true);
        try {
            $total = $indice->reconstruir(function (string $tipo, int $feitos) {
                $this->line("  {$tipo}: {$feitos}");
            });
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info(sprintf('%s normas indexadas em %ds → %s', number_format($total, 0, ',', '.'), microtime(true) - $inicio, $indice->arquivo()));

        return self::SUCCESS;
    }
}
