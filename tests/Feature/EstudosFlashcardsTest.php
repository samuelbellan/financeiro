<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureConcursosHabilitado;
use App\Http\Middleware\RegistraUsoConcursos;
use App\Models\User;
use App\Services\FlashcardSrsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EstudosFlashcardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_srs_algorithm_schedules_learning_review_and_lapses(): void
    {
        $srs = new FlashcardSrsService();
        $now = CarbonImmutable::parse('2026-11-28 10:00:00', 'UTC');

        $newState = [
            'state' => 'new',
            'interval_days' => 0.0,
            'ease_factor' => 2.5,
            'stability' => 0.0,
            'difficulty' => 5.0,
            'reps' => 0,
            'lapses' => 0,
            'step_index' => 0,
        ];

        $step1 = $srs->schedule($newState, 3, $now);
        $this->assertSame('learning', $step1['state']);
        $this->assertSame(1, $step1['step_index']);
        $this->assertSame('10 min', $step1['label']);

        $grad = $srs->schedule($step1, 3, $now);
        $this->assertSame('review', $grad['state']);
        $this->assertSame(1.0, $grad['interval_days']);
        $this->assertSame('1 dia', $grad['label']);

        $easy = $srs->schedule($grad, 4, $now);
        $this->assertSame('review', $easy['state']);
        $this->assertGreaterThan(2.5, $easy['ease_factor']);
        $this->assertGreaterThanOrEqual(3.0, $easy['interval_days']);

        $lapse = $srs->schedule($easy, 1, $now);
        $this->assertSame('relearning', $lapse['state']);
        $this->assertSame(1, $lapse['lapses']);
        $this->assertLessThan($easy['ease_factor'], $lapse['ease_factor']);

        $previews = $srs->previewIntervals($newState, $now);
        $this->assertCount(4, $previews);
        $this->assertSame('1 min', $previews[1]);
        $this->assertSame('4 dias', $previews[4]);
    }

    public function test_concursos_flashcards_page_and_api_endpoints(): void
    {
        $this->withoutMiddleware([EnsureConcursosHabilitado::class, RegistraUsoConcursos::class]);
        $user = User::factory()->create();

        // Página HTML em /concursos/flashcards com a aba ativa no menu superior
        $page = $this->actingAs($user)->get('/concursos/flashcards');
        $page->assertOk()
            ->assertSee('Flashcards')
            ->assertSee('concursos-flashcards-app')
            ->assertSee('aria-current="page"', false);

        // Cria deck + card manual
        $createRes = $this->actingAs($user)->postJson('/concursos/flashcards/cards', [
            'materia' => 'Direito Tributário',
            'assunto' => 'Imunidades',
            'tipo' => 'certo_errado',
            'frente' => 'Imunidade tem origem constitucional.',
            'resposta' => 'Certo',
            'verso' => 'Prevista na CF/88, art. 150, VI.',
            'dica' => 'Lembre da CF/88.',
        ]);
        $createRes->assertStatus(201)->assertJson(['ok' => true]);
        $cardId = $createRes->json('card_id');

        // Overview agrupa por matéria e assunto
        $overview = $this->actingAs($user)->getJson('/concursos/flashcards/overview');
        $overview->assertOk()
            ->assertJsonPath('summary.total_cards', 1)
            ->assertJsonPath('summary.new_cards', 1)
            ->assertJsonPath('materias.0.materia', 'Direito Tributário')
            ->assertJsonPath('materias.0.assuntos.0.assunto', 'Imunidades');

        // Queue retorna o card com 4 previews
        $queue = $this->actingAs($user)->getJson('/concursos/flashcards/queue?materia=Direito+Tribut%C3%A1rio&limit=10');
        $queue->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('cards.0.id', $cardId);
        $this->assertCount(4, $queue->json('cards.0.previews'));

        // Review rating=4 (Easy -> gradua direto para review 4 dias)
        $rev = $this->actingAs($user)->postJson('/concursos/flashcards/review', [
            'card_id' => $cardId,
            'rating' => 4,
            'duration_ms' => 3500,
        ]);
        $rev->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('next_state', 'review')
            ->assertJsonPath('requeue', false);

        // Metrics calcula totais, maturidade, forecast e heatmap
        $metrics = $this->actingAs($user)->getJson('/concursos/flashcards/metrics');
        $metrics->assertOk()
            ->assertJsonPath('totals.total_reviews', 1)
            ->assertJsonPath('totals.reviews_today', 1)
            ->assertJsonPath('totals.streak_days', 1)
            ->assertJsonPath('maturity.young', 1)
            ->assertJsonPath('rating_breakdown_30d.easy', 1)
            ->assertJsonPath('by_materia.0.materia', 'Direito Tributário');
        $this->assertCount(14, $metrics->json('forecast_14d'));
        $this->assertCount(90, $metrics->json('heatmap_90d'));

        // Suspend
        $susp = $this->actingAs($user)->postJson('/concursos/flashcards/suspend', [
            'card_id' => $cardId,
            'suspended' => true,
        ]);
        $susp->assertOk()->assertJson(['ok' => true, 'suspended' => true]);
        $this->assertSame(1, DB::table('study_flashcard_states')->where('card_id', $cardId)->where('suspended', true)->count());
    }
}
