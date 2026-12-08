<?php

namespace App\Services\Concursos;

use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialTentativa;
use App\Models\Concursos\Tentativa;
use App\Models\Concursos\UsoEvento;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Quadro "Meu uso": o próprio aluno vê, por dia, semana ou mês, quanto tempo ficou em cada tela,
 * quantas questões fez (e como foi), flashcards, tempo cronometrado no /estudos e o que mais fez.
 *
 * Tempo de tela = uso_eventos.visivel_s (o navegador manda ao esconder/sair da tela), sem contar duas vezes
 * o trecho em que duas abas/aparelhos estavam abertos juntos, atribuído
 * à hora em que a tela foi aberta e espalhado a partir dali. Eventos sem esse dado (JSON, sincronização
 * da caneta, salvamentos automáticos) não contam tempo, só ações.
 */
class MeuUso
{
    public const ESCALAS = ['dia' => 'Dia', 'semana' => 'Semana', 'mes' => 'Mês'];

    /** Áreas do módulo, na ordem fixa da paleta categórica (a cor segue a área, nunca a posição). */
    public const AREAS = [
        'resumos' => 'Resumos',
        'questoes' => 'Questões',
        'leis' => 'Leis',
        'revisoes' => 'Revisões',
        'flashcards' => 'Flashcards',
        'midias' => 'Áudios e vídeos',
        'outros' => 'Outras telas',
    ];

    public const PAUSA_SESSAO_MIN = 30;

    /** Ações (POST) que valem mostrar, com nome amigável. O resto (tinta, autosave de estado) é ruído. */
    public const ACOES = [
        'concursos.material.questoes.responder' => 'Questões respondidas no resumo',
        'concursos.questoes.responder' => 'Questões respondidas no banco',
        'concursos.material.capitulos.conteudo' => 'Salvamentos no resumo',
        'concursos.material.capitulos.anotacoes' => 'Anotações na margem',
        'concursos.material.capitulos.minhas-notas' => 'Notas no capítulo',
        'concursos.material.questoes.nota' => 'Notas em questões',
        'concursos.leis.grifar' => 'Grifos na lei',
        'concursos.leis.marcar' => 'Marcações na lei',
        'concursos.leis.notas.store' => 'Notas na lei',
        'concursos.leis.favoritar' => 'Artigos favoritados',
        'concursos.notas-audio.store' => 'Notas faladas gravadas',
        'concursos.material.questoes.comentario.gemini' => 'Comentários pedidos à IA',
        'concursos.material.anexos.store' => 'Imagens anexadas',
        'concursos.material.tentativas.motivo' => 'Motivos de erro marcados',
        'concursos.questoes.motivo' => 'Motivos de erro marcados',
        'concursos.flashcards.review' => 'Flashcards revisados',
        'concursos.material.rodada.entregar' => 'Rodadas entregues',
        'concursos.simulados.entregar' => 'Simulados entregues',
        'concursos.material.pontos.errei' => 'Pontos marcados como "errei"',
        'concursos.material.onde-erro.gerar' => 'Cards de "onde erro" gerados',
    ];

    public const NOTAS_FLASHCARD = [1 => 'Errei', 2 => 'Difícil', 3 => 'Bom', 4 => 'Fácil'];

    private string $fuso;

    public function __construct()
    {
        $this->fuso = (string) config('concursos.fuso', 'America/Cuiaba');
    }

    public static function area(string $rota): string
    {
        $r = substr($rota, strlen('concursos.'));

        return match (true) {
            $r === 'revisoes' => 'revisoes',
            str_starts_with($r, 'questoes.'), str_starts_with($r, 'simulados'), str_starts_with($r, 'material.rodada'),
            str_starts_with($r, 'material.refazer'), str_starts_with($r, 'material.questoes'), str_starts_with($r, 'material.onde-erro') => 'questoes',
            str_starts_with($r, 'material.') => 'resumos',
            str_starts_with($r, 'leis.'), str_starts_with($r, 'juris.') => 'leis',
            str_starts_with($r, 'flashcards.') => 'flashcards',
            str_starts_with($r, 'midias.') => 'midias',
            default => 'outros',
        };
    }

