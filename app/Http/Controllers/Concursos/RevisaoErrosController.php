<?php

namespace App\Http\Controllers\Concursos;

use App\Http\Controllers\Controller;
use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialQuestao;
use App\Models\Concursos\MaterialRodada;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Revisão de um caderno nos moldes da Guruja ("refaça as que errou, começando pelas desse assunto"):
 * uma rodada com os erros do caderno primeiro (no TEC ou no app) e, em seguida, as questões dos mesmos
 * assuntos, de outros cadernos, que ainda erro.
 */
class RevisaoErrosController extends Controller
{
    public function __invoke(Request $request, Material $material, string $caderno): RedirectResponse
    {
        abort_unless($material->user_id === $request->user()->id, 404);
        $todas = MaterialQuestao::with(['secao', 'tentativas'])->where('material_id', $material->id)->get()
            ->sortBy(fn ($q) => sprintf('%05d-%05d', $q->secao?->ordem ?? 0, $q->ordem))->values();
        $doCaderno = $todas->filter(fn ($q) => collect($q->cadernos_tec ?? [])->contains('id', $caderno))->values();
        abort_if($doCaderno->isEmpty(), 404);
        $nome = collect($doCaderno->first()->cadernos_tec)->firstWhere('id', $caderno)['nome'] ?? $caderno;

        // ?so=bateria: só os erros do caderno (revisão mais curta); sem ele, + os do mesmo assunto que ainda erro.
        $soBateria = $request->query('so') === 'bateria';
        $ids = $soBateria
            ? self::erradasDoCaderno($doCaderno, $caderno)->pluck('id')->map(fn ($id) => (int) $id)->all()
            : self::ordem($todas, $doCaderno, $caderno);
        if ($ids === []) {
            return back()->with('status', $soBateria ? 'Você não errou nenhuma questão deste caderno.' : 'Você não errou nenhuma questão deste caderno nem dos assuntos dele.');
        }

        // Recarregar ou clicar de novo volta para a mesma rodada enquanto as questões forem as mesmas.
        $titulo = mb_substr('Erros · ' . $nome . ($soBateria ? '' : ' + mesmo assunto'), 0, 250);
        $abertas = MaterialRodada::where('material_id', $material->id)->where('user_id', $request->user()->id)
            ->where('tipo', 'montada')->whereNull('terminada_em')->where('titulo', $titulo)->get();
        $rodada = $abertas->first(fn (MaterialRodada $r) => array_map('intval', $r->questoes ?? []) === $ids);
        if (!$rodada) {
            $abertas->filter(fn (MaterialRodada $r) => !$r->tentativas()->exists())->each->delete();
            $rodada = MaterialRodada::create([
                'material_id' => $material->id,
                'user_id' => $request->user()->id,
                'caderno_tec' => null,
                'titulo' => $titulo,
                'questoes' => $ids,
                'tipo' => 'montada',
                'modo' => 'estudo',
            ]);
        }

        return redirect()->route('concursos.material.rodada', [$material, $rodada]);
    }

    /**
     * Ids na ordem da revisão: as erradas do caderno (errou nele no TEC ou errou alguma vez no app),
     * depois as dos mesmos assuntos que ainda erro (última resposta errada), assunto por assunto.
     *
     * @return list<int>
     */
    public static function ordem(Collection $todas, Collection $doCaderno, string $caderno): array
    {
        $erradas = self::erradasDoCaderno($doCaderno, $caderno);
        $assuntos = $erradas->map(fn ($q) => $q->assuntoTec())->filter()->unique()->values();
        $jaVao = $erradas->pluck('id')->flip();
        $mesmoAssunto = $todas
            ->filter(fn ($q) => !$jaVao->has($q->id) && $assuntos->contains($q->assuntoTec()) && self::aindaErro($q))
            ->sortBy(fn ($q) => $assuntos->search($q->assuntoTec()))
            ->values();

        return $erradas->concat($mesmoAssunto)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** As do caderno que errei nele (TEC) ou alguma vez no app, na ordem recebida. */
    public static function erradasDoCaderno(Collection $doCaderno, string $caderno): Collection
    {
        return $doCaderno->filter(fn ($q) => !empty(collect($q->cadernos_tec)->firstWhere('id', $caderno)['errou'])
            || $q->tentativas->contains('acertou', false))->values();
    }

    private static function aindaErro(MaterialQuestao $q): bool
    {
        $ultima = $q->tentativas->sortBy('id')->last();

        return $ultima ? !$ultima->acertou : $q->resultado_tec === 'errada';
    }
}
