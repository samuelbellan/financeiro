<?php

namespace App\Http\Controllers\Concursos;

use App\Http\Controllers\Controller;
use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialTentativa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Caderno de confusões: cada erro marcado como "Confusão conceitual" com "eu achava que…" e "na verdade…".
 * A releitura da semana (pensada para o domingo) junta as da semana, de segunda a domingo.
 */
class ConfusoesController extends Controller
{
    public function index(Request $request): View
    {
        $userId = $request->user()->id;
        $f = $request->validate([
            'material' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:200'],
            'pendentes' => ['nullable', 'boolean'],
        ]);
        $materiais = Material::where('user_id', $userId)->orderBy('titulo')->get(['id', 'titulo']);

        $todas = $this->doUsuario($userId)->get();
        $contagem = $todas->countBy(fn ($t) => $t->questao->material_id);
        $itens = $todas
            ->when($f['material'] ?? null, fn ($c, $m) => $c->filter(fn ($t) => $t->questao->material_id === (int) $m))
            ->when($request->boolean('pendentes'), fn ($c) => $c->filter(fn ($t) => !self::anotada($t)))
            ->when(trim($f['q'] ?? ''), fn ($c, $q) => $c->filter(fn ($t) => str_contains(
                mb_strtolower($t->confusao_achava . ' ' . $t->confusao_verdade . ' ' . $t->questao->enunciado . ' ' . $t->questao->assuntoTec()),
                mb_strtolower($q),
            )))
            ->values();

        $semanas = $itens->groupBy(fn ($t) => $t->created_at->copy()->startOfWeek(Carbon::MONDAY)->toDateString())
            ->map(fn ($ts) => $ts->map(fn ($t) => $this->item($t))->values());

        return view('concursos.confusoes.index', [
            'materiais' => $materiais->filter(fn ($m) => $contagem->has($m->id))->values(),
            'contagem' => $contagem,
            'semanas' => $semanas,
            'total' => $todas->count(),
            'semAnotar' => $todas->reject(fn ($t) => self::anotada($t))->count(),
            'f' => $f,
        ]);
    }

    /** Releitura de uma semana (segunda a domingo); ?semana=1 é a anterior, e assim por diante. */
    public function semana(Request $request): View
    {
        $atras = min(520, max(0, $request->integer('semana')));
        $inicio = now()->startOfWeek(Carbon::MONDAY)->subWeeks($atras);
        $fim = $inicio->copy()->endOfWeek(Carbon::SUNDAY);

        $itens = $this->doUsuario($request->user()->id)
            ->whereBetween('created_at', [$inicio, $fim])
            ->get()
            ->sortBy('created_at')
            ->map(fn ($t) => $this->item($t))
            ->values();

        return view('concursos.confusoes.semana', [
            'porMateria' => $itens->groupBy('materia'),
            'n' => $itens->count(),
            'lidas' => $itens->whereNotNull('relida_em')->count(),
            'inicio' => $inicio,
            'fim' => $fim,
            'atras' => $atras,
        ]);
    }

    /** Grava "eu achava" / "na verdade" (vazio apaga a linha). */
    public function salvar(Request $request, MaterialTentativa $tentativa): JsonResponse
    {
        abort_unless($tentativa->user_id === $request->user()->id && !$tentativa->acertou, 404);
        $dados = $request->validate([
            'achava' => ['nullable', 'string', 'max:2000'],
            'verdade' => ['nullable', 'string', 'max:2000'],
        ]);
        $tentativa->update([
            'confusao_achava' => trim($dados['achava'] ?? '') ?: null,
            'confusao_verdade' => trim($dados['verdade'] ?? '') ?: null,
        ]);

        return response()->json(['achava' => $tentativa->confusao_achava, 'verdade' => $tentativa->confusao_verdade]);
    }

    /** Marca/desmarca como relida na releitura da semana. */
    public function relida(Request $request, MaterialTentativa $tentativa): JsonResponse
    {
        abort_unless($tentativa->user_id === $request->user()->id, 404);
        $tentativa->update(['confusao_relida_em' => $request->boolean('lida') ? now() : null]);

        return response()->json(['relida' => $tentativa->confusao_relida_em !== null]);
    }

    /** Erros marcados como confusão ou com alguma das duas linhas escritas, do mais novo para o mais antigo. */
    private function doUsuario(int $userId): Builder
    {
        return MaterialTentativa::with(['rodada:id', 'questao.material:id,titulo', 'questao.capitulo:id,titulo', 'questao.ponto:id,titulo'])
            ->where('user_id', $userId)
            ->where('acertou', false)
            ->where(fn ($w) => $w->where('motivo_erro', 'confusao')->orWhereNotNull('confusao_achava')->orWhereNotNull('confusao_verdade'))
            ->whereHas('questao')
            ->orderByDesc('created_at')->orderByDesc('id');
    }

    private static function anotada(MaterialTentativa $t): bool
    {
        return $t->confusao_achava !== null || $t->confusao_verdade !== null;
    }

    private function item(MaterialTentativa $t): array
    {
        $q = $t->questao;

        return [
            'id' => $t->id,
            'quando' => $t->created_at,
            'materia' => $q->material?->titulo ?? '—',
            'assunto' => $q->assuntoTec() ?? $q->ponto?->titulo ?? $q->capitulo?->titulo,
            'enunciado' => \Illuminate\Support\Str::limit(trim(strip_tags((string) $q->enunciado)), 220),
            'achava' => $t->confusao_achava,
            'verdade' => $t->confusao_verdade,
            'relida_em' => $t->confusao_relida_em,
            'questao' => $t->urlQuestao(),
            'salvar' => route('concursos.confusoes.salvar', $t),
            'relida' => route('concursos.confusoes.relida', $t),
        ];
    }
}
