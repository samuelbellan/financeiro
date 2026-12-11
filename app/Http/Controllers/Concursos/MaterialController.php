<?php

namespace App\Http\Controllers\Concursos;

use App\Http\Controllers\Controller;
use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialPonto;
use App\Models\Concursos\MaterialQuestao;
use App\Models\Concursos\MaterialRodada;
use App\Services\Concursos\DesempenhoQuestoes;
use App\Services\Concursos\PainelRevisoes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Material de resumo: a estante (um livro por matéria) e a situação dos pontos de erro
 * ("errei de novo", ainda erro/revisando/dominado). O livro em si fica no LivroController.
 * Cada aluno só vê o próprio.
 */
class MaterialController extends Controller
{
    /** Aba Resumos: só a estante de livros (um por matéria). */
    public function index(Request $request): View
    {
        $materiais = Material::where('user_id', $request->user()->id)->orderBy('titulo')->get();
        $capitulos = MaterialCapitulo::whereIn('material_id', $materiais->pluck('id'))
            ->whereNull('parent_id')->selectRaw('material_id, count(*) as n')->groupBy('material_id')->pluck('n', 'material_id');

        return view('concursos.material.index', compact('materiais', 'capitulos'));
    }

    /** Aba Revisões: cadernos que entraram e foram feitos por último, desempenho, matérias e a semana. */
    public function revisoes(Request $request, PainelRevisoes $painel): View
    {
        $userId = $request->user()->id;
        $materiais = Material::where('user_id', $userId)->orderBy('titulo')->get();
        $porId = $materiais->keyBy('id');

        // Situação calculada pelas questões (última resposta no app ou no TEC + caixa da fila).
        $questoes = DesempenhoQuestoes::prepararUltima(MaterialQuestao::with('tentativas')->whereIn('material_id', $materiais->pluck('id'))
            ->get(['id', 'material_id', 'resultado_tec', 'caixa', 'revisar_em', 'cadernos_tec', 'created_at']));
        $porMaterial = $questoes->groupBy('material_id');
        $contagens = $porMaterial->map(fn ($qs) => $qs->countBy(fn ($q) => $q->estado())->all() + ['hoje' => $qs->filter(fn ($q) => $q->naFilaHoje())->count(), 'total' => $qs->count()]);
        $desempenho = $porMaterial->map(fn ($qs) => DesempenhoQuestoes::linha($qs));

        $cadernos = $painel->cadernos($questoes, $porId);
        $adicionados = $painel->adicionados($cadernos);
        $feitos = $painel->feitos($cadernos, $questoes);
        $semana = $painel->semana($userId, $cadernos, $questoes, $porId, min(520, max(0, $request->integer('semana'))));
        $emAndamento = MaterialRodada::emAndamento($userId);
        // Domingo: lembrete da releitura das confusões anotadas na semana (só as ainda não relidas).
        $releitura = now()->isSunday() ? \App\Models\Concursos\MaterialTentativa::where('user_id', $userId)
            ->where('acertou', false)->whereNull('confusao_relida_em')
            ->where(fn ($w) => $w->where('motivo_erro', 'confusao')->orWhereNotNull('confusao_achava')->orWhereNotNull('confusao_verdade'))
            ->where('created_at', '>=', now()->startOfWeek(\Illuminate\Support\Carbon::MONDAY))->count() : 0;

        return view('concursos.material.revisoes', compact('materiais', 'contagens', 'desempenho', 'adicionados', 'feitos', 'semana', 'emAndamento', 'releitura'));
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $request->validate(['titulo' => ['required', 'string', 'max:160']]);
        $base = Str::slug($dados['titulo']) ?: 'material';
        $slug = $base;
        for ($i = 2; Material::where('user_id', $request->user()->id)->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }
        $material = Material::create(['user_id' => $request->user()->id, 'slug' => $slug, 'titulo' => $dados['titulo']]);

        return redirect()->route('concursos.material.show', $material)->with('status', 'Livro criado. Comece pelo primeiro capítulo.');
    }

    /** "Errei de novo": conta o erro e devolve o ponto para "ainda erro". */
    public function errei(Request $request, MaterialPonto $ponto): JsonResponse|RedirectResponse
    {
        $material = $this->doAluno($request, $ponto);
        $ponto->update(['vezes_errado' => $ponto->vezes_errado + 1, 'status' => 'errando', 'ultimo_erro_em' => today()]);

        return $this->responder($request, $material, $ponto);
    }

    public function status(Request $request, MaterialPonto $ponto): JsonResponse|RedirectResponse
    {
        $material = $this->doAluno($request, $ponto);
        $dados = $request->validate(['status' => ['required', Rule::in(array_keys(MaterialPonto::STATUS))]]);
        $ponto->update($dados);

        return $this->responder($request, $material, $ponto);
    }

    private function responder(Request $request, Material $material, MaterialPonto $ponto): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'status' => $ponto->status,
                'vezes_errado' => $ponto->vezes_errado,
                'ultimo_erro_em' => $ponto->ultimo_erro_em?->format('d/m/Y'),
            ]);
        }

        return redirect()->to(self::urlDoPonto($ponto));
    }

    /** Os pontos vivem na área de Questões: as questões ligadas ao ponto, para refazer. */
    public static function urlDoPonto(MaterialPonto $ponto): string
    {
        return route('concursos.material.refazer', [$ponto->materialDono(), 'ponto' => $ponto->id, 'situacao' => 'todas', 'iniciar' => 1]);
    }

    private function doAluno(Request $request, MaterialPonto $ponto): Material
    {
        $material = $ponto->capitulo || $ponto->secao ? $ponto->materialDono() : null;
        abort_unless($material && $material->user_id === $request->user()->id, 404);

        return $material;
    }
}