    /** Início e fim (exclusivo) do período no fuso local. */
    public function periodo(string $escala, CarbonImmutable $ref): array
    {
        $ref = $ref->setTimezone($this->fuso)->startOfDay();

        return match ($escala) {
            'semana' => [$ref->startOfWeek(CarbonImmutable::MONDAY), $ref->startOfWeek(CarbonImmutable::MONDAY)->addWeek()],
            'mes' => [$ref->startOfMonth(), $ref->startOfMonth()->addMonth()],
            default => [$ref, $ref->addDay()],
        };
    }

    public function hoje(): CarbonImmutable
    {
        return CarbonImmutable::now($this->fuso)->startOfDay();
    }

    public function montar(int $userId, string $escala, CarbonImmutable $ref): array
    {
        [$ini, $fim] = $this->periodo($escala, $ref);
        $passo = match ($escala) { 'semana' => 'addWeek', 'mes' => 'addMonth', default => 'addDay' };
        $volta = match ($escala) { 'semana' => 'subWeek', 'mes' => 'subMonth', default => 'subDay' };

        // Baldes do gráfico: horas do dia, ou dias da semana/mês.
        $baldes = [];
        if ($escala === 'dia') {
            for ($h = 0; $h < 24; $h++) {
                $baldes[] = ['chave' => (string) $h, 'rotulo' => sprintf('%02dh', $h), 'longo' => sprintf('%02d:00–%02d:59', $h, $h), 'inicio' => $ini->addHours($h)];
            }
        } else {
            for ($d = $ini; $d < $fim; $d = $d->addDay()) {
                $baldes[] = [
                    'chave' => $d->toDateString(),
                    'rotulo' => $escala === 'semana' ? ucfirst($d->locale('pt_BR')->isoFormat('ddd')) : $d->format('j'),
                    'longo' => ucfirst($d->locale('pt_BR')->isoFormat('dddd, D [de] MMMM')),
                    'inicio' => $d,
                    'fds' => $d->isWeekend(),
                    'futuro' => $d->greaterThan($this->hoje()),
                    'hoje' => $d->equalTo($this->hoje()),
                ];
            }
        }
        $chaveDe = fn (CarbonImmutable $t) => $escala === 'dia' ? (string) $t->hour : $t->toDateString();

        $telas = $this->telas($userId, $ini, $fim, $chaveDe);
        $questoes = $this->questoes($userId, $ini, $fim, $chaveDe);
        $flash = $this->flashcards($userId, $ini, $fim, $chaveDe);
        $crono = $this->cronometro($userId, $ini, $fim, $chaveDe);

        // Período em andamento: compara com o mesmo trecho do anterior (até o mesmo dia/hora), não com ele inteiro.
        $agora = CarbonImmutable::now($this->fuso);
        $emAndamento = $agora >= $ini && $agora < $fim;
        $antIni = $ini->$volta();
        $antFim = $emAndamento ? $antIni->addSeconds($agora->getTimestamp() - $ini->getTimestamp()) : $ini;
        $anterior = $this->resumo($userId, $antIni, min($antFim, $ini));
        $atual = [
            'tela_s' => $telas['total_s'],
            'questoes' => $questoes['total'],
            'acerto' => $questoes['acerto'],
            'crono_s' => $crono['total_s'],
            'flash' => $flash['total'],
        ];

        $porBalde = [];
        foreach ($baldes as $b) {
            $k = $b['chave'];
            $porBalde[] = $b + [
                'areas' => $telas['por_balde'][$k] ?? [],
                'tela_s' => array_sum($telas['por_balde'][$k] ?? []),
                'questoes' => $questoes['por_balde'][$k]['n'] ?? 0,
                'acertos' => $questoes['por_balde'][$k]['ok'] ?? 0,
                'crono_s' => $crono['por_balde'][$k] ?? 0,
                'flash' => $flash['por_balde'][$k] ?? 0,
            ];
        }

        $diasAtivos = $escala === 'dia' ? null : count(array_filter($porBalde, fn ($b) => $b['tela_s'] > 0 || $b['questoes'] > 0 || $b['crono_s'] > 0));
        $diasCorridos = $escala === 'dia' ? 1 : count(array_filter($porBalde, fn ($b) => !$b['futuro']));

        return [
            'escala' => $escala,
            'ini' => $ini,
            'fim' => $fim->subSecond(),
            'ref' => $ini,
            'anteriorRef' => $ini->$volta(),
            'proximoRef' => $ini->$passo() <= $this->hoje() ? $ini->$passo() : null,
            'ehAtual' => $this->hoje() >= $ini && $this->hoje() < $fim,
            'baldes' => $porBalde,
            'atual' => $atual,
            'anterior' => $anterior,
            'comparaParcial' => $emAndamento,
            'diasAtivos' => $diasAtivos,
            'diasCorridos' => $diasCorridos,
            'sequencia' => $this->sequencia($userId),
            'telas' => $telas,
            'questoes' => $questoes,
            'flash' => $flash,
            'crono' => $crono,
            'acoes' => $this->acoes($userId, $ini, $fim),
        ];
    }

