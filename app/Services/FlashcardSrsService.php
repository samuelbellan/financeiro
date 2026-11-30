<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Motor de Repetição Espaçada (SRS) inspirado no Anki SM-2 + métricas FSRS (Estabilidade e Dificuldade).
 *
 * Ratings:
 *  1 = Errei (Again)
 *  2 = Difícil (Hard)
 *  3 = Bom (Good)
 *  4 = Fácil (Easy)
 */
class FlashcardSrsService
{
    /** Passos iniciais de aprendizagem em minutos (Anki padrão). */
    public const LEARNING_STEPS_MIN = [1, 10];

    /** Passos de reaprendizagem após lapso em minutos. */
    public const RELEARNING_STEPS_MIN = [10];

    /** Intervalo de graduação (Bom no último passo de aprendizagem), em dias. */
    public const GRADUATING_INTERVAL_DAYS = 1.0;

    /** Intervalo imediato para Fácil em card novo/aprendendo, em dias. */
    public const EASY_INTERVAL_DAYS = 4.0;

    /** Ease factor inicial (250%) e mínimo (130%). */
    public const INITIAL_EASE = 2.5;
    public const MIN_EASE = 1.3;

    /** Limiar de lapsos para marcar como sanguessuga (leech). */
    public const LEECH_THRESHOLD = 8;

    /** Limiar em dias para considerar um card "maduro" (Anki padrão = 21 dias). */
    public const MATURE_INTERVAL_DAYS = 21.0;

    /** Intervalo máximo (1 ano). */
    public const MAX_INTERVAL_DAYS = 365.0;

    /**
     * Calcula o próximo estado de um card dado o estado atual e o rating (1..4).
     *
     * @param array{
     *   state: string,
     *   interval_days: float,
     *   ease_factor: float,
     *   stability: float,
     *   difficulty: float,
     *   reps: int,
     *   lapses: int,
     *   step_index: int
     * } $current
     * @return array{
     *   state: string,
     *   due_at: CarbonImmutable,
     *   interval_days: float,
     *   ease_factor: float,
     *   stability: float,
     *   difficulty: float,
     *   reps: int,
     *   lapses: int,
     *   step_index: int,
     *   label: string
     * }
     */
    public function schedule(array $current, int $rating, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');
        $state = $current['state'] ?? 'new';
        $interval = (float) ($current['interval_days'] ?? 0.0);
        $ease = max(self::MIN_EASE, (float) ($current['ease_factor'] ?? self::INITIAL_EASE));
        $stability = (float) ($current['stability'] ?? 0.0);
        $difficulty = (float) ($current['difficulty'] ?? 5.0);
        $reps = (int) ($current['reps'] ?? 0);
        $lapses = (int) ($current['lapses'] ?? 0);
        $step = (int) ($current['step_index'] ?? 0);

        // Atualiza dificuldade estilo FSRS (1.0 = muito fácil .. 10.0 = muito difícil)
        $diffDelta = match ($rating) {
            1 => 1.2,
            2 => 0.45,
            3 => -0.15,
            4 => -0.6,
            default => 0.0,
        };
        $newDifficulty = round(min(10.0, max(1.0, $difficulty + $diffDelta)), 2);

        if ($state === 'new' || $state === 'learning') {
            $steps = self::LEARNING_STEPS_MIN;
            if ($rating === 1) {
                $mins = $steps[0];
                return $this->pack('learning', $now->addMinutes($mins), $mins / 1440.0, $ease, max(0.1, $stability), $newDifficulty, $reps, $lapses, 0);
            }
            if ($rating === 2) {
                $curMin = $steps[min($step, count($steps) - 1)];
                $nextMin = $step === 0 && count($steps) > 1 ? (int) round(($steps[0] + $steps[1]) / 2) : (int) round($curMin * 1.5);
                return $this->pack('learning', $now->addMinutes($nextMin), $nextMin / 1440.0, $ease, max(0.3, $stability), $newDifficulty, $reps + 1, $lapses, $step);
            }
            if ($rating === 4) {
                $days = self::EASY_INTERVAL_DAYS;
                return $this->pack('review', $now->addDays((int) $days), $days, $ease, $days, $newDifficulty, $reps + 1, $lapses, 0);
            }
            // rating === 3 (Good)
            $nextStep = $step + 1;
            if ($nextStep < count($steps)) {
                $mins = $steps[$nextStep];
                return $this->pack('learning', $now->addMinutes($mins), $mins / 1440.0, $ease, max(0.4, $stability), $newDifficulty, $reps + 1, $lapses, $nextStep);
            }
            $days = self::GRADUATING_INTERVAL_DAYS;
            return $this->pack('review', $now->addDays((int) $days), $days, $ease, $days, $newDifficulty, $reps + 1, $lapses, 0);
        }

        if ($state === 'relearning') {
            $steps = self::RELEARNING_STEPS_MIN;
            if ($rating === 1) {
                $mins = $steps[0];
                return $this->pack('relearning', $now->addMinutes($mins), $mins / 1440.0, $ease, max(0.2, $stability * 0.5), $newDifficulty, $reps, $lapses, 0);
            }
            if ($rating === 2) {
                $mins = (int) round($steps[0] * 1.5);
                return $this->pack('relearning', $now->addMinutes($mins), $mins / 1440.0, $ease, max(0.5, $stability), $newDifficulty, $reps + 1, $lapses, $step);
            }
            $gradDays = max(1.0, round(max($interval, 1.0) * ($rating === 4 ? 1.5 : 1.0)));
            $gradDays = min(self::MAX_INTERVAL_DAYS, $gradDays);
            return $this->pack('review', $now->addDays((int) $gradDays), $gradDays, $ease, $gradDays, $newDifficulty, $reps + 1, $lapses, 0);
        }

        // state === 'review'
        $baseInterval = max(1.0, $interval);
        if ($rating === 1) {
            // Lapso: reduz ease em 0.20, incrementa lapses, entra em relearning
            $newEase = max(self::MIN_EASE, round($ease - 0.20, 2));
            $mins = self::RELEARNING_STEPS_MIN[0];
            $newStab = round(max(0.5, $baseInterval * 0.25), 2);
            return $this->pack('relearning', $now->addMinutes($mins), max(1.0, round($baseInterval * 0.2)), $newEase, $newStab, $newDifficulty, $reps, $lapses + 1, 0, self::formatIntervalMinutes($mins));
        }

        if ($rating === 2) {
            $newEase = max(self::MIN_EASE, round($ease - 0.15, 2));
            $nextDays = min(self::MAX_INTERVAL_DAYS, max($baseInterval + 1.0, round($baseInterval * 1.2)));
            return $this->pack('review', $now->addDays((int) $nextDays), $nextDays, $newEase, $nextDays, $newDifficulty, $reps + 1, $lapses, 0);
        }

        if ($rating === 3) {
            $nextDays = min(self::MAX_INTERVAL_DAYS, max($baseInterval + 1.0, round($baseInterval * $ease)));
            return $this->pack('review', $now->addDays((int) $nextDays), $nextDays, $ease, $nextDays, $newDifficulty, $reps + 1, $lapses, 0);
        }

        // rating === 4 (Easy)
        $newEase = round($ease + 0.15, 2);
        $nextDays = min(self::MAX_INTERVAL_DAYS, max($baseInterval + 2.0, round($baseInterval * $ease * 1.3)));
        return $this->pack('review', $now->addDays((int) $nextDays), $nextDays, $newEase, $nextDays, $newDifficulty, $reps + 1, $lapses, 0);
    }

