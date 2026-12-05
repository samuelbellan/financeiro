<?php

namespace App\Http\Controllers\Concursos;

use App\Http\Controllers\Controller;
use App\Models\Concursos\MaterialCapitulo;
use App\Services\Concursos\OndeErroCartoes;
use App\Services\Concursos\OndeErroVinculos;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Aba "Onde erro" do capítulo do livro: lista os flashcards gerados das questões erradas do
 * assunto, gera os que faltam (Gemini) e edita/exclui. O treino usa a fila e a revisão do
 * FlashcardsController (deck do capítulo).
 */
class OndeErroController extends Controller
{
    /** Questões por pedido de "Gerar": ~3 s cada no Gemini, o navegador repete até acabar. */
    public const LOTE = 6;

    public function __construct(protected OndeErroCartoes $cartoes, protected OndeErroVinculos $vinculos) {}

    public function dados(Request $request, MaterialCapitulo $capitulo): JsonResponse
    {
        $this->doAluno($request, $capitulo);

        return response()->json($this->montar($request, $capitulo));
    }

    public function gerar(Request $request, MaterialCapitulo $capitulo): JsonResponse
    {
        $this->doAluno($request, $capitulo);
        @set_time_limit(180);
        // O capítulo e os do diário vinculados a ele, até completar o lote.
        $r = ['criados' => 0, 'questoes' => 0, 'falhas' => 0, 'ocupadas' => 0];
        foreach ($this->vinculos->capitulosDaAba($capitulo) as $capId) {
            $resta = self::LOTE - $r['questoes'] - $r['falhas'] - $r['ocupadas'];
            if ($resta <= 0) {
                break;
            }
            foreach ($this->cartoes->gerarPendentes($capId, $resta) as $k => $v) {
                $r[$k] += $v;
            }
        }

        return response()->json(['resultado' => $r] + $this->montar($request, $capitulo));
    }

    /** Capítulos do diário que podem ser vinculados a este (com a sugestão). */
    public function vinculos(Request $request, MaterialCapitulo $capitulo): JsonResponse
    {
        $this->doAluno($request, $capitulo);

        return response()->json(['candidatos' => $this->vinculos->candidatos($capitulo)]);
    }

    public function vincular(Request $request, MaterialCapitulo $capitulo): JsonResponse
    {
        $this->doAluno($request, $capitulo);
        $d = $request->validate(['ids' => ['present', 'array'], 'ids.*' => ['integer']]);
        $this->vinculos->vincular($capitulo, array_map('intval', $d['ids']));

        return response()->json($this->montar($request, $capitulo));
    }

    public function atualizar(Request $request, int $card): JsonResponse
    {
        $linha = $this->cardDoAluno($request, $card);
        $d = $request->validate([
            'frente' => ['required', 'string', 'max:1000'],
            'resposta' => ['required', 'string', 'max:300'],
            'verso' => ['required', 'string', 'max:2000'],
            'dica' => ['nullable', 'string', 'max:300'],
        ]);
        $resposta = trim($d['resposta']);
        $ce = match (mb_strtolower($resposta)) {
            'certo', 'c' => 'Certo',
            'errado', 'e' => 'Errado',
            default => null,
        };
        DB::table('study_flashcards')->where('id', $linha->id)->update([
            'frente' => trim($d['frente']),
            'resposta' => $ce ?? $resposta,
            'tipo' => $ce ? 'certo_errado' : 'basico',
            'verso' => trim($d['verso']),
            'dica' => trim((string) ($d['dica'] ?? '')) ?: null,
            'updated_at' => now(),
        ]);

        return response()->json(['card' => $this->formatar(DB::table('study_flashcards')->where('id', $linha->id)->first(), null)]);
    }

    public function apagar(Request $request, int $card): JsonResponse
    {
        $linha = $this->cardDoAluno($request, $card);
        DB::transaction(function () use ($linha) {
            DB::table('study_flashcards')->where('id', $linha->id)->delete();
            DB::table('study_flashcard_decks')->where('id', $linha->deck_id)
                ->update(['cards_count' => DB::table('study_flashcards')->where('deck_id', $linha->deck_id)->count()]);
        });

        return response()->json(['ok' => true]);
    }

