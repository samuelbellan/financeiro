<?php

namespace App\Services\Concursos;

use App\Models\Concursos\GlossarioTermo;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Cada termo do glossário com definição vira um flashcard ("O que é X?") no deck "Glossário" da matéria,
 * no motor de flashcards (conexão padrão). Editar o termo atualiza o card; apagar o termo apaga o card
 * (e as revisões dele). Falha aqui nunca impede salvar o termo.
 */
class GlossarioCartoes
{
    public const ORIGEM = 'glossario';

    public static function chave(int $termoId): string
    {
        return "glo:{$termoId}";
    }

    public function sincronizar(GlossarioTermo $t): void
    {
        try {
            if (!$t->definicao) {
                $this->remover($t->id);

                return;
            }
            $deck = $this->deckDa($t);
            $now = now();
            $frente = 'O que é ' . $t->rotulo() . '?';
            $verso = trim(($t->serve_para ? 'Para que serve: ' . $t->serve_para : '') . ($t->assunto ? "\n\nAssunto: " . $t->assunto : ''));
            $ordem = (int) DB::table('study_flashcards')->where('deck_id', $deck->id)->max('ordem') + 1;
            DB::table('study_flashcards')->upsert([[
                'deck_id' => $deck->id,
                'external_key' => self::chave($t->id),
                'tipo' => 'basico',
                'topico' => 'glossario',
                'frente' => mb_substr($frente, 0, 1000),
                'resposta' => $t->definicao,
                'verso' => $verso, // NOT NULL no motor de flashcards
                'dica' => $t->sigla && mb_strtolower($t->sigla) !== mb_strtolower($t->termo) ? 'Sigla: ' . $t->sigla : null,
                'material_questao_id' => $t->questao_id,
                'ordem' => $ordem,
                'created_at' => $now,
                'updated_at' => $now,
            ]], ['external_key'], ['frente', 'resposta', 'verso', 'dica', 'material_questao_id', 'updated_at']);
            $this->contar($deck->id);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function remover(int $termoId): void
    {
        try {
            $card = DB::table('study_flashcards')->where('external_key', self::chave($termoId))->first();
            if (!$card) {
                return;
            }
            DB::transaction(function () use ($card) {
                DB::table('study_flashcard_reviews')->where('card_id', $card->id)->delete();
                DB::table('study_flashcard_states')->where('card_id', $card->id)->delete();
                DB::table('study_flashcards')->where('id', $card->id)->delete();
            });
            $this->contar($card->deck_id);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function deckDa(GlossarioTermo $t): object
    {
        $slug = "glossario-mat-{$t->material_id}";
        if ($deck = DB::table('study_flashcard_decks')->where('slug', $slug)->first()) {
            return $deck;
        }
        $t->loadMissing('material.disciplina');
        $materia = $t->material?->disciplina?->nome ?: ($t->material?->titulo ?: 'Concursos');
        $now = now();
        $id = DB::table('study_flashcard_decks')->insertGetId([
            'materia' => mb_substr($materia, 0, 120),
            'assunto' => 'Glossário · ' . mb_substr((string) $t->material?->titulo, 0, 180),
            'origem' => self::ORIGEM,
            'slug' => $slug,
            'cards_count' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return DB::table('study_flashcard_decks')->where('id', $id)->first();
    }

    private function contar(int $deckId): void
    {
        DB::table('study_flashcard_decks')->where('id', $deckId)
            ->update(['cards_count' => DB::table('study_flashcards')->where('deck_id', $deckId)->count(), 'updated_at' => now()]);
    }
}