    private function utc(CarbonImmutable $t): CarbonImmutable
    {
        return $t->setTimezone('UTC');
    }

    private function local($t): CarbonImmutable
    {
        return CarbonImmutable::parse($t, 'UTC')->setTimezone($this->fuso);
    }

    /** Distribui $seg a partir de $inicio pelos baldes (horas ou dias), cortando no fim do período. */
    private function espalhar(array &$alvo, CarbonImmutable $inicio, int $seg, CarbonImmutable $fim, callable $chaveDe, ?string $sub = null, string $escala = ''): void
    {
        $t = $inicio;
        $resto = $seg;
        while ($resto > 0 && $t < $fim) {
            $corte = $t->addHour()->startOfHour();
            $corte = $corte > $fim ? $fim : $corte;
            $cabe = min($resto, max(1, $corte->getTimestamp() - $t->getTimestamp()));
            $k = $chaveDe($t);
            if ($sub === null) {
                $alvo[$k] = ($alvo[$k] ?? 0) + $cabe;
            } else {
                $alvo[$k][$sub] = ($alvo[$k][$sub] ?? 0) + $cabe;
            }
            $resto -= $cabe;
            $t = $corte;
        }
    }

    private function telas(int $userId, CarbonImmutable $ini, CarbonImmutable $fim, callable $chaveDe): array
    {
        $evs = UsoEvento::where('user_id', $userId)
            ->where('created_at', '>=', $this->utc($ini))->where('created_at', '<', $this->utc($fim))
            ->where('metodo', 'GET')->whereNotNull('visivel_s')
            ->orderBy('created_at')->get(['rota', 'created_at', 'visivel_s', 'dispositivo', 'parametros']);

        $porBalde = [];
        $porArea = array_fill_keys(array_keys(self::AREAS), 0);
        $porTela = [];
        $dispositivos = [];
        $mapaCalor = []; // [dia da semana 1..7][hora] => s
        $aberturas = 0;

        // Abas e aparelhos abertos juntos não somam em dobro: cada tela só conta o trecho ainda não coberto.
        $contado = $this->semSobreposicao($evs);

        foreach ($evs as $i => $e) {
            [$t, $s] = $contado[$i];
            $area = self::area($e->rota);
            $nome = UsoEvento::tela($e->rota);
            $aberturas++;
            $porArea[$area] += $s;
            $porTela[$nome] ??= ['tela' => $nome, 'area' => $area, 's' => 0, 'vezes' => 0];
            $porTela[$nome]['s'] += $s;
            $porTela[$nome]['vezes']++;
            $dispositivos[$e->dispositivo ?? 'computador'] = ($dispositivos[$e->dispositivo ?? 'computador'] ?? 0) + $s;
            if ($s > 0) {
                $this->espalhar($porBalde, $t, $s, $fim, $chaveDe, $area);
                $calor = [];
                $this->espalhar($calor, $t, $s, $fim, fn ($x) => $x->isoWeekday() . '-' . $x->hour);
                foreach ($calor as $k => $v) {
                    $mapaCalor[$k] = ($mapaCalor[$k] ?? 0) + $v;
                }
            }
        }

        usort($porTela, fn ($a, $b) => [$b['s'], $b['vezes']] <=> [$a['s'], $a['vezes']]);
        arsort($porArea);

        // Sessões: telas com no máximo 30 min de folga entre o fim de uma e a abertura da seguinte.
        $sessoes = [];
        $atual = null;
        foreach ($evs as $i => $e) {
            $a = $this->local($e->created_at);
            $b = $a->addSeconds((int) $e->visivel_s);
            $seg = $contado[$i][1];
            if (!$atual || $a->getTimestamp() - $atual['fim']->getTimestamp() > self::PAUSA_SESSAO_MIN * 60) {
                if ($atual) {
                    $sessoes[] = $atual;
                }
                $atual = ['inicio' => $a, 'fim' => $b, 's' => 0, 'areas' => [], 'telas' => [], 'dispositivo' => $e->dispositivo];
            }
            $atual['fim'] = $b > $atual['fim'] ? $b : $atual['fim'];
            $atual['s'] += $seg;
            $area = self::area($e->rota);
            $atual['areas'][$area] = ($atual['areas'][$area] ?? 0) + $seg;
            $atual['telas'][UsoEvento::tela($e->rota)] = true;
        }
        if ($atual) {
            $sessoes[] = $atual;
        }
        foreach ($sessoes as &$s) {
            arsort($s['areas']);
            $s['area'] = array_key_first($s['areas']) ?? 'outros';
            $s['telas'] = array_keys($s['telas']);
        }
        unset($s);

        // Livros mais lidos (capítulos e livro de resumo), pela id do material na rota.
        $porLivro = [];
        foreach ($evs as $i => $e) {
            if (!in_array($e->rota, ['concursos.material.capitulo', 'concursos.material.show'], true)) {
                continue;
            }
            $id = $e->parametros['rota']['material'] ?? null;
            if ($id) {
                $porLivro[$id] = ($porLivro[$id] ?? 0) + $contado[$i][1];
            }
        }
        $porCap = [];
        foreach ($evs as $i => $e) {
            if ($e->rota === 'concursos.material.capitulo' && ($c = $e->parametros['rota']['capitulo'] ?? null)) {
                $porCap[$c] = ($porCap[$c] ?? 0) + $contado[$i][1];
            }
        }
        arsort($porCap);
        $porCap = array_slice($porCap, 0, 8, true);
        $caps = MaterialCapitulo::with('material:id,slug,titulo')->whereIn('id', array_keys($porCap))->get(['id', 'material_id', 'titulo'])->keyBy('id');
        $capitulos = [];
        foreach ($porCap as $id => $s) {
            if ($c = $caps->get($id)) {
                $capitulos[] = ['titulo' => $c->titulo, 'livro' => $c->material?->titulo, 'cor' => $c->material?->cor() ?? '#8a8f98', 's' => $s,
                    'url' => route('concursos.material.capitulo', [$c->material_id, $c->id])];
            }
        }

        arsort($porLivro);
        $materiais = Material::whereIn('id', array_keys($porLivro))->get()->keyBy('id');
        $livros = [];
        foreach ($porLivro as $id => $s) {
            if ($m = $materiais->get($id)) {
                $livros[] = ['titulo' => $m->titulo, 'cor' => $m->cor(), 's' => $s];
            }
        }

        return [
            'total_s' => array_sum($porArea),
            'aberturas' => $aberturas,
            'por_balde' => $porBalde,
            'por_area' => array_filter($porArea),
            'por_tela' => array_values($porTela),
            'dispositivos' => $dispositivos,
            'calor' => $mapaCalor,
            'sessoes' => $sessoes,
            'maior_sessao_s' => $sessoes ? max(array_map(fn ($s) => $s['fim']->getTimestamp() - $s['inicio']->getTimestamp(), $sessoes)) : 0,
            'primeiro' => $evs->first() ? $this->local($evs->first()->created_at) : null,
            'ultimo' => $sessoes ? end($sessoes)['fim'] : null,
            'livros' => array_slice($livros, 0, 8),
            'capitulos' => $capitulos,
        ];
    }

