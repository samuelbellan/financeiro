<?php

namespace App\Services\Concursos;

use App\Models\Concursos\MaterialRodada;
use App\Models\Concursos\Tentativa;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Aba Revisões: os cadernos do TEC que entraram por último, os feitos por último (no TEC ou no app)
 * e o que foi feito em cada dia da semana. Parte das questões de material do aluno, já com as
 * tentativas carregadas e a coluna cadernos_tec.
 */
class PainelRevisoes
{
    private const DIAS = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'];

    public function __construct(private TecCadernosNovos $tec)
    {
    }

    /** Instante gravado pelo app → no fuso do aluno. */
    private static function local(\DateTimeInterface $d): CarbonImmutable
    {
        return CarbonImmutable::instance($d)->setTimezone(config('concursos.fuso'));
    }

    /**
     * Um item por caderno do TEC presente nas questões.
     *
     * @return Collection<string, array>
     */
    public function cadernos(Collection $questoes, Collection $materiais): Collection
    {
        $registro = $this->tec->registro();
        $out = [];
        foreach ($questoes as $q) {
            foreach ($q->cadernos_tec ?? [] as $c) {
                $id = (string) $c['id'];
                $out[$id] ??= ['id' => $id, 'nome' => $c['nome'], 'material' => $materiais[$q->material_id],
                    'data_tec' => $c['data'] ?? null, 'total' => 0, 'feitas' => 0, 'erradas' => 0, 'criado' => null];
                $out[$id]['total']++;
                $out[$id]['feitas'] += ($c['feita'] ?? true) ? 1 : 0;
                $out[$id]['erradas'] += !empty($c['errou']) ? 1 : 0;
                if ($q->created_at && (!$out[$id]['criado'] || $q->created_at->lt($out[$id]['criado']))) {
                    $out[$id]['criado'] = $q->created_at;
                }
            }
        }

        return collect($out)->map(function (array $c) use ($registro) {
            // Quando entrou no app: o registro da importação; nos antigos, a questão mais velha dele.
            $importado = $registro[$c['id']]['importado_em'] ?? null;
            $quando = $importado ? Carbon::parse($importado) : $c['criado'];
            $c['adicionado'] = $quando ? self::local($quando) : null;
            $c['tec_pct'] = $c['feitas'] ? (int) round(($c['feitas'] - $c['erradas']) / $c['feitas'] * 100) : null;

            return $c;
        });
    }

    public function adicionados(Collection $cadernos, int $n = 6): Collection
    {
        return $cadernos->filter(fn ($c) => $c['adicionado'])
            ->sortByDesc(fn ($c) => $c['adicionado']->format('YmdHis') . str_pad($c['id'], 12, '0', STR_PAD_LEFT))
            ->take($n)->values();
    }

