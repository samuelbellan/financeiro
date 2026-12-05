<?php

namespace App\Services\Concursos;

use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialQuestao;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Persiste os flashcards do "Onde erro" no motor de flashcards (conexão padrão),
 * um deck por capítulo, sem FK com o banco de concursos.
 */
class OndeErroCartoes
{
    private bool $ultimaFalhou = false;

    /** A última questão estava sendo gerada por outro processo (trava ocupada). */
    private bool $ultimaOcupada = false;

    /** Nos testes: recebe a lista de ids em vez de abrir o processo. */
    public static ?Closure $lancador = null;

    /** Mais que isso por vez fica para a aba (botão "Gerar cards"). */
    public const MAX_SEGUNDO_PLANO = 15;

    public function __construct(
        protected OndeErroGemini $gemini
    ) {}

    /**
     * Questões do capítulo que já tiveram erro: estado errando/revisando,
     * alguma tentativa errada no app, ou resultado_tec indicando erro.
     *
     * @return Collection<int, MaterialQuestao>
     */
    public function questoesQueEntram(int $capituloId): Collection
    {
        return MaterialQuestao::query()
            ->where('capitulo_id', $capituloId)
            ->with('ultimaTentativa')
            ->withExists(['tentativas as teve_erro_app' => fn ($t) => $t->where('acertou', false)])
            ->orderBy('ordem')
            ->orderBy('id')
            ->get()
            ->filter(fn (MaterialQuestao $q) => $this->jaTeveErro($q))
            ->values();
    }

    /**
     * Questões que entram no "Onde erro" e ainda não tiveram cards gerados.
     *
     * @return Collection<int, MaterialQuestao>
     */
    public function pendentes(int $capituloId): Collection
    {
        return $this->questoesQueEntram($capituloId)
            ->filter(fn (MaterialQuestao $q) => $q->cards_gerados_em === null)
            ->values();
    }

    public function jaTeveErro(MaterialQuestao $q): bool
    {
        if (in_array($q->estado(), ['errando', 'revisando'], true)) {
            return true;
        }

        if ($q->resultado_tec !== null && $q->resultado_tec !== 'certa') {
            return true;
        }

        if (array_key_exists('teve_erro_app', $q->getAttributes())) {
            return (bool) $q->getAttribute('teve_erro_app');
        }

        return $q->tentativas()->where('acertou', false)->exists();
    }