    /**
     * Para cada tela (em ordem de abertura), o início e os segundos que ela acrescenta ao tempo já coberto.
     *
     * @return array<int, array{0: CarbonImmutable, 1: int}>
     */
    private function semSobreposicao(Collection $evs): array
    {
        $out = [];
        $cursor = 0;
        foreach ($evs as $i => $e) {
            $ini = $this->local($e->created_at);
            $a = $ini->getTimestamp();
            $b = $a + (int) $e->visivel_s;
            $de = max($a, $cursor);
            $out[$i] = [$de > $a ? $ini->addSeconds($de - $a) : $ini, max(0, $b - $de)];
            $cursor = max($cursor, $b);
        }

        return $out;
    }

    private function questoes(int $userId, CarbonImmutable $ini, CarbonImmutable $fim, callable $chaveDe): array
    {
        $mt = MaterialTentativa::with('questao:id,material_id')
            ->where('user_id', $userId)
            ->where('created_at', '>=', $this->utc($ini))->where('created_at', '<', $this->utc($fim))
            ->get(['id', 'questao_id', 'acertou', 'created_at', 'tempo_seg', 'motivo_erro']);
        $bt = Tentativa::where('user_id', $userId)
            ->where('created_at', '>=', $this->utc($ini))->where('created_at', '<', $this->utc($fim))
            ->get(['correta', 'created_at', 'tempo_segundos', 'motivo_erro', 'certeza']);

        $linhas = collect();
        foreach ($mt as $t) {
            $linhas->push(['ok' => (bool) $t->acertou, 'em' => $this->local($t->created_at), 'tempo' => $t->tempo_seg, 'motivo' => $t->motivo_erro ? (MaterialTentativa::MOTIVOS[$t->motivo_erro][0] ?? $t->motivo_erro) : null, 'material' => $t->questao?->material_id]);
        }
        foreach ($bt as $t) {
            $linhas->push(['ok' => (bool) $t->correta, 'em' => $this->local($t->created_at), 'tempo' => $t->tempo_segundos, 'motivo' => $t->motivo_erro ? (Tentativa::MOTIVOS[$t->motivo_erro] ?? $t->motivo_erro) : null, 'material' => null]);
        }

        $porBalde = [];
        foreach ($linhas as $l) {
            $k = $chaveDe($l['em']);
            $porBalde[$k]['n'] = ($porBalde[$k]['n'] ?? 0) + 1;
            $porBalde[$k]['ok'] = ($porBalde[$k]['ok'] ?? 0) + ($l['ok'] ? 1 : 0);
        }

        $materiais = Material::whereIn('id', $linhas->pluck('material')->filter()->unique())->get()->keyBy('id');
        $porLivro = $linhas->groupBy(fn ($l) => $l['material'] ?? 0)->map(function (Collection $g, $id) use ($materiais) {
            $m = $materiais->get($id);
            $tempos = $g->pluck('tempo')->filter();

            return [
                'titulo' => $m?->titulo ?? 'Banco de questões',
                'cor' => $m?->cor() ?? '#8a8f98',
                'n' => $g->count(),
                'ok' => $g->where('ok', true)->count(),
                'tempo_medio' => $tempos->isNotEmpty() ? (int) round($tempos->avg()) : null,
            ];
        })->sortByDesc('n')->values()->all();

        $tempos = $linhas->pluck('tempo')->filter();
        $n = $linhas->count();
        $ok = $linhas->where('ok', true)->count();

        // Maior sequência de acertos seguidos no período.
        $seq = $melhor = 0;
        foreach ($linhas->sortBy(fn ($l) => $l['em']->getTimestamp()) as $l) {
            $seq = $l['ok'] ? $seq + 1 : 0;
            $melhor = max($melhor, $seq);
        }

        return [
            'total' => $n,
            'acertos' => $ok,
            'erros' => $n - $ok,
            'acerto' => $n ? round(100 * $ok / $n) : null,
            'tempo_medio' => $tempos->isNotEmpty() ? (int) round($tempos->avg()) : null,
            'tempo_total' => (int) $tempos->sum(),
            'por_balde' => $porBalde,
            'por_livro' => $porLivro,
            'motivos' => $linhas->pluck('motivo')->filter()->countBy()->sortDesc()->all(),
            'melhor_seq' => $melhor,
        ];
    }