    /** Cada caderno entra uma vez, pelo que for mais recente: a rodada no app ou a resolução no TEC. */
    public function feitos(Collection $cadernos, Collection $questoes, int $n = 6): Collection
    {
        $porRodada = $questoes->flatMap(fn ($q) => $q->tentativas)->whereNotNull('rodada_id')->groupBy('rodada_id');
        $rodadas = MaterialRodada::whereIn('material_id', $questoes->pluck('material_id')->unique()->values())
            ->whereNotNull('caderno_tec')->orderBy('id')->get();

        $app = [];
        foreach ($rodadas as $r) {
            $ids = array_flip(array_map('intval', $r->questoes));
            $resp = ($porRodada[$r->id] ?? collect())->filter(fn ($t) => isset($ids[$t->questao_id]))->sortBy('id')->unique('questao_id');
            $quando = $r->terminada_em ?? $resp->max('created_at');
            if (!$quando || (isset($app[$r->caderno_tec]) && $app[$r->caderno_tec]['quando']->gt($quando))) {
                continue;
            }
            $quando = self::local($quando);
            $app[$r->caderno_tec] = ['onde' => 'app', 'quando' => $quando, 'rodada' => $r->id, 'terminada' => $r->terminada_em !== null,
                'feitas' => $resp->count(), 'de' => count($ids),
                'pct' => $resp->isNotEmpty() ? (int) round($resp->where('acertou', true)->count() / $resp->count() * 100) : null];
        }

        return $cadernos->map(function (array $c) use ($app) {
            $tec = $c['data_tec'] && $c['feitas']
                ? ['onde' => 'TEC', 'quando' => CarbonImmutable::parse($c['data_tec'], config('concursos.fuso')), 'rodada' => null, 'terminada' => $c['feitas'] === $c['total'],
                    'feitas' => $c['feitas'], 'de' => $c['total'], 'pct' => $c['tec_pct']]
                : null;
            $a = $app[$c['id']] ?? null;
            $ultimo = $a && (!$tec || $a['quando']->startOfDay()->gte($tec['quando'])) ? $a : $tec;

            return $ultimo ? $c + ['ultimo' => $ultimo] : null;
        })->filter()
            ->sortByDesc(fn ($c) => $c['ultimo']['quando']->format('YmdHis') . str_pad($c['id'], 12, '0', STR_PAD_LEFT))
            ->take($n)->values();
    }

    /**
     * Semana de segunda a domingo ($atras semanas antes da atual): questões refeitas no app por
     * matéria, cadernos resolvidos no TEC e questões do banco, em cada dia.
     */
    public function semana(int $userId, Collection $cadernos, Collection $questoes, Collection $materiais, int $atras = 0): array
    {
        $inicio = CarbonImmutable::today(config('concursos.fuso'))->startOfWeek(Carbon::MONDAY)->subWeeks($atras);
        $fim = $inicio->addDays(6)->endOfDay();

        $app = [];
        foreach ($questoes as $q) {
            foreach ($q->tentativas as $t) {
                if ($t->created_at->betweenIncluded($inicio, $fim)) {
                    $app[self::local($t->created_at)->toDateString()][$q->material_id][] = (bool) $t->acertou;
                }
            }
        }
        $banco = Tentativa::where('user_id', $userId)->whereBetween('created_at', [$inicio->utc(), $fim->utc()])->get(['correta', 'created_at'])
            ->groupBy(fn ($t) => self::local($t->created_at)->toDateString());
        $tec = $cadernos->filter(fn ($c) => $c['data_tec'] && $c['feitas'])->groupBy('data_tec');

        $dias = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $inicio->addDays($i);
            $chave = $d->toDateString();
            $atividades = [];
            foreach ($tec[$chave] ?? [] as $c) {
                $atividades[] = ['tipo' => 'Caderno no TEC', 'titulo' => $c['nome'], 'material' => $c['material'], 'questoes' => $c['feitas'], 'pct' => $c['tec_pct']];
            }
            foreach ($app[$chave] ?? [] as $mid => $r) {
                $atividades[] = ['tipo' => 'Refeitas no app', 'titulo' => $materiais[$mid]->titulo, 'material' => $materiais[$mid], 'questoes' => count($r),
                    'pct' => (int) round(count(array_filter($r)) / count($r) * 100)];
            }
            if ($b = $banco[$chave] ?? null) {
                $atividades[] = ['tipo' => 'Banco de questões', 'titulo' => 'Questões avulsas e da meta', 'material' => null, 'questoes' => $b->count(),
                    'pct' => (int) round($b->where('correta', true)->count() / $b->count() * 100)];
            }
            $dias[] = ['data' => $d, 'nome' => self::DIAS[$i], 'atividades' => $atividades,
                'questoes' => array_sum(array_column($atividades, 'questoes'))];
        }

        return ['atras' => $atras, 'inicio' => $inicio, 'fim' => $fim, 'dias' => $dias,
            'questoes' => array_sum(array_column($dias, 'questoes')),
            'ativos' => count(array_filter($dias, fn ($d) => $d['questoes'] > 0))];
    }
}
