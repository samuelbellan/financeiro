<?php

namespace App\Services\Concursos;

use App\Models\Concursos\MaterialQuestao;
use Illuminate\Support\Collection;

/**
 * Números de desempenho das questões de um material (ou de vários): resultado no TEC, tentativas
 * no app (quantas, % de acerto, chutes, erros repetidos) e a situação na fila. Agrupa por assunto
 * do TEC, caderno, ponto do resumo ou matéria e aponta os "pontos de atenção".
 * As questões precisam vir com with('tentativas').
 */
class DesempenhoQuestoes
{
    /** Deixa ultimaTentativa pronta a partir das tentativas já carregadas (evita outra consulta). */
    public static function prepararUltima(Collection $qs): Collection
    {
        return $qs->each(fn (MaterialQuestao $q) => $q->setRelation('ultimaTentativa', $q->tentativas->sortBy('id')->last()));
    }

    public static function linha(Collection $qs): array
    {
        $tent = $qs->flatMap(fn ($q) => $q->tentativas);
        $acertos = $tent->where('acertou', true)->count();
        $tecCertas = $qs->where('resultado_tec', 'certa')->count();
        $tecErradas = $qs->where('resultado_tec', 'errada')->count();
        $estados = $qs->countBy(fn ($q) => $q->estado())->all();
        $reincidentes = $qs->filter(fn ($q) => $q->tentativas->where('acertou', false)->count() >= 2)->count();
        $ultima = $tent->max('created_at');

        $l = [
            'total' => $qs->count(),
            'tec_certas' => $tecCertas,
            'tec_erradas' => $tecErradas,
            // Só faz sentido quando as certas também foram importadas (cadernos de erros só têm erradas).
            'tec_pct' => $tecCertas > 0 ? (int) round($tecCertas / max(1, $tecCertas + $tecErradas) * 100) : null,
            'feitas' => $qs->filter(fn ($q) => $q->tentativas->isNotEmpty())->count(),
            'tentativas' => $tent->count(),
            'acertos' => $acertos,
            'app_pct' => $tent->isNotEmpty() ? (int) round($acertos / $tent->count() * 100) : null,
            'chutes' => $tent->where('acertou', true)->where('certeza', 'chute')->count(),
            'reincidentes' => $reincidentes,
            'errando' => $estados['errando'] ?? 0,
            'revisando' => $estados['revisando'] ?? 0,
            'dominado' => $estados['dominado'] ?? 0,
            'hoje' => $qs->filter(fn ($q) => $q->naFilaHoje())->count(),
            'ultima' => $ultima,
        ];
        $l['atencao'] = self::pontuar($l);
        $l['motivos'] = self::motivos($l);

        return $l;
    }

    /**
     * Uma linha por grupo. $chave devolve [id, título] ou null (fica fora).
     *
     * @return Collection<int, array>
     */
    public static function agrupar(Collection $qs, callable $chave): Collection
    {
        $grupos = [];
        foreach ($qs as $q) {
            $k = $chave($q);
            if ($k === null || $k[0] === null || $k[0] === '') {
                continue;
            }
            $grupos[$k[0]]['titulo'] = $k[1];
            $grupos[$k[0]]['qs'][] = $q;
        }

        return collect($grupos)->map(fn ($g, $id) => ['id' => $id, 'titulo' => $g['titulo']] + self::linha(collect($g['qs'])))->values();
    }

    /** Grupos que pedem atenção, do pior para o melhor (no máximo $n). */
    public static function atencao(Collection $linhas, int $n = 8): Collection
    {
        return $linhas->filter(fn ($l) => $l['atencao'] >= 2)->sortByDesc('atencao')->take($n)->values();
    }

    /** Peso do grupo: ainda erra, erra de novo depois de revisar, % baixo no app, acerta no chute. */
    private static function pontuar(array $l): float
    {
        $p = $l['errando'] * 1.0 + $l['reincidentes'] * 3.0 + $l['chutes'] * 1.0;
        if ($l['app_pct'] !== null && $l['tentativas'] >= 2 && $l['app_pct'] < 70) {
            $p += (70 - $l['app_pct']) / 10;
        }
        if ($l['tec_pct'] !== null && $l['tec_certas'] + $l['tec_erradas'] >= 5 && $l['tec_pct'] < 60) {
            $p += (60 - $l['tec_pct']) / 15;
        }

        return round($p, 1);
    }

    /** @return list<string> */
    private static function motivos(array $l): array
    {
        $m = [];
        if ($l['errando']) {
            $m[] = $l['errando'] . ' ainda erro';
        }
        if ($l['reincidentes']) {
            $m[] = $l['reincidentes'] . ' errada' . ($l['reincidentes'] > 1 ? 's' : '') . ' 2+ vezes no app';
        }
        if ($l['app_pct'] !== null && $l['tentativas'] >= 2 && $l['app_pct'] < 70) {
            $m[] = "{$l['app_pct']}% de acerto no app ({$l['tentativas']} tentativas)";
        }
        if ($l['tec_pct'] !== null && $l['tec_certas'] + $l['tec_erradas'] >= 5 && $l['tec_pct'] < 60) {
            $m[] = "{$l['tec_pct']}% no TEC";
        }
        if ($l['chutes']) {
            $m[] = $l['chutes'] . ' acerto' . ($l['chutes'] > 1 ? 's' : '') . ' no chute';
        }

        return $m;
    }
}
