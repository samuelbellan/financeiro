<?php

namespace App\Http\Controllers\Concursos;

use App\Http\Controllers\Controller;
use App\Services\Concursos\Busca\PciConcursos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/** Busca de concursos abertos no Brasil, com mapa interativo (dados do PCI Concursos). */
class BuscaController extends Controller
{
    public function index(): View
    {
        return view('concursos.busca.index', ['estados' => PciConcursos::ESTADOS]);
    }

    public function dados(Request $request, PciConcursos $pci): JsonResponse
    {
        $forcar = false;
        if ($request->boolean('atualizar')) {
            // Uma raspagem forçada a cada 10 minutos por pessoa, para não martelar o PCI.
            $forcar = RateLimiter::attempt('concursos-busca:'.$request->user()->id, 1, fn () => true, 600);
        }

        return response()->json($pci->lista($forcar));
    }
}
