<?php

namespace App\Http\Controllers\Concursos;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

/**
 * Botão "Cadernos novos do TEC": liga o receptor local (scripts/concursos/receptor_tec.py) se ele
 * ainda não estiver ouvindo e abre a página de dados do TEC com #vigia-tec, onde a extensão
 * scripts/concursos/extensao-tec roda o vigia. Igual ao scripts/concursos/tec-cadernos-novos.bat.
 */
class TecVigiaController extends Controller
{
    public const PORTA = 8765;

    public function iniciar(): RedirectResponse
    {
        if (! $this->receptorLigado()) {
            $this->ligarReceptor();
        }
        $pasta = (int) config('concursos.tec.pasta', 5145567);

        return redirect()->away("https://www.tecconcursos.com.br/api/pastas-cadernos/{$pasta}/subpastas/itens#vigia-tec");
    }

    private function receptorLigado(): bool
    {
        $s = @fsockopen('127.0.0.1', self::PORTA, $erro, $msg, 1);
        if ($s) {
            fclose($s);

            return true;
        }

        return false;
    }

    private function ligarReceptor(): void
    {
        $script = base_path('scripts/concursos/receptor_tec.py');
        $raiz = base_path('storage/concursos/tec');
        if (PHP_OS_FAMILY === 'Windows') {
            // "start" solta o processo do pedido; a janela minimizada mostra o que o receptor está fazendo.
            pclose(popen('start "Receptor TEC" /min python -I "' . $script . '" --raiz "' . $raiz . '" --importar', 'r'));
        } else {
            exec('nohup python3 -I ' . escapeshellarg($script) . ' --raiz ' . escapeshellarg($raiz) . ' --importar > /dev/null 2>&1 &');
        }
    }
}
