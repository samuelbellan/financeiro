<?php

namespace App\Services\Concursos;

use App\Models\Concursos\MaterialQuestao;
use App\Models\Concursos\MaterialTentativa;
use Illuminate\Support\Collection;

/**
 * Números da resolução no app: causas dos erros, tempo por questão, certeza da resposta
 * (sei/acho/chute), certeza por alternativa (selos) e favoritas. Recebe as questões com
 * with('tentativas') e, opcionalmente, só as tentativas de uma rodada.
 */
class EstatisticasResolucao
{
    /** @param Collection<int, MaterialQuestao> $questoes */
    public static function de(Collection $questoes, ?callable $filtro = null): array
    {
        $gab = $questoes->pluck('gabarito', 'id');
        $tent = $questoes->flatMap(fn ($q) => $q->tentativas);
        $tent = ($filtro ? $tent->filter($filtro) : $tent)->values(); // when() executaria o filtro como condição
        $erradas = $tent->where('acertou', false);

        $motivos = collect(MaterialTentativa::MOTIVOS)->map(fn ($m, $k) => ['nome' => $m[0], 'desc' => $m[1], 'n' => $erradas->where('motivo_erro', $k)->count()])
            ->filter(fn ($m) => $m['n'] > 0)->sortByDesc('n');

        $comTempo = $tent->filter(fn ($t) => $t->tempo_seg !== null && $t->tempo_seg > 0);
        $media = fn (Collection $c) => $c->isNotEmpty() ? (int) round($c->avg('tempo_seg')) : null;

        $certezas = collect(MaterialQuestao::CERTEZAS)->map(function ($nome, $k) use ($tent) {
            $c = $tent->where('certeza', $k);

            return ['nome' => $nome, 'n' => $c->count(), 'pct' => $c->isNotEmpty() ? (int) round($c->where('acertou', true)->count() / $c->count() * 100) : null];
        })->filter(fn ($c) => $c['n'] > 0);

        // Selo certo: "é esta" (certeza/acho) na letra do gabarito; "está errada" fora dele.
        $selos = [];
        foreach ($tent as $t) {
            foreach ($t->selos ?? [] as $letra => $s) {
                $selos[$s]['n'] = ($selos[$s]['n'] ?? 0) + 1;
                $certo = $s === 'errada' ? $letra !== $gab[$t->questao_id] : $letra === $gab[$t->questao_id];
                $selos[$s]['certos'] = ($selos[$s]['certos'] ?? 0) + ($certo ? 1 : 0);
            }
        }
        $selos = collect(MaterialTentativa::SELOS)->map(fn ($nome, $k) => isset($selos[$k])
            ? ['nome' => $nome, 'n' => $selos[$k]['n'], 'pct' => (int) round($selos[$k]['certos'] / $selos[$k]['n'] * 100)] : null)->filter();

        return [
            'tentativas' => $tent->count(),
            'erradas' => $erradas->count(),
            'com_motivo' => $erradas->whereNotNull('motivo_erro')->count(),
            'motivos' => $motivos,
            'tempo' => [
                'n' => $comTempo->count(),
                'media' => $media($comTempo),
                'acertos' => $media($comTempo->where('acertou', true)),
                'erros' => $media($comTempo->where('acertou', false)),
                'total' => (int) $comTempo->sum('tempo_seg'),
            ],
            'certezas' => $certezas,
            'selos' => $selos,
            'com_selos' => $tent->filter(fn ($t) => !empty($t->selos))->count(),
            'favoritas' => $questoes->whereNotNull('favorita_em')->count(),
        ];
    }

    public static function duracao(?int $s): string
    {
        if ($s === null) {
            return '—';
        }

        return $s >= 3600 ? intdiv($s, 3600) . 'h' . str_pad((string) intdiv($s % 3600, 60), 2, '0', STR_PAD_LEFT)
            : ($s >= 60 ? intdiv($s, 60) . 'min' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT) . 's' : $s . 's');
    }
}
