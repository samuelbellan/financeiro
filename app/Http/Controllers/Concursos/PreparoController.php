<?php

namespace App\Http\Controllers\Concursos;

use App\Http\Controllers\Controller;
use App\Services\Concursos\PreparoLotes;
use App\Services\GeminiCota;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Comentários e trechos errados em lote: quanto falta, lotes para o Antigravity (preparar/importar)
 * e o lote pela API (o mesmo da madrugada, sob demanda).
 */
class PreparoController extends Controller
{
    public function index(Request $request, PreparoLotes $lotes): View
    {
        $user = $request->user();
        $contagem = Cache::remember("concursos:preparo:contagem:{$user->id}", now()->addMinutes(10), fn () => $lotes->contagem($user));

        $cota = [];
        foreach (array_unique([...PreparoLotes::MODELOS_LOTE, 'gemini-3.5-flash', 'gemini-3.6-flash']) as $modelo) {
            foreach (GeminiCota::chaves() as $chave) {
                $cota[] = ['modelo' => $modelo, 'chave' => GeminiCota::rotulo($chave), 'esgotado' => GeminiCota::esgotado($modelo, $chave)];
            }
        }

        return view('concursos.material.preparo', [
            'contagem' => $contagem,
            'arquivos' => PreparoLotes::situacaoArquivos(),
            'cota' => $cota,
            'ultima' => Cache::get(PreparoLotes::CACHE_ULTIMA),
            'rodando' => Cache::has('concursos:preparo:api-rodando'),
            'pasta' => PreparoLotes::pasta(),
        ]);
    }

    public function exportar(Request $request, PreparoLotes $lotes): RedirectResponse
    {
        $dados = $request->validate(['lotes' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $r = $lotes->exportar($request->user(), (int) ($dados['lotes'] ?? 10));
        $this->esquecer($request);

        return back()->with('status', $r['lotes']
            ? "{$r['questoes']} questões em {$r['lotes']} lote(s). Agora cole no Antigravity a frase abaixo."
            : 'Nada novo para exportar: o que falta já está em lotes abertos.');
    }

    public function importar(Request $request, PreparoLotes $lotes): RedirectResponse
    {
        $r = $lotes->importar($request->user());
        $this->esquecer($request);
        $msg = "{$r['arquivos']} resposta(s) importada(s): {$r['comentarios']} comentários e {$r['trechos']} marcações de trechos.";
        if ($r['erros']) {
            $msg .= ' Recusadas: ' . implode('; ', $r['erros']);
        }

        return back()->with('status', $msg);
    }

    /** Roda o lote pela API agora, num processo à parte (a página não espera). */
    public function api(Request $request): RedirectResponse
    {
        if (Cache::has('concursos:preparo:api-rodando')) {
            return back()->with('status', 'O lote pela API já está rodando.');
        }
        $log = storage_path('logs/preparo-api.log');
        $cmd = 'php "' . base_path('artisan') . '" concursos:preparo-api --user=' . (int) $request->user()->id;
        if (PHP_OS_FAMILY === 'Windows') {
            pclose(popen('start "Preparo das questoes" /min cmd /c "' . $cmd . ' >> "' . $log . '" 2>&1"', 'r'));
        } else {
            exec($cmd . ' >> ' . escapeshellarg($log) . ' 2>&1 &');
        }
        sleep(1); // o comando marca "rodando" ao começar

        return back()->with('status', 'Lote pela API iniciado: roda até a cota dos modelos Lite acabar. Acompanhe recarregando esta página.');
    }

    private function esquecer(Request $request): void
    {
        Cache::forget("concursos:preparo:contagem:{$request->user()->id}");
    }
}