    /**
     * Retorna a prévia de intervalo legível para os 4 botões (1..4).
     *
     * @return array<int, string>
     */
    public function previewIntervals(array $current, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');
        $out = [];
        foreach ([1, 2, 3, 4] as $rating) {
            $res = $this->schedule($current, $rating, $now);
            $out[$rating] = $res['label'];
        }
        return $out;
    }

    public static function formatIntervalDays(float $days): string
    {
        if ($days < 1.0) {
            return self::formatIntervalMinutes((int) max(1, round($days * 1440)));
        }
        $d = (int) round($days);
        if ($d === 1) {
            return '1 dia';
        }
        if ($d < 30) {
            return "{$d} dias";
        }
        if ($d < 365) {
            $months = round($d / 30.0, 1);
            $mStr = $months == floor($months) ? (string) (int) $months : str_replace('.', ',', (string) $months);
            return $months == 1.0 ? '1 mês' : "{$mStr} meses";
        }
        $years = round($d / 365.0, 1);
        $yStr = $years == floor($years) ? (string) (int) $years : str_replace('.', ',', (string) $years);
        return $years == 1.0 ? '1 ano' : "{$yStr} anos";
    }

    public static function formatIntervalMinutes(int $mins): string
    {
        if ($mins < 60) {
            return "{$mins} min";
        }
        $h = (int) round($mins / 60);
        return "{$h} h";
    }

    protected function pack(
        string $state,
        CarbonImmutable $dueAt,
        float $intervalDays,
        float $ease,
        float $stability,
        float $difficulty,
        int $reps,
        int $lapses,
        int $stepIndex,
        ?string $overrideLabel = null
    ): array {
        return [
            'state' => $state,
            'due_at' => $dueAt,
            'interval_days' => round($intervalDays, 4),
            'ease_factor' => round($ease, 2),
            'stability' => round($stability, 2),
            'difficulty' => round($difficulty, 2),
            'reps' => $reps,
            'lapses' => $lapses,
            'step_index' => $stepIndex,
            'label' => $overrideLabel ?? self::formatIntervalDays($intervalDays),
        ];
    }
}