    private function flashcards(int $userId, CarbonImmutable $ini, CarbonImmutable $fim, callable $chaveDe): array
    {
        $revs = DB::table('study_flashcard_reviews')->where('user_id', $userId)
            ->where('reviewed_at', '>=', $this->utc($ini)->format('Y-m-d H:i:s'))
            ->where('reviewed_at', '<', $this->utc($fim)->format('Y-m-d H:i:s'))
            ->get(['rating', 'duration_ms', 'reviewed_at']);

        $porBalde = [];
        foreach ($revs as $r) {
            $k = $chaveDe($this->local($r->reviewed_at));
            $porBalde[$k] = ($porBalde[$k] ?? 0) + 1;
        }
        $notas = [];
        foreach (self::NOTAS_FLASHCARD as $i => $nome) {
            $notas[$nome] = $revs->where('rating', $i)->count();
        }

        return [
            'total' => $revs->count(),
            'tempo_s' => (int) round($revs->sum('duration_ms') / 1000),
            'notas' => $notas,
            'por_balde' => $porBalde,
        ];
    }

    /** Tempo cronometrado no /estudos (sessões do timer), por matéria. */
    private function cronometro(int $userId, CarbonImmutable $ini, CarbonImmutable $fim, callable $chaveDe): array
    {
        $agora = CarbonImmutable::now($this->fuso);
        $sess = DB::table('study_sessions as s')
            ->leftJoin('study_subjects as m', 'm.id', '=', 's.subject_id')
            ->where('s.user_id', $userId)->whereNull('s.deleted_at')->where('s.status', 'ok')
            ->where('s.inicio', '<', $this->utc($fim)->format('Y-m-d H:i:s'))
            ->where(fn ($q) => $q->whereNull('s.fim')->orWhere('s.fim', '>', $this->utc($ini)->format('Y-m-d H:i:s')))
            ->get(['s.inicio', 's.fim', 's.tipo', 'm.nome', 'm.cor']);

        $porBalde = [];
        $porMateria = [];
        $porTipo = [];
        $total = 0;
        foreach ($sess as $s) {
            $a = $this->local($s->inicio);
            $b = $s->fim ? $this->local($s->fim) : $agora;
            $a = $a < $ini ? $ini : $a;
            $b = $b > $fim ? $fim : $b;
            $seg = $b->getTimestamp() - $a->getTimestamp();
            if ($seg <= 0) {
                continue;
            }
            $total += $seg;
            $this->espalhar($porBalde, $a, $seg, $fim, $chaveDe);
            $nome = $s->nome ?: 'Sem matéria';
            $porMateria[$nome] ??= ['nome' => $nome, 'cor' => $s->cor ?: '#8a8f98', 's' => 0];
            $porMateria[$nome]['s'] += $seg;
            $tipo = match (true) {
                $s->tipo === 'questoes' => 'Questões',
                $s->tipo === 'teoria' => 'Teoria',
                $s->tipo === 'revisao' => 'Revisão',
                str_starts_with((string) $s->tipo, 'x:') => substr($s->tipo, 2),
                default => $s->tipo ? ucfirst($s->tipo) : 'Outro',
            };
            $tipo = $tipo === 'Revisao' ? 'Revisão' : $tipo;
            $porTipo[$tipo] =($porTipo[$tipo] ?? 0) + $seg;
        }
        usort($porMateria, fn ($x, $y) => $y['s'] <=> $x['s']);
        arsort($porTipo);

        return ['total_s' => $total, 'por_balde' => $porBalde, 'por_materia' => $porMateria, 'por_tipo' => $porTipo];
    }

