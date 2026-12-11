<?php

namespace App\Http\Controllers\Concursos;

use App\Http\Controllers\Controller;
use App\Services\FlashcardSrsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Aba de Flashcards (Anki/SRS) no módulo /concursos.
 */
class FlashcardsController extends Controller
{
    public function __construct(
        protected FlashcardSrsService $srs
    ) {}

    public function index(): View
    {
        return view('concursos.flashcards.index');
    }

    /**
     * Visão geral agrupada por Matéria > Assuntos, com contadores Anki (Novos, Aprendendo, Revisar, Maduros).
     */
    public function overview(Request $request): JsonResponse
    {
        $userId = (int) Auth::id();
        $origem = trim((string) $request->query('origem', ''));
        $now = CarbonImmutable::now('UTC');
        $nowDb = $now->format('Y-m-d H:i:s');
        $todayStart = $now->startOfDay()->format('Y-m-d H:i:s');

        $decksQuery = DB::table('study_flashcard_decks as d')
            ->select('d.id', 'd.materia', 'd.assunto', 'd.origem', 'd.cards_count')
            ->orderBy('d.materia')
            ->orderBy('d.assunto');

        if ($origem !== '' && in_array($origem, ['esquematizaai', 'x_resumos', 'manual', 'onde_erro', 'glossario'], true)) {
            $decksQuery->where('d.origem', $origem);
        }

        $decks = $decksQuery->get();

        $stateRows = DB::table('study_flashcards as c')
            ->join('study_flashcard_states as s', function ($join) use ($userId) {
                $join->on('s.card_id', '=', 'c.id')
                    ->where('s.user_id', '=', $userId);
            })
            ->selectRaw('
                c.deck_id,
                COUNT(*) as seen_count,
                SUM(CASE WHEN s.suspended = 1 THEN 1 ELSE 0 END) as suspended_count,
                SUM(CASE WHEN s.suspended = 0 AND s.state IN (\'learning\', \'relearning\') THEN 1 ELSE 0 END) as learning_count,
                SUM(CASE WHEN s.suspended = 0 AND s.state = \'review\' AND s.due_at <= ? THEN 1 ELSE 0 END) as due_review_count,
                SUM(CASE WHEN s.suspended = 0 AND s.state = \'review\' AND s.interval_days >= ? THEN 1 ELSE 0 END) as mature_count,
                SUM(CASE WHEN s.suspended = 0 AND s.lapses >= ? THEN 1 ELSE 0 END) as leech_count
            ', [$nowDb, FlashcardSrsService::MATURE_INTERVAL_DAYS, FlashcardSrsService::LEECH_THRESHOLD])
            ->groupBy('c.deck_id')
            ->get()
            ->keyBy('deck_id');

        $byMateria = [];
        $totalCards = 0;
        $totalDue = 0;
        $totalLearning = 0;
        $totalNew = 0;
        $totalMature = 0;
        $totalLeeches = 0;

        foreach ($decks as $deck) {
            $st = $stateRows->get($deck->id);
            $cardsCount = (int) $deck->cards_count;
            $seen = $st ? (int) $st->seen_count : 0;
            $suspended = $st ? (int) $st->suspended_count : 0;
            $learning = $st ? (int) $st->learning_count : 0;
            $dueReview = $st ? (int) $st->due_review_count : 0;
            $mature = $st ? (int) $st->mature_count : 0;
            $leeches = $st ? (int) $st->leech_count : 0;
            $newCount = max(0, $cardsCount - $seen);

            $totalCards += $cardsCount;
            $totalDue += $dueReview;
            $totalLearning += $learning;
            $totalNew += $newCount;
            $totalMature += $mature;
            $totalLeeches += $leeches;

            if (!isset($byMateria[$deck->materia])) {
                $byMateria[$deck->materia] = [
                    'materia' => $deck->materia,
                    'total_cards' => 0,
                    'due_count' => 0,
                    'learning_count' => 0,
                    'new_count' => 0,
                    'mature_count' => 0,
                    'suspended_count' => 0,
                    'leech_count' => 0,
                    'assuntos' => [],
                ];
            }

            $byMateria[$deck->materia]['total_cards'] += $cardsCount;
            $byMateria[$deck->materia]['due_count'] += $dueReview;
            $byMateria[$deck->materia]['learning_count'] += $learning;
            $byMateria[$deck->materia]['new_count'] += $newCount;
            $byMateria[$deck->materia]['mature_count'] += $mature;
            $byMateria[$deck->materia]['suspended_count'] += $suspended;
            $byMateria[$deck->materia]['leech_count'] += $leeches;
            $byMateria[$deck->materia]['assuntos'][] = [
                'id' => (int) $deck->id,
                'assunto' => $deck->assunto,
                'origem' => $deck->origem,
                'total_cards' => $cardsCount,
                'due_count' => $dueReview,
                'learning_count' => $learning,
                'new_count' => $newCount,
                'mature_count' => $mature,
            ];
        }

        $materias = array_values(array_map(function ($m) {
            $active = max(1, $m['total_cards'] - $m['suspended_count']);
            $m['mastery_pct'] = round(($m['mature_count'] / $active) * 100, 1);
            return $m;
        }, $byMateria));

        $todayStats = DB::table('study_flashcard_reviews')
            ->where('user_id', $userId)
            ->where('reviewed_at', '>=', $todayStart)
            ->selectRaw('COUNT(*) as total, SUM(CASE WHEN rating >= 2 THEN 1 ELSE 0 END) as passed')
            ->first();

        $reviewedToday = (int) ($todayStats->total ?? 0);
        $passedToday = (int) ($todayStats->passed ?? 0);
        $retentionToday = $reviewedToday > 0 ? round(($passedToday / $reviewedToday) * 100, 1) : null;

        $origens = DB::table('study_flashcard_decks')
            ->selectRaw('origem, COUNT(*) as decks_count, SUM(cards_count) as cards_count')
            ->groupBy('origem')
            ->get();

        return response()->json([
            'summary' => [
                'total_cards' => $totalCards,
                'due_today' => $totalDue,
                'learning_now' => $totalLearning,
                'new_cards' => $totalNew,
                'mature_cards' => $totalMature,
                'leeches' => $totalLeeches,
                'reviewed_today' => $reviewedToday,
                'retention_today' => $retentionToday,
                'streak_days' => $this->computeStreak($userId, $now),
            ],
            'origens' => $origens,
            'materias' => $materias,
        ]);
    }

    /**
     * Retorna a fila de cards para estudar agora (modo Tempinho Livre, por matéria, por assunto, ou leeches).
     */
    public function queue(Request $request): JsonResponse
    {
        $userId = (int) Auth::id();
        $materia = trim((string) $request->query('materia', ''));
        $deckId = (int) $request->query('deck_id', 0);
        // Vários decks de uma vez (aba "Onde erro" de um capítulo de teoria com capítulos do diário vinculados).
        $deckIds = array_values(array_filter(array_map('intval', explode(',', (string) $request->query('deck_ids', '')))));
        $origem = trim((string) $request->query('origem', ''));
        $mode = (string) $request->query('mode', 'mixed');
        $limit = max(1, min(100, (int) $request->query('limit', 15)));

        $now = CarbonImmutable::now('UTC');
        $nowDb = $now->format('Y-m-d H:i:s');
        $soonDb = $now->addMinutes(15)->format('Y-m-d H:i:s');

        $base = function () use ($userId, $materia, $deckId, $deckIds, $origem) {
            $q = DB::table('study_flashcards as c')
                ->join('study_flashcard_decks as d', 'd.id', '=', 'c.deck_id')
                ->leftJoin('study_flashcard_states as s', function ($join) use ($userId) {
                    $join->on('s.card_id', '=', 'c.id')
                        ->where('s.user_id', '=', $userId);
                })
                ->select(
                    'c.id', 'c.deck_id', 'c.tipo', 'c.topico', 'c.frente', 'c.resposta',
                    'c.verso', 'c.dica', 'c.saiba_mais', 'c.tags', 'c.papel', 'c.material_questao_id',
                    'd.materia', 'd.assunto', 'd.origem',
                    's.state', 's.due_at', 's.interval_days', 's.ease_factor',
                    's.stability', 's.difficulty', 's.reps', 's.lapses', 's.step_index', 's.suspended'
                )
                ->where(function ($w) {
                    $w->whereNull('s.suspended')->orWhere('s.suspended', false);
                });

            if ($deckIds) {
                $q->whereIn('c.deck_id', $deckIds);
            } elseif ($deckId > 0) {
                $q->where('c.deck_id', $deckId);
            } elseif ($materia !== '') {
                $q->where('d.materia', $materia);
            }

            if ($origem !== '' && in_array($origem, ['esquematizaai', 'x_resumos', 'manual', 'onde_erro', 'glossario'], true)) {
                $q->where('d.origem', $origem);
            }

            return $q;
        };

        $cards = collect();

        if ($mode === 'leeches') {
            $cards = $base()
                ->where('s.lapses', '>=', 3)
                ->orderByDesc('s.lapses')
                ->orderBy('s.ease_factor')
                ->limit($limit)
                ->get();
        } else {
            if ($mode !== 'new') {
                $learning = $base()
                    ->whereIn('s.state', ['learning', 'relearning'])
                    ->where('s.due_at', '<=', $soonDb)
                    ->orderBy('s.due_at')
                    ->limit($limit)
                    ->get();
                $cards = $cards->concat($learning);
            }

            if ($mode !== 'new' && $cards->count() < $limit) {
                $rem = $limit - $cards->count();
                $due = $base()
                    ->where('s.state', 'review')
                    ->where('s.due_at', '<=', $nowDb)
                    ->orderBy('s.due_at')
                    ->limit($rem)
                    ->get();
                $cards = $cards->concat($due);
            }

            if ($mode !== 'due' && $cards->count() < $limit) {
                $rem = $limit - $cards->count();
                $newQ = $base()->whereNull('s.id');
                if ($deckId === 0 && !$deckIds && $materia === '') {
                    $newQ->inRandomOrder();
                } else {
                    $newQ->orderBy('c.ordem')->orderBy('c.id');
                }
                $cards = $cards->concat($newQ->limit($rem)->get());
            }
        }

        $formatted = $cards->map(function ($row) use ($now) {
            $current = [
                'state' => $row->state ?? 'new',
                'interval_days' => (float) ($row->interval_days ?? 0),
                'ease_factor' => (float) ($row->ease_factor ?? FlashcardSrsService::INITIAL_EASE),
                'stability' => (float) ($row->stability ?? 0),
                'difficulty' => (float) ($row->difficulty ?? 5.0),
                'reps' => (int) ($row->reps ?? 0),
                'lapses' => (int) ($row->lapses ?? 0),
                'step_index' => (int) ($row->step_index ?? 0),
            ];

            return [
                'id' => (int) $row->id,
                'deck_id' => (int) $row->deck_id,
                'materia' => $row->materia,
                'assunto' => $row->assunto,
                'origem' => $row->origem,
                'tipo' => $row->tipo,
                'topico' => $row->topico,
                'frente' => $row->frente,
                'resposta' => $row->resposta,
                'verso' => $row->verso,
                'dica' => $row->dica,
                'saiba_mais' => $row->saiba_mais,
                'tags' => $row->tags,
                'papel' => $row->papel,
                'questao_id' => $row->material_questao_id !== null ? (int) $row->material_questao_id : null,
                'srs' => $current,
                'previews' => $this->srs->previewIntervals($current, $now),
            ];
        })->values();

        return response()->json([
            'cards' => $formatted,
            'count' => $formatted->count(),
        ]);
    }

    /**
     * Registra uma revisão (rating 1..4) e atualiza o algoritmo SRS.
     */
    public function review(Request $request): JsonResponse
    {
        $data = $request->validate([
            'card_id' => 'required|integer|exists:study_flashcards,id',
            'rating' => 'required|integer|min:1|max:4',
            'duration_ms' => 'nullable|integer|min:0|max:600000',
        ]);

        $userId = (int) Auth::id();
        $cardId = (int) $data['card_id'];
        $rating = (int) $data['rating'];
        $durationMs = (int) ($data['duration_ms'] ?? 0);
        $now = CarbonImmutable::now('UTC');

        $existing = DB::table('study_flashcard_states')
            ->where('user_id', $userId)
            ->where('card_id', $cardId)
            ->first();

        $current = [
            'state' => $existing->state ?? 'new',
            'interval_days' => (float) ($existing->interval_days ?? 0),
            'ease_factor' => (float) ($existing->ease_factor ?? FlashcardSrsService::INITIAL_EASE),
            'stability' => (float) ($existing->stability ?? 0),
            'difficulty' => (float) ($existing->difficulty ?? 5.0),
            'reps' => (int) ($existing->reps ?? 0),
            'lapses' => (int) ($existing->lapses ?? 0),
            'step_index' => (int) ($existing->step_index ?? 0),
        ];

        $next = $this->srs->schedule($current, $rating, $now);

        DB::transaction(function () use ($userId, $cardId, $rating, $durationMs, $current, $next, $now, $existing) {
            $nowDb = $now->format('Y-m-d H:i:s');
            DB::table('study_flashcard_states')->updateOrInsert(
                ['user_id' => $userId, 'card_id' => $cardId],
                [
                    'state' => $next['state'],
                    'due_at' => $next['due_at']->format('Y-m-d H:i:s'),
                    'interval_days' => $next['interval_days'],
                    'ease_factor' => $next['ease_factor'],
                    'stability' => $next['stability'],
                    'difficulty' => $next['difficulty'],
                    'reps' => $next['reps'],
                    'lapses' => $next['lapses'],
                    'step_index' => $next['step_index'],
                    'suspended' => $existing ? (bool) $existing->suspended : false,
                    'last_reviewed_at' => $nowDb,
                    'updated_at' => $nowDb,
                    'created_at' => $existing->created_at ?? $nowDb,
                ]
            );

            DB::table('study_flashcard_reviews')->insert([
                'user_id' => $userId,
                'card_id' => $cardId,
                'rating' => $rating,
                'state_before' => $current['state'],
                'interval_before' => $current['interval_days'],
                'interval_after' => $next['interval_days'],
                'duration_ms' => $durationMs,
                'reviewed_at' => $nowDb,
            ]);
        });

        $requeue = in_array($next['state'], ['learning', 'relearning'], true);

        return response()->json([
            'ok' => true,
            'next_state' => $next['state'],
            'next_label' => $next['label'],
            'requeue' => $requeue,
            'is_leech' => $next['lapses'] >= FlashcardSrsService::LEECH_THRESHOLD,
            'srs' => [
                'state' => $next['state'],
                'interval_days' => $next['interval_days'],
                'ease_factor' => $next['ease_factor'],
                'stability' => $next['stability'],
                'difficulty' => $next['difficulty'],
                'reps' => $next['reps'],
                'lapses' => $next['lapses'],
                'step_index' => $next['step_index'],
            ],
            'previews' => $this->srs->previewIntervals($next, $now),
        ]);
    }

    /**
     * Suspende ou reativa um card para o usuário.
     */
    public function suspend(Request $request): JsonResponse
    {
        $data = $request->validate([
            'card_id' => 'required|integer|exists:study_flashcards,id',
            'suspended' => 'required|boolean',
        ]);

        $userId = (int) Auth::id();
        $nowDb = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');
        $existing = DB::table('study_flashcard_states')
            ->where('user_id', $userId)
            ->where('card_id', (int) $data['card_id'])
            ->first();

        DB::table('study_flashcard_states')->updateOrInsert(
            ['user_id' => $userId, 'card_id' => (int) $data['card_id']],
            [
                'state' => $existing->state ?? 'new',
                'due_at' => $existing->due_at ?? null,
                'interval_days' => $existing->interval_days ?? 0,
                'ease_factor' => $existing->ease_factor ?? FlashcardSrsService::INITIAL_EASE,
                'stability' => $existing->stability ?? 0,
                'difficulty' => $existing->difficulty ?? 5.0,
                'reps' => $existing->reps ?? 0,
                'lapses' => $existing->lapses ?? 0,
                'step_index' => $existing->step_index ?? 0,
                'suspended' => (bool) $data['suspended'],
                'updated_at' => $nowDb,
                'created_at' => $existing->created_at ?? $nowDb,
            ]
        );

        return response()->json(['ok' => true, 'suspended' => (bool) $data['suspended']]);
    }

    /**
     * Cria um flashcard manual rapidamente.
     */
    public function storeCard(Request $request): JsonResponse
    {
        $data = $request->validate([
            'materia' => 'required|string|min:2|max:120',
            'assunto' => 'required|string|min:2|max:200',
            'frente' => 'required|string|min:2|max:10000',
            'verso' => 'required|string|min:1|max:10000',
            'resposta' => 'nullable|string|max:2000',
            'dica' => 'nullable|string|max:2000',
            'tipo' => 'nullable|in:basico,certo_errado,cloze',
        ]);

        $materia = trim($data['materia']);
        $assunto = trim($data['assunto']);
        $slug = 'manual:' . Str::slug($materia) . ':' . Str::slug($assunto);
        $nowDb = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');

        $cardId = DB::transaction(function () use ($materia, $assunto, $slug, $data, $nowDb) {
            $deck = DB::table('study_flashcard_decks')->where('slug', $slug)->first();
            if ($deck) {
                $deckId = (int) $deck->id;
                DB::table('study_flashcard_decks')->where('id', $deckId)->update([
                    'cards_count' => (int) $deck->cards_count + 1,
                    'updated_at' => $nowDb,
                ]);
            } else {
                $deckId = (int) DB::table('study_flashcard_decks')->insertGetId([
                    'materia' => $materia,
                    'assunto' => $assunto,
                    'origem' => 'manual',
                    'slug' => $slug,
                    'cards_count' => 1,
                    'created_at' => $nowDb,
                    'updated_at' => $nowDb,
                ]);
            }

            $tipo = $data['tipo'] ?? (str_contains($data['frente'], '{{c') ? 'cloze' : 'basico');

            return (int) DB::table('study_flashcards')->insertGetId([
                'deck_id' => $deckId,
                'external_key' => 'manual:' . Str::uuid()->toString(),
                'tipo' => $tipo,
                'topico' => $assunto,
                'frente' => nl2br(e(trim($data['frente']))),
                'resposta' => isset($data['resposta']) && trim($data['resposta']) !== '' ? nl2br(e(trim($data['resposta']))) : null,
                'verso' => nl2br(e(trim($data['verso']))),
                'dica' => isset($data['dica']) && trim($data['dica']) !== '' ? nl2br(e(trim($data['dica']))) : null,
                'saiba_mais' => null,
                'tags' => 'Manual',
                'ordem' => 0,
                'created_at' => $nowDb,
                'updated_at' => $nowDb,
            ]);
        });

        return response()->json(['ok' => true, 'card_id' => $cardId], 201);
    }

    /**
     * Métricas avançadas estilo Anki: True Retention, Maturidade, Previsão 14d, Heatmap 90d, Velocidade, Retenção por Matéria e Leeches.
     */
    public function metrics(): JsonResponse
    {
        $userId = (int) Auth::id();
        $now = CarbonImmutable::now('UTC');
        $todayStart = $now->startOfDay();
        $d7 = $todayStart->subDays(6)->format('Y-m-d H:i:s');
        $d30 = $todayStart->subDays(29)->format('Y-m-d H:i:s');
        $d90 = $todayStart->subDays(89)->format('Y-m-d H:i:s');

        $totalCards = (int) DB::table('study_flashcards')->count();

        $mat = DB::table('study_flashcard_states')
            ->where('user_id', $userId)
            ->selectRaw('
                COUNT(*) as seen,
                SUM(CASE WHEN suspended = 1 THEN 1 ELSE 0 END) as suspended,
                SUM(CASE WHEN suspended = 0 AND state IN (\'learning\', \'relearning\') THEN 1 ELSE 0 END) as learning,
                SUM(CASE WHEN suspended = 0 AND state = \'review\' AND interval_days < ? THEN 1 ELSE 0 END) as young,
                SUM(CASE WHEN suspended = 0 AND state = \'review\' AND interval_days >= ? THEN 1 ELSE 0 END) as mature,
                SUM(CASE WHEN suspended = 0 AND lapses >= ? THEN 1 ELSE 0 END) as leeches,
                AVG(CASE WHEN suspended = 0 AND state = \'review\' THEN ease_factor END) as avg_ease,
                AVG(CASE WHEN suspended = 0 AND state = \'review\' THEN interval_days END) as avg_interval
            ', [
                FlashcardSrsService::MATURE_INTERVAL_DAYS,
                FlashcardSrsService::MATURE_INTERVAL_DAYS,
                FlashcardSrsService::LEECH_THRESHOLD,
            ])
            ->first();

        $seen = (int) ($mat->seen ?? 0);
        $maturity = [
            'new' => max(0, $totalCards - $seen),
            'learning' => (int) ($mat->learning ?? 0),
            'young' => (int) ($mat->young ?? 0),
            'mature' => (int) ($mat->mature ?? 0),
            'suspended' => (int) ($mat->suspended ?? 0),
            'leeches' => (int) ($mat->leeches ?? 0),
        ];

        $retQuery = fn (?string $since = null, bool $matureOnly = false) => DB::table('study_flashcard_reviews')
            ->where('user_id', $userId)
            ->when($since, fn ($q) => $q->where('reviewed_at', '>=', $since))
            ->when($matureOnly, fn ($q) => $q->where('state_before', 'review')->where('interval_before', '>=', FlashcardSrsService::MATURE_INTERVAL_DAYS))
            ->when(!$matureOnly, fn ($q) => $q->where('state_before', 'review'))
            ->selectRaw('COUNT(*) as total, SUM(CASE WHEN rating >= 2 THEN 1 ELSE 0 END) as passed')
            ->first();

        $calcPct = fn ($row) => ($row && (int) $row->total > 0) ? round(((int) $row->passed / (int) $row->total) * 100, 1) : null;

        $retAll = $calcPct($retQuery());
        $retMature = $calcPct($retQuery(null, true));
        $ret30 = $calcPct($retQuery($d30));
        $ret7 = $calcPct($retQuery($d7));

        $rev30 = DB::table('study_flashcard_reviews')
            ->where('user_id', $userId)
            ->where('reviewed_at', '>=', $d30)
            ->selectRaw('
                COUNT(*) as total,
                SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as r1,
                SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) as r2,
                SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) as r3,
                SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) as r4,
                AVG(CASE WHEN duration_ms > 0 AND duration_ms <= 120000 THEN duration_ms END) as avg_ms
            ')
            ->first();

        $totalReviewsAll = (int) DB::table('study_flashcard_reviews')->where('user_id', $userId)->count();
        $reviewsToday = (int) DB::table('study_flashcard_reviews')
            ->where('user_id', $userId)
            ->where('reviewed_at', '>=', $todayStart->format('Y-m-d H:i:s'))
            ->count();
        $reviews7d = (int) DB::table('study_flashcard_reviews')
            ->where('user_id', $userId)
            ->where('reviewed_at', '>=', $d7)
            ->count();

        $avgSec = $rev30 && $rev30->avg_ms ? round(((float) $rev30->avg_ms) / 1000, 1) : null;
        $cardsPerMin = $avgSec && $avgSec > 0 ? round(60 / $avgSec, 1) : null;

        $end14 = $todayStart->addDays(14)->format('Y-m-d H:i:s');
        $dueDates = DB::table('study_flashcard_states')
            ->where('user_id', $userId)
            ->where('suspended', false)
            ->where('state', 'review')
            ->whereNotNull('due_at')
            ->where('due_at', '<', $end14)
            ->pluck('due_at');

        $forecastMap = [];
        for ($i = 0; $i < 14; $i++) {
            $day = $todayStart->addDays($i);
            $forecastMap[$day->format('Y-m-d')] = 0;
        }
        $todayKey = $todayStart->format('Y-m-d');
        foreach ($dueDates as $dt) {
            $dayKey = substr((string) $dt, 0, 10);
            if ($dayKey <= $todayKey) {
                $forecastMap[$todayKey]++;
            } elseif (isset($forecastMap[$dayKey])) {
                $forecastMap[$dayKey]++;
            }
        }
        $forecast14d = [];
        foreach ($forecastMap as $dateStr => $cnt) {
            $d = CarbonImmutable::parse($dateStr);
            $forecast14d[] = [
                'date' => $dateStr,
                'label' => $dateStr === $todayKey ? 'Hoje' : $d->format('d/m'),
                'count' => $cnt,
            ];
        }

        $revDates = DB::table('study_flashcard_reviews')
            ->where('user_id', $userId)
            ->where('reviewed_at', '>=', $d90)
            ->pluck('reviewed_at');

        $heatMap = [];
        for ($i = 89; $i >= 0; $i--) {
            $heatMap[$todayStart->subDays($i)->format('Y-m-d')] = 0;
        }
        foreach ($revDates as $dt) {
            $dayKey = substr((string) $dt, 0, 10);
            if (isset($heatMap[$dayKey])) {
                $heatMap[$dayKey]++;
            }
        }
        $heatmap90d = [];
        foreach ($heatMap as $dateStr => $cnt) {
            $heatmap90d[] = ['date' => $dateStr, 'count' => $cnt];
        }

        $byMateria = DB::table('study_flashcard_reviews as r')
            ->join('study_flashcards as c', 'c.id', '=', 'r.card_id')
            ->join('study_flashcard_decks as d', 'd.id', '=', 'c.deck_id')
            ->where('r.user_id', $userId)
            ->selectRaw('
                d.materia,
                COUNT(*) as reviews,
                SUM(CASE WHEN r.rating >= 2 THEN 1 ELSE 0 END) as passed
            ')
            ->groupBy('d.materia')
            ->orderByDesc('reviews')
            ->get()
            ->map(fn ($r) => [
                'materia' => $r->materia,
                'reviews' => (int) $r->reviews,
                'retention_pct' => (int) $r->reviews > 0 ? round(((int) $r->passed / (int) $r->reviews) * 100, 1) : null,
            ]);

        $leechesList = DB::table('study_flashcard_states as s')
            ->join('study_flashcards as c', 'c.id', '=', 's.card_id')
            ->join('study_flashcard_decks as d', 'd.id', '=', 'c.deck_id')
            ->where('s.user_id', $userId)
            ->where('s.suspended', false)
            ->where('s.lapses', '>=', 3)
            ->orderByDesc('s.lapses')
            ->orderBy('s.ease_factor')
            ->limit(15)
            ->get(['c.id', 'd.materia', 'd.assunto', 'c.frente', 's.lapses', 's.ease_factor'])
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'materia' => $r->materia,
                'assunto' => $r->assunto,
                'preview' => Str::limit(trim(strip_tags((string) $r->frente)), 110),
                'lapses' => (int) $r->lapses,
                'ease_pct' => (int) round(((float) $r->ease_factor) * 100),
            ]);

        return response()->json([
            'true_retention' => [
                'all' => $retAll,
                'mature' => $retMature,
                'd30' => $ret30,
                'd7' => $ret7,
            ],
            'maturity' => $maturity,
            'totals' => [
                'total_cards' => $totalCards,
                'total_reviews' => $totalReviewsAll,
                'reviews_today' => $reviewsToday,
                'reviews_7d' => $reviews7d,
                'reviews_30d' => (int) ($rev30->total ?? 0),
                'streak_days' => $this->computeStreak($userId, $now),
                'avg_ease_pct' => $mat && $mat->avg_ease ? (int) round(((float) $mat->avg_ease) * 100) : 250,
                'avg_interval_days' => $mat && $mat->avg_interval ? round((float) $mat->avg_interval, 1) : 0,
                'avg_duration_sec' => $avgSec,
                'cards_per_min' => $cardsPerMin,
            ],
            'rating_breakdown_30d' => [
                'again' => (int) ($rev30->r1 ?? 0),
                'hard' => (int) ($rev30->r2 ?? 0),
                'good' => (int) ($rev30->r3 ?? 0),
                'easy' => (int) ($rev30->r4 ?? 0),
            ],
            'forecast_14d' => $forecast14d,
            'heatmap_90d' => $heatmap90d,
            'by_materia' => $byMateria,
            'leeches' => $leechesList,
        ]);
    }

    protected function computeStreak(int $userId, CarbonImmutable $now): int
    {
        $rows = DB::table('study_flashcard_reviews')
            ->where('user_id', $userId)
            ->orderByDesc('reviewed_at')
            ->limit(2000)
            ->pluck('reviewed_at');

        if ($rows->isEmpty()) {
            return 0;
        }

        $days = [];
        foreach ($rows as $dt) {
            $days[substr((string) $dt, 0, 10)] = true;
        }

        $cursor = $now->startOfDay();
        if (!isset($days[$cursor->format('Y-m-d')])) {
            $cursor = $cursor->subDay();
        }

        $streak = 0;
        while (isset($days[$cursor->format('Y-m-d')])) {
            $streak++;
            $cursor = $cursor->subDay();
        }

        return $streak;
    }
}