    /** Contagem para a aba (servidor, ao abrir o capítulo): cards para hoje, total e vinculados. */
    public static function resumo(MaterialCapitulo $capitulo, int $userId): array
    {
        $caps = app(OndeErroVinculos::class)->capitulosDaAba($capitulo);
        $deckIds = self::decks($caps);
        if (!$deckIds) {
            return ['total' => 0, 'hoje' => 0, 'vinculados' => count($caps) - 1];
        }
        $agora = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');
        $linhas = DB::table('study_flashcards as c')
            ->leftJoin('study_flashcard_states as s', fn ($j) => $j->on('s.card_id', '=', 'c.id')->where('s.user_id', '=', $userId))
            ->whereIn('c.deck_id', $deckIds)
            ->get(['s.id as sid', 's.due_at', 's.suspended']);

        return [
            'vinculados' => count($caps) - 1,
            'total' => $linhas->count(),
            'hoje' => $linhas->filter(fn ($l) => !$l->suspended && ($l->sid === null || ($l->due_at !== null && $l->due_at <= $agora)))->count(),
        ];
    }

    /** @param list<int> $capIds @return list<int> ids dos decks "Onde erro" desses capítulos */
    private static function decks(array $capIds): array
    {
        return DB::table('study_flashcard_decks')->whereIn('slug', array_map(fn ($id) => "onde-erro-cap-{$id}", $capIds))
            ->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    private function montar(Request $request, MaterialCapitulo $capitulo): array
    {
        $userId = (int) $request->user()->id;
        $caps = $this->vinculos->capitulosDaAba($capitulo);
        $deckIds = self::decks($caps);
        $titulos = MaterialCapitulo::whereIn('id', $caps)->pluck('titulo', 'id');
        $entram = collect($caps)->flatMap(fn ($id) => $this->cartoes->questoesQueEntram($id));
        $pendentes = $entram->whereNull('cards_gerados_em')->count();
        $agora = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');

        $cards = $deckIds ? DB::table('study_flashcards as c')
            ->join('study_flashcard_decks as d', 'd.id', '=', 'c.deck_id')
            ->leftJoin('study_flashcard_states as s', fn ($j) => $j->on('s.card_id', '=', 'c.id')->where('s.user_id', '=', $userId))
            ->whereIn('c.deck_id', $deckIds)
            ->orderByRaw('case when d.material_capitulo_id = ? then 0 else 1 end', [$capitulo->id])
            ->orderBy('d.material_capitulo_id')->orderBy('c.ordem')->orderBy('c.id')
            ->get(['c.*', 'd.material_capitulo_id', 's.id as sid', 's.state', 's.due_at', 's.suspended'])
            ->map(fn ($c) => $this->formatar($c, $agora) + ['capitulo' => $titulos[$c->material_capitulo_id] ?? null])->values() : collect();

        return [
            'deck_ids' => $deckIds,
            'vinculados' => collect($caps)->slice(1)->map(fn ($id) => ['id' => $id, 'titulo' => $titulos[$id] ?? ''])->values(),
            'questoes' => $entram->count(),
            'pendentes' => $pendentes,
            'total' => $cards->count(),
            'hoje' => $cards->where('hoje', true)->count(),
            'cards' => $cards,
        ];
    }

    private function formatar(object $c, ?string $agora): array
    {
        $suspenso = (bool) ($c->suspended ?? false);

        return [
            'id' => (int) $c->id,
            'questao_id' => $c->material_questao_id !== null ? (int) $c->material_questao_id : null,
            'papel' => $c->papel,
            'tipo' => $c->tipo,
            'letra' => $c->letra,
            'frente' => $c->frente,
            'resposta' => $c->resposta,
            'verso' => $c->verso,
            'dica' => $c->dica,
            'estado' => $c->state ?? 'new',
            'suspenso' => $suspenso,
            'hoje' => $agora !== null && !$suspenso && (empty($c->sid) || ($c->due_at !== null && $c->due_at <= $agora)),
        ];
    }

    private function doAluno(Request $request, MaterialCapitulo $capitulo): void
    {
        abort_unless($capitulo->material && $capitulo->material->user_id === $request->user()->id, 404);
    }

    private function cardDoAluno(Request $request, int $card): object
    {
        $linha = DB::table('study_flashcards as c')->join('study_flashcard_decks as d', 'd.id', '=', 'c.deck_id')
            ->where('c.id', $card)->where('d.origem', 'onde_erro')
            ->first(['c.id', 'c.deck_id', 'd.material_capitulo_id']);
        abort_unless($linha && $linha->material_capitulo_id, 404);
        $this->doAluno($request, MaterialCapitulo::findOrFail($linha->material_capitulo_id));

        return $linha;
    }
}