    private function acoes(int $userId, CarbonImmutable $ini, CarbonImmutable $fim): array
    {
        $contagem = UsoEvento::where('user_id', $userId)
            ->where('created_at', '>=', $this->utc($ini))->where('created_at', '<', $this->utc($fim))
            ->whereIn('rota', array_keys(self::ACOES))->where('status', '<', 400)
            ->selectRaw('rota, count(*) as n')->groupBy('rota')->pluck('n', 'rota');

        $out = [];
        foreach ($contagem as $rota => $n) {
            $nome = self::ACOES[$rota];
            $out[$nome] = ($out[$nome] ?? 0) + (int) $n;
        }
        arsort($out);

        return $out;
    }

    /** Totais leves de um período, para comparar com o anterior. */
    private function resumo(int $userId, CarbonImmutable $ini, CarbonImmutable $fim): array
    {
        $a = $this->utc($ini);
        $b = $this->utc($fim);
        $tela = array_sum(array_column($this->semSobreposicao(UsoEvento::where('user_id', $userId)->where('created_at', '>=', $a)->where('created_at', '<', $b)
            ->where('metodo', 'GET')->whereNotNull('visivel_s')->orderBy('created_at')->get(['created_at', 'visivel_s'])), 1));
        $mt = MaterialTentativa::where('user_id', $userId)->where('created_at', '>=', $a)->where('created_at', '<', $b)
            ->selectRaw('count(*) n, sum(case when acertou then 1 else 0 end) ok')->first();
        $bt = Tentativa::where('user_id', $userId)->where('created_at', '>=', $a)->where('created_at', '<', $b)
            ->selectRaw('count(*) n, sum(case when correta then 1 else 0 end) ok')->first();
        $n = (int) $mt->n + (int) $bt->n;
        $ok = (int) $mt->ok + (int) $bt->ok;
        $flash = DB::table('study_flashcard_reviews')->where('user_id', $userId)
            ->where('reviewed_at', '>=', $a->format('Y-m-d H:i:s'))->where('reviewed_at', '<', $b->format('Y-m-d H:i:s'))->count();

        return [
            'tela_s' => $tela,
            'questoes' => $n,
            'acerto' => $n ? round(100 * $ok / $n) : null,
            'crono_s' => $this->cronometro($userId, $ini, $fim, fn () => 'x')['total_s'],
            'flash' => $flash,
        ];
    }

    /** Dias seguidos (até hoje, ou até ontem se hoje ainda não teve uso) com alguma tela aberta. */
    private function sequencia(int $userId): array
    {
        $hoje = $this->hoje();
        $datas = UsoEvento::where('user_id', $userId)->where('metodo', 'GET')->whereNotNull('visivel_s')
            ->where('created_at', '>=', $this->utc($hoje->subDays(120)))
            ->pluck('created_at')
            ->map(fn ($c) => $this->local($c)->toDateString())->unique()->flip();

        $d = $datas->has($hoje->toDateString()) ? $hoje : $hoje->subDay();
        $n = 0;
        while ($datas->has($d->toDateString())) {
            $n++;
            $d = $d->subDay();
        }

        return ['dias' => $n, 'hoje' => $datas->has($hoje->toDateString())];
    }
}