    /**
     * Acha ou cria o deck do capítulo na conexão padrão.
     */
    public function deckDoCapitulo(MaterialCapitulo $cap): object
    {
        $slug = "onde-erro-cap-{$cap->id}";

        $deck = DB::table('study_flashcard_decks')
            ->where('slug', $slug)
            ->first();

        if ($deck) {
            return $deck;
        }

        $cap->loadMissing('material.disciplina');

        $materia = $cap->material?->disciplina?->nome
            ?: ($cap->material?->titulo ?: 'Concursos');
        $assunto = $cap->titulo ?: "Capítulo {$cap->id}";
        $now = now();

        $id = DB::table('study_flashcard_decks')->insertGetId([
            'materia' => mb_substr($materia, 0, 120),
            'assunto' => mb_substr($assunto, 0, 200),
            'origem' => 'onde_erro',
            'slug' => $slug,
            'material_capitulo_id' => $cap->id,
            'cards_count' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return DB::table('study_flashcard_decks')->where('id', $id)->first();
    }

    /**
     * Gera e grava os flashcards de uma questão. Devolve quantos cards foram criados.
     */
    public function gerarParaQuestao(MaterialQuestao $q, bool $refazer = false): int
    {
        $this->ultimaFalhou = false;
        $this->ultimaOcupada = false;

        // Dois pedidos para a mesma questão (errou duas vezes seguidas, aba + segundo plano): só um gera.
        $trava = Cache::lock("onde-erro-questao-{$q->id}", 180);
        if (!$trava->get()) {
            $this->ultimaOcupada = true;

            return 0;
        }
        try {
            if (!$refazer && ($q->cards_gerados_em !== null || MaterialQuestao::whereKey($q->id)->whereNotNull('cards_gerados_em')->exists())) {
                return 0;
            }

            return $this->gerarComTrava($q, $refazer);
        } finally {
            $trava->release();
        }
    }

    /**
     * Gera os cards fora do pedido (o Gemini leva ~3 s por questão e o servidor é o artisan serve,
     * que seguraria a resposta): abre "php artisan concursos:onde-erro --ids=…" em outro processo.
     * Só questões com capítulo e ainda sem cards; o resto fica pendente na aba.
     *
     * @param  list<int>  $ids
     */
    public function gerarEmSegundoPlano(array $ids): void
    {
        if (!$ids || !config('services.gemini.key')) {
            return;
        }
        $ids = MaterialQuestao::whereKey($ids)->whereNotNull('capitulo_id')->whereNull('cards_gerados_em')
            ->orderBy('id')->limit(self::MAX_SEGUNDO_PLANO)->pluck('id')->all();
        if (!$ids) {
            return;
        }
        if (self::$lancador) {
            (self::$lancador)($ids);

            return;
        }
        if (app()->runningUnitTests()) {
            return;
        }

        $php = PHP_OS_FAMILY === 'Windows' ? preg_replace('/php-cgi\.exe$/i', 'php.exe', PHP_BINARY) : PHP_BINARY;
        $artisan = base_path('artisan');
        $log = storage_path('logs/onde-erro.log');
        $args = 'concursos:onde-erro --ids=' . implode(',', $ids) . ' --pausa=1';
        $cmd = PHP_OS_FAMILY === 'Windows'
            ? 'start "" /B ' . escapeshellarg($php) . ' ' . escapeshellarg($artisan) . " {$args} >> " . escapeshellarg($log) . ' 2>&1'
            : 'nohup ' . escapeshellarg($php) . ' ' . escapeshellarg($artisan) . " {$args} >> " . escapeshellarg($log) . ' 2>&1 &';
        try {
            pclose(popen($cmd, 'r'));
        } catch (\Throwable $e) {
            Log::warning('Onde erro: não consegui abrir o processo em segundo plano: ' . $e->getMessage());
        }
    }

    private function gerarComTrava(MaterialQuestao $q, bool $refazer): int
    {
        $cap = $q->capitulo;
        if (!$cap) {
            $this->ultimaFalhou = true;

            return 0;
        }

        // Ao refazer, os cards desta questão que já têm revisão ficam: o Gemini precisa vê-los para não repetir.
        $existentes = $this->cardsExistentesDeOutrasQuestoes($cap->id, $q->id, $refazer);
        $cards = $this->gemini->gerar($q, $existentes);

        if ($cards === null) {
            $this->ultimaFalhou = true;

            return 0;
        }

        $criados = DB::transaction(function () use ($cap, $q, $cards, $refazer): int {
            $deck = $this->deckDoCapitulo($cap);

            if ($refazer) {
                DB::table('study_flashcards')
                    ->where('deck_id', $deck->id)
                    ->where('material_questao_id', $q->id)
                    ->whereNotExists(function ($sub) {
                        $sub->selectRaw('1')
                            ->from('study_flashcard_reviews')
                            ->whereColumn('study_flashcard_reviews.card_id', 'study_flashcards.id');
                    })
                    ->delete();
            }

            $chavesExistentes = DB::table('study_flashcards')
                ->where('external_key', 'like', "mq:{$q->id}:%")
                ->pluck('external_key')
                ->flip()
                ->all();

            $ordem = (int) DB::table('study_flashcards')
                ->where('deck_id', $deck->id)
                ->max('ordem');

            $n = 1;
            $criados = 0;
            $now = now();

            foreach ($cards as $card) {
                if (($card['duplicado_de'] ?? null) !== null) {
                    continue;
                }

                while (isset($chavesExistentes["mq:{$q->id}:{$n}"])) {
                    $n++;
                }

                $externalKey = "mq:{$q->id}:{$n}";
                $chavesExistentes[$externalKey] = true;
                $n++;
                $ordem++;

                DB::table('study_flashcards')->upsert([
                    [
                        'deck_id' => $deck->id,
                        'material_questao_id' => $q->id,
                        'external_key' => $externalKey,
                        'tipo' => $card['tipo'],
                        'papel' => $card['papel'],
                        'letra' => $card['letra'] ?? null,
                        'topico' => $card['papel'],
                        'frente' => $card['frente'],
                        'resposta' => $card['resposta'],
                        'verso' => $card['verso'],
                        'dica' => $card['dica'] ?? null,
                        'ordem' => $ordem,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                ], ['external_key'], [
                    'deck_id',
                    'material_questao_id',
                    'tipo',
                    'papel',
                    'letra',
                    'topico',
                    'frente',
                    'resposta',
                    'verso',
                    'dica',
                    'ordem',
                    'updated_at',
                ]);

                $criados++;
            }

            $totalDeck = DB::table('study_flashcards')
                ->where('deck_id', $deck->id)
                ->count();

            DB::table('study_flashcard_decks')
                ->where('id', $deck->id)
                ->update([
                    'cards_count' => $totalDeck,
                    'updated_at' => $now,
                ]);

            return $criados;
        });

        $q->forceFill(['cards_gerados_em' => now()])->save();

        return $criados;
    }

    /**
     * @return array{criados:int, questoes:int, falhas:int, ocupadas:int}
     */
    public function gerarPendentes(int $capituloId, ?int $limite = null): array
    {
        $pendentes = $this->pendentes($capituloId);
        if ($limite !== null) {
            $pendentes = $pendentes->take(max(0, $limite));
        }

        $criados = 0;
        $questoes = 0;
        $falhas = 0;
        $ocupadas = 0;

        foreach ($pendentes as $q) {
            $n = $this->gerarParaQuestao($q, false);
            if ($this->ultimaOcupada) {
                $ocupadas++;
            } elseif ($this->ultimaFalhou) {
                $falhas++;
            } else {
                $questoes++;
                $criados += $n;
            }
        }

        return [
            'criados' => $criados,
            'questoes' => $questoes,
            'falhas' => $falhas,
            'ocupadas' => $ocupadas,
        ];
    }

    public function ultimaChamadaFalhou(): bool
    {
        return $this->ultimaFalhou;
    }

    /**
     * @return list<array{id:int,frente:string}>
     */
    public function cardsExistentesDeOutrasQuestoes(int $capituloId, int $questaoId, bool $comRevisadosDaQuestao = false): array
    {
        $deck = DB::table('study_flashcard_decks')
            ->where('slug', "onde-erro-cap-{$capituloId}")
            ->first();

        if (!$deck) {
            return [];
        }

        return DB::table('study_flashcards')
            ->where('deck_id', $deck->id)
            ->where(function ($query) use ($questaoId, $comRevisadosDaQuestao) {
                $query->whereNull('material_questao_id')
                    ->orWhere('material_questao_id', '!=', $questaoId);
                if ($comRevisadosDaQuestao) {
                    $query->orWhereExists(fn ($sub) => $sub->selectRaw('1')
                        ->from('study_flashcard_reviews')
                        ->whereColumn('study_flashcard_reviews.card_id', 'study_flashcards.id'));
                }
            })
            ->orderBy('id')
            ->get(['id', 'frente'])
            ->map(fn ($c) => ['id' => (int) $c->id, 'frente' => (string) $c->frente])
            ->all();
    }
}
