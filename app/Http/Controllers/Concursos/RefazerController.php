<?php

namespace App\Http\Controllers\Concursos;

use App\Http\Controllers\Controller;
use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialLacuna;
use App\Models\Concursos\MaterialPonto;
use App\Models\Concursos\MaterialQuestao;
use App\Models\Concursos\MaterialRodada;
use App\Models\Concursos\MaterialTentativa;
use App\Models\Concursos\MaterialTinta;
use App\Services\Concursos\Leis\Citacoes;
use App\Services\Concursos\ComentarioGemini;
use App\Services\Concursos\DesempenhoQuestoes;
use App\Services\Concursos\EstatisticasResolucao;
use App\Services\Concursos\HtmlComentario;
use App\Services\Concursos\Livro\Documento;
use App\Services\Concursos\Livro\RevisaoResumo;
use App\Services\Concursos\PreparoQuestao;
use App\Services\Concursos\TrechosErrados;
use App\Services\Concursos\VerificacaoGemini;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Área de Questões do material: a fila de revisão do dia (caixas 1 → 7 → 30 dias) e "Explorar"
 * (todas as questões dos cadernos, certas e erradas, com filtros). Responde uma por vez e vê o
 * gabarito, o ponto do resumo (armadilha, regra, macete) e a caixa para onde a questão foi.
 */
class RefazerController extends Controller
{
    public const SITUACOES = [
        'fila' => 'Fila de hoje (revisões vencidas)',
        'errando' => 'Ainda erro',
        'revisando' => 'Revisando (acertei, ainda na fila)',
        'dominado' => 'Dominadas',
        'erradas_tec' => 'Erradas no TEC',
        'certas_tec' => 'Certas no TEC',
        'nunca' => 'Nunca refeitas no app',
        'feitas' => 'Já refeitas no app',
        'errei_app' => 'Errei no app (alguma vez)',
        'reincidentes' => 'Errei 2+ vezes no app',
        'chute' => 'Acertei no chute',
        'quinzena' => 'Errei nos últimos 15 dias',
        'favoritas' => '★ Favoritas',
        'todas' => 'Todas',
    ];

    public function index(Request $request, Material $material): View|RedirectResponse
    {
        abort_unless($material->user_id === $request->user()->id, 404);
        $f = $request->validate([
            'secao' => ['nullable', 'integer'],
            'caderno_tec' => ['nullable', 'string', 'max:20'], // id de um caderno do TEC (a seção junta vários)
            'ponto' => ['nullable', 'integer'],
            'capitulo' => ['nullable', 'integer'],
            'banca' => ['nullable', 'string', 'max:80'],
            'assunto' => ['nullable', 'string', 'max:500'],
            'de' => ['nullable', 'date'],   // refeita no app a partir de
            'ate' => ['nullable', 'date'],  // refeita no app até
            'tec_de' => ['nullable', 'date'],  // resolvida no TEC a partir de
            'tec_ate' => ['nullable', 'date'], // resolvida no TEC até
            'situacao' => ['nullable', Rule::in(array_keys(self::SITUACOES))],
            'ordem' => ['nullable', Rule::in(['caderno', 'aleatoria'])],
            'qtd' => ['nullable', 'integer', 'min:1', 'max:200'],
            'ids' => ['nullable', 'string', 'max:4000'], // questões de um grifo do resumo
            'tec' => ['nullable', 'string', 'max:8000'], // números do TEC (selo "N questões" de uma seção do resumo)
            'modo' => ['nullable', Rule::in(['estudo', 'teste', 'ver'])], // teste: gabarito só na entrega, com cronômetro; ver: só as já resolvidas, com o resultado
            'limite' => ['nullable', 'integer', 'min:1', 'max:600'], // minutos (teste)
            'explicar' => ['nullable', 'boolean'], // explicar o gabarito antes de ver o comentário (vira rodada)
        ]) + ['situacao' => 'fila', 'ordem' => 'caderno', 'qtd' => 20];
        $f['modo'] ??= 'estudo';

        $todas = $this->todasDo($material);
        // Um caderno do TEC sozinho (erradas, certas ou todas dele) vira uma atividade: começa, continua
        // de onde parou ou mostra como foi. Outras situações e filtros seguem a busca livre.
        if ($request->boolean('iniciar') && $f['modo'] !== 'ver' && ($f['caderno_tec'] ?? null) && in_array($f['situacao'], ['fila', 'erradas_tec', 'certas_tec', 'todas'], true)
            && !array_filter(array_intersect_key($f, array_flip(['secao', 'ponto', 'capitulo', 'banca', 'assunto', 'de', 'ate', 'tec_de', 'tec_ate', 'ids', 'tec'])))) {
            return $this->abrirCaderno($request, $material, $f, $todas);
        }
        $de = isset($f['de']) ? Carbon::parse($f['de'])->startOfDay() : null;
        $ate = isset($f['ate']) ? Carbon::parse($f['ate'])->endOfDay() : null;

        $filtradas = $todas
            ->when($f['ids'] ?? null, fn ($c, $ids) => $c->whereIn('id', array_map('intval', explode(',', $ids))))
            // "Q123" nas notas do resumo é o número do TEC ou, se a questão não veio do TEC, o id dela (BaseTeorica).
            ->when($f['tec'] ?? null, fn ($c, $tec) => $c->filter(fn ($q) => in_array((string) ($q->id_externo ?: $q->id),explode(',', $tec), true)))
            ->when($f['secao'] ?? null, fn ($c, $s) => $c->where('secao_id', $s))
            ->when($f['caderno_tec'] ?? null, fn ($c, $id) => $c->filter(fn ($q) => in_array($id, array_column($q->cadernos_tec ?? [], 'id'), true)))
            ->when($f['ponto'] ?? null, fn ($c, $p) => $c->where('ponto_id', $p))
            ->when($f['capitulo'] ?? null, fn ($c, $cap) => $c->whereIn('capitulo_id', $this->comSubcapitulos($material, (int) $cap)))
            ->when($f['banca'] ?? null, fn ($c, $b) => $c->filter(fn ($q) => self::banca($q) === $b))
            ->when($f['assunto'] ?? null, fn ($c, $a) => $c->filter(fn ($q) => $q->assuntoTec() === $a))
            ->when($de || $ate, fn ($c) => $c->filter(fn ($q) => $q->tentativas->contains(
                fn ($t) => (!$de || $t->created_at->gte($de)) && (!$ate || $t->created_at->lte($ate)),
            )))
            ->when($f['tec_de'] ?? null, fn ($c, $d) => $c->filter(fn ($q) => $q->data_tec && $q->data_tec->toDateString() >= $d))
            ->when($f['tec_ate'] ?? null, fn ($c, $d) => $c->filter(fn ($q) => $q->data_tec && $q->data_tec->toDateString() <= $d))
            ->filter(fn ($q) => match ($f['situacao']) {
                'feitas' => $q->tentativas->isNotEmpty(),
                'errei_app' => $q->tentativas->contains('acertou', false),
                'reincidentes' => $q->tentativas->where('acertou', false)->count() >= 2,
                'chute' => $q->tentativas->contains(fn ($t) => $t->acertou && $t->certeza === 'chute'),
                'fila' => $q->naFilaHoje(),
                'errando', 'revisando', 'dominado' => $q->estado() === $f['situacao'],
                'erradas_tec' => $q->resultado_tec === 'errada',
                'certas_tec' => $q->resultado_tec === 'certa',
                'nunca' => $q->ultimaTentativa === null,
                'favoritas' => $q->favorita_em !== null,
                'quinzena' => $q->erradaDesde(self::inicioQuinzena()),
                default => true,
            })
            ->values();
        if ($f['situacao'] === 'fila') {
            // Caixas mais baixas (erros mais recentes) e revisões mais atrasadas primeiro.
            $filtradas = $filtradas->sortBy(fn ($q) => sprintf('%d-%s', $q->caixa, $q->revisar_em->format('Ymd')))->values();
        }
        if ($f['ordem'] === 'aleatoria') {
            $filtradas = $filtradas->shuffle();
        }
        $visualizar = $request->boolean('iniciar') && $f['modo'] === 'ver';
        if ($visualizar) {
            // Só visualizar: as já resolvidas (no app ou no TEC), todas, com o resultado à mostra. Num caderno
            // do TEC, erradas/certas são as daquele caderno (a mesma questão pode ter ido diferente em outro).
            $base = ($f['caderno_tec'] ?? null) && in_array($f['situacao'], ['erradas_tec', 'certas_tec', 'todas'], true)
                && !array_filter(array_intersect_key($f, array_flip(['secao', 'ponto', 'capitulo', 'banca', 'assunto', 'de', 'ate', 'tec_de', 'tec_ate', 'ids', 'tec'])))
                ? $this->doCaderno($todas, $f['caderno_tec'], $f['situacao']) : $filtradas;
            $filtradas = $base->filter(fn ($q) => $q->tentativas->isNotEmpty() || $q->resultado_tec !== null)->values();
        }
        $fila = $request->boolean('iniciar') ? ($visualizar ? $filtradas : $filtradas->take($f['qtd'])->values()) : collect();
        // Revisão montada em modo teste vira uma rodada (sem caderno), para guardar respostas e tempo.
        if ($fila->isNotEmpty() && $f['modo'] === 'teste') {
            $nova = $this->novaRodada($request, $material, null, 'Teste · ' . self::SITUACOES[$f['situacao']], $fila->pluck('id')->all(), 'montada', 'teste', $f['limite'] ?? null);

            return redirect()->route('concursos.material.rodada', [$material, $nova]);
        }
        // Revisão de um caderno do TEC com outra situação (ex.: "Ainda erro") também vira rodada: assim o
        // tablet consegue acompanhar (o "acompanhar" só existe numa rodada) e ela aparece em "Em andamento".
        // As outras buscas livres seguem avulsas (a tinta delas é a "do dia", sem rodada).
        if (($f['caderno_tec'] ?? null) && $fila->count() >= 2 && $f['modo'] === 'estudo' && !$visualizar) {
            return $this->rodadaMontada($request, $material, $f, $todas, $fila->pluck('id')->all(), $request->boolean('explicar'));
        }
        // "Explicar primeiro" (ex.: erros da quinzena) precisa de rodada: é ela que guarda o modo.
        if ($fila->isNotEmpty() && $f['modo'] === 'estudo' && !$visualizar && $request->boolean('explicar')) {
            return $this->rodadaMontada($request, $material, $f, $todas, $fila->pluck('id')->all(), true);
        }

        return view('concursos.material.refazer', [
            'material' => $material,
            'f' => $f,
            'painel' => $this->painel($todas),
            'geral' => DesempenhoQuestoes::linha($todas),
            'estatisticas' => EstatisticasResolucao::de($todas),
            'resumo' => DesempenhoQuestoes::agrupar($todas, fn ($q) => [$q->secao_id, $q->secao?->titulo ?? '—']),
            'porAssunto' => $porAssunto = DesempenhoQuestoes::agrupar($todas, fn ($q) => [$q->assuntoTec(), $q->assuntoTec()])->sortBy('titulo')->values(),
            'porMes' => DesempenhoQuestoes::agrupar(
                $todas->sortBy('data_tec')->values(),
                fn ($q) => $q->data_tec ? [$q->data_tec->format('Y-m'), ucfirst($q->data_tec->locale('pt_BR')->translatedFormat('F \d\e Y'))] : null,
            )->reverse()->values(),
            'temDataTec' => $todas->contains(fn ($q) => $q->data_tec !== null),
            'porPonto' => $porPonto = DesempenhoQuestoes::agrupar($todas, fn ($q) => [$q->ponto_id, $q->ponto?->titulo])->sortBy('titulo')->values(),
            'atencao' => DesempenhoQuestoes::atencao($porAssunto->map(fn ($l) => $l + ['tipo' => 'assunto'])
                ->concat($porPonto->map(fn ($l) => $l + ['tipo' => 'ponto']))),
            'historico' => $todas->filter(fn ($q) => $q->tentativas->isNotEmpty())
                ->sortByDesc(fn ($q) => $q->ultimaTentativa->created_at)->take(300)
                ->map(fn ($q) => $this->paraHistorico($q))->values(),
            'assuntos' => $todas->whereNotNull('ponto_id')->groupBy('ponto_id')
                ->map(fn ($qs) => ['id' => $qs->first()->ponto_id, 'titulo' => $qs->first()->ponto->titulo, 'n' => $qs->count()])
                ->sortBy('titulo')->values(),
            'capitulos' => $todas->whereNotNull('capitulo_id')->groupBy('capitulo_id')
                ->map(fn ($qs) => ['id' => $qs->first()->capitulo_id, 'titulo' => $qs->first()->capitulo->titulo, 'n' => $qs->count()])
                ->sortBy('titulo')->values(),
            'cadernosTec' => $cadernosTec = $this->cadernosTec($todas),
            'listaCadernos' => $this->listaCadernos($material, $todas, $cadernosTec),
            'bancas' => $todas->map(fn ($q) => self::banca($q))->filter()->countBy()->sortKeys(),
            'disponiveis' => $filtradas->count(),
            'fila' => $fila->map(fn ($q) => $visualizar ? $this->paraVer($q) : $this->paraTela($q))->all(),
            'visualizar' => $visualizar,
            'emAndamento' => $fila->isEmpty() ? MaterialRodada::emAndamento($request->user()->id) : collect(),
        ]);
    }

    /**
     * Só visualizar: a questão já com o resultado da última vez (no app; sem tentativa, o do TEC e a
     * letra marcada lá, tirada do comentário). Anotações, caneta e causa do erro continuam editáveis.
     */
    private function paraVer(MaterialQuestao $q): array
    {
        $t = $q->ultimaTentativa;
        $letra = $t?->resposta ?? (preg_match('/No TEC você marcou ([A-E])\b/u', (string) $q->comentario, $m) ? $m[1] : null);
        $acertou = $t ? $t->acertou : $q->resultado_tec === 'certa';

        return $this->paraTela($q) + ['feita' => [
            'letra' => $letra, 'selos' => $t?->selos,
            'r' => $this->retorno($q, $acertou, null, $t) + ['onde' => $t ? 'app' : 'TEC', 'quando' => ($t?->created_at ?? $q->data_tec)?->format('d/m/Y')],
        ]];
    }

    public function responder(Request $request, MaterialQuestao $questao): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        $dados = $request->validate([
            'resposta' => ['required', Rule::in($questao->opcoes())],
            'certeza' => ['nullable', Rule::in(array_keys(MaterialQuestao::CERTEZAS))],
            'rodada' => ['nullable', 'integer'],
            'selos' => ['nullable', 'string', 'max:500'], // JSON {letra: certeza|acho|errada}
            'tempo' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'regra' => ['nullable', 'string', 'max:2000'], // modo "Regra primeiro": o conceito escrito antes de marcar
        ]);
        $rodada = isset($dados['rodada']) ? MaterialRodada::find($dados['rodada']) : null;
        abort_if($rodada && ($rodada->user_id !== $request->user()->id || !$rodada->tem($questao->id)), 404);
        abort_if($rodada?->emTeste(), 409, 'Rodada em modo teste: o gabarito sai na entrega.');
        if ($rodada?->modo === 'teste') {
            $rodada = null; // teste entregue: refazer uma em branco na revisão não muda o placar dele
        }

        $acertou = $dados['resposta'] === $questao->gabarito;
        $caixaAntes = $questao->caixa;
        $tentativa = MaterialTentativa::create([
            'questao_id' => $questao->id,
            'user_id' => $request->user()->id,
            'resposta' => $dados['resposta'],
            'acertou' => $acertou,
            'certeza' => $dados['certeza'] ?? null,
            'rodada_id' => $rodada?->id,
            'selos' => MaterialTentativa::limparSelos(json_decode($dados['selos'] ?? '', true), $questao->opcoes()),
            'tempo_seg' => $dados['tempo'] ?? null,
            'regra' => trim($dados['regra'] ?? '') ?: null,
        ]);
        $questao->registrarResposta($acertou, $dados['certeza'] ?? null);
        $rodada?->fecharSeCompleta();
        if (!$acertou) {
            $this->erroNosPontos($questao);
            app(\App\Services\Concursos\OndeErroCartoes::class)->gerarEmSegundoPlano([$questao->id]); // aba "Onde erro"
        }

        $retorno = $this->retorno($questao, $acertou, $this->textoCaixa($caixaAntes, $questao->fresh()), $tentativa);
        if ($rodada) { // PC ⇄ tablet: o outro aparelho com a rodada aberta mostra como resolvida
            AcompanharController::registrarResposta($request->user()->id, $questao->id, $rodada->id, $request->header('X-Aparelho'),
                ['letra' => $dados['resposta'], 'selos' => $tentativa->selos, 'r' => $retorno]);
        }

        return response()->json($retorno);
    }

    /** O que a tela mostra depois de responder (também ao voltar a uma questão já respondida na rodada). */
    private function retorno(MaterialQuestao $questao, bool $acertou, ?string $caixa, ?MaterialTentativa $tentativa = null): array
    {
        $citacoes = app(Citacoes::class);

        return [
            'acertou' => $acertou,
            // Errou: a tela oferece marcar a causa do erro nesta tentativa.
            'motivo' => $tentativa?->motivo_erro,
            'motivo_url' => $tentativa && !$acertou ? route('concursos.material.tentativas.motivo', $tentativa) : null,
            // Confusão conceitual: "eu achava que…" / "na verdade…" (Caderno de confusões).
            'confusao' => $tentativa && !$acertou ? [
                'achava' => $tentativa->confusao_achava,
                'verdade' => $tentativa->confusao_verdade,
                'url' => route('concursos.confusoes.salvar', $tentativa),
            ] : null,
            // Modo "explicar primeiro": o que escrevi antes de ver o comentário.
            'explicacao' => $tentativa?->explicacao,
            'regra' => $tentativa?->regra, // modo "Regra primeiro"
            'explicacao_url' => $tentativa ? route('concursos.material.tentativas.explicacao', $tentativa) : null,
            'gabarito' => $questao->gabarito,
            'comentario' => $questao->comentario,
            'comentario_html' => $questao->comentario_html,
            'comentario_fonte' => $questao->comentario_fonte,
            'comentario_origem' => $questao->comentario_origem,
            'gerar_comentario' => $questao->comentario_html === null && ComentarioGemini::semComentarioReal($questao->comentario),
            'tec' => $questao->id_externo ? 'https://www.tecconcursos.com.br/questoes/' . $questao->id_externo : null,
            'caixa' => $caixa,
            'pontos' => $this->pontosDa($questao)->map(fn ($p) => [
                'titulo' => $p->titulo,
                'etiqueta' => $p->etiqueta,
                'armadilha' => $citacoes->html($p->armadilha),
                'regra' => $citacoes->html($p->regra),
                'macete' => $citacoes->html($p->macete),
                'base_legal' => $citacoes->html($p->base_legal),
                'url' => MaterialController::urlDoPonto($p),
            ])->values(),
            'livro' => $questao->capitulo_id ? route('concursos.material.capitulo', [$questao->material_id, $questao->capitulo_id]) : null,
        ];
    }

    /**
     * "Começar" com um caderno do TEC: a rodada dele em andamento continua; sem escolha de modo (links
     * antigos), a última terminada mostra o resultado; senão, uma nova com as erradas, as certas ou todas
     * do caderno. A primeira rodada de erradas aproveita as respostas dadas no app depois do caderno.
     */
    private function abrirCaderno(Request $request, Material $material, array $f, Collection $todas): RedirectResponse
    {
        $cadernoId = $f['caderno_tec'];
        $rodadas = MaterialRodada::where('material_id', $material->id)->where('caderno_tec', $cadernoId);
        if ($aberta = (clone $rodadas)->whereNull('terminada_em')->latest('id')->first()) {
            $ir = redirect()->route('concursos.material.rodada', [$material, $aberta]);

            return $request->filled('modo') ? $ir->with('status', 'Este caderno tem uma rodada em andamento: termine-a antes de começar outra.') : $ir;
        }
        $ultima = (clone $rodadas)->latest('id')->first();
        if ($ultima && !$request->filled('modo')) {
            return redirect()->route('concursos.material.rodada.resultado', [$material, $ultima]);
        }

        $caderno = $this->cadernosTec($todas)->firstWhere('id', $cadernoId);
        abort_if($caderno === null, 404);
        $tipo = match ($f['situacao']) { 'certas_tec' => 'certas_tec', 'todas' => 'todas', default => 'erradas_tec' };
        $qs = $this->doCaderno($todas, $cadernoId, $tipo);
        if ($qs->isEmpty() && $tipo === 'erradas_tec') { // sem erradas (ou caderno feito só no app): o caderno todo
            $tipo = 'todas';
            $qs = $this->doCaderno($todas, $cadernoId, $tipo);
        }
        if ($qs->isEmpty()) {
            return back()->with('status', 'Este caderno não tem questões ' . MaterialRodada::TIPOS[$tipo] . '.');
        }
        $rodada = $this->novaRodada($request, $material, $cadernoId, $caderno['titulo'], $qs->pluck('id')->all(), $tipo, $f['modo'], $f['limite'] ?? null);
        if (!$ultima && $tipo === 'erradas_tec' && $f['modo'] === 'estudo') {
            $this->aproveitarRespostas($rodada, $qs, $caderno['data']);
        }

        return redirect()->route($rodada->terminada_em ? 'concursos.material.rodada.resultado' : 'concursos.material.rodada', [$material, $rodada]);
    }

    /** Questões do caderno na ordem do material: as que errou, as que acertou (resolvidas no TEC) ou todas. */
    private function doCaderno(Collection $todas, string $cadernoId, string $tipo): Collection
    {
        return $todas->filter(function ($q) use ($cadernoId, $tipo) {
            $c = collect($q->cadernos_tec ?? [])->firstWhere('id', $cadernoId);

            return $c !== null && match ($tipo) {
                'erradas_tec' => !empty($c['errou']),
                'certas_tec' => ($c['feita'] ?? true) && empty($c['errou']),
                default => true,
            };
        })->values();
    }

    /**
     * Abre (ou retoma) a rodada de uma revisão montada. Mesmo filtro com as mesmas questões ainda em aberto:
     * volta para ela (recarregar a página não cria outra). Mudaram as questões: as antigas do mesmo filtro
     * que ficaram sem nenhuma resposta somem, para "Em andamento" não encher de rodadas vazias.
     */
    private function rodadaMontada(Request $request, Material $material, array $f, Collection $todas, array $ids, bool $explicar = false): RedirectResponse
    {
        $caderno = ($f['caderno_tec'] ?? null) ? $this->cadernosTec($todas)->firstWhere('id', $f['caderno_tec']) : null;
        $titulo = mb_substr('Revisão · ' . self::SITUACOES[$f['situacao']] . ($caderno ? ' · ' . $caderno['titulo'] : '') . ($explicar ? ' · explicando' : ''), 0, 250);
        $abertas = MaterialRodada::where('material_id', $material->id)->where('user_id', $request->user()->id)
            ->where('tipo', 'montada')->where('modo', 'estudo')->whereNull('terminada_em')->where('titulo', $titulo)->where('explicar', $explicar)->get();
        $igual = $abertas->first(fn (MaterialRodada $r) => array_map('intval', $r->questoes ?? []) === array_map('intval', $ids));
        if (!$igual) {
            $abertas->filter(fn (MaterialRodada $r) => !$r->tentativas()->exists())->each->delete();
            $igual = $this->novaRodada($request, $material, null, $titulo, $ids, 'montada', 'estudo', null, $explicar);
        }

        return redirect()->route('concursos.material.rodada', [$material, $igual]);
    }

    /**
     * Descarta uma rodada em andamento (some de "Em andamento"). As respostas já dadas continuam no
     * histórico da questão, só deixam de pertencer à rodada.
     */
    public function descartarRodada(Request $request, Material $material, MaterialRodada $rodada): RedirectResponse|JsonResponse
    {
        $this->daRodada($request, $material, $rodada);
        $userId = $request->user()->id;
        DB::connection($rodada->getConnectionName())->transaction(function () use ($rodada) {
            $rodada->tentativas()->update(['rodada_id' => null]);
            $rodada->delete();
        });
        if ((\Illuminate\Support\Facades\Cache::get(AcompanharController::chave($userId))['rodada'] ?? null) === $rodada->id) {
            \Illuminate\Support\Facades\Cache::forget(AcompanharController::chave($userId));
        }

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('status', 'Sessão descartada.');
    }

    private function novaRodada(Request $request, Material $material, ?string $cadernoId, string $titulo, array $ids, string $tipo, string $modo, ?int $limite, bool $explicar = false): MaterialRodada
    {
        return MaterialRodada::create([
            'material_id' => $material->id,
            'user_id' => $request->user()->id,
            'caderno_tec' => $cadernoId,
            'titulo' => $titulo,
            'questoes' => array_values($ids),
            'tipo' => $tipo,
            'modo' => $modo,
            'limite_min' => $modo === 'teste' ? $limite : null,
            'explicar' => $explicar && $modo === 'estudo',
        ]);
    }

    /** Começo da janela "últimos 15 dias" (hoje e os 14 anteriores). */
    public static function inicioQuinzena(): \Illuminate\Support\Carbon
    {
        return today()->subDays(14);
    }

    /**
     * Rodada de caderno ainda aberta ganha as questões dele que chegaram depois de ela começar (a
     * importação do caderno pode estar no meio quando o aluno clica em Começar). Ordem do material.
     */
    private function completarDoCaderno(Material $material, MaterialRodada $rodada): void
    {
        if ($rodada->caderno_tec === null || $rodada->terminada_em !== null || !in_array($rodada->tipo, ['erradas_tec', 'certas_tec', 'todas'], true)) {
            return;
        }
        $doCaderno = $this->doCaderno($this->todasDo($material), $rodada->caderno_tec, $rodada->tipo)->pluck('id')->all();
        $atuais = array_map('intval', $rodada->questoes);
        if (array_diff($doCaderno, $atuais) === []) {
            return;
        }
        // As do caderno na ordem dele; as que já estavam e saíram do filtro continuam, no fim.
        $rodada->forceFill(['questoes' => array_values(array_unique(array_merge($doCaderno, $atuais)))])->save();
    }

    /** Todas as questões do material, na ordem das seções, com a última tentativa preparada. */
    private function todasDo(Material $material): Collection
    {
        return DesempenhoQuestoes::prepararUltima(MaterialQuestao::with(['secao', 'ponto', 'capitulo', 'tentativas', 'lacuna'])
            ->where('material_id', $material->id)
            ->get()
            ->sortBy(fn ($q) => sprintf('%05d-%05d', $q->secao?->ordem ?? 0, $q->ordem))
            ->values());
    }

    /** Liga à rodada nova a primeira resposta de cada errada feita no app desde o dia do caderno. */
    private function aproveitarRespostas(MaterialRodada $rodada, Collection $erradas, ?string $dataCaderno): void
    {
        if ($dataCaderno === null || $erradas->isEmpty()) {
            return;
        }
        $desde = Carbon::parse($dataCaderno)->startOfDay();
        $primeiras = $erradas->map(fn ($q) => $q->tentativas->whereNull('rodada_id')->filter(fn ($t) => $t->created_at->gte($desde))->sortBy('id')->first())->filter();
        if ($primeiras->isEmpty()) {
            return;
        }
        MaterialTentativa::whereKey($primeiras->pluck('id'))->update(['rodada_id' => $rodada->id]);
        $rodada->forceFill(['created_at' => $primeiras->min('created_at')])->save();
        if ($primeiras->count() >= count($rodada->questoes)) {
            $rodada->forceFill(['terminada_em' => $primeiras->max('created_at')])->save();
        }
    }

    /** As questões da rodada, já com as respostas dadas nela (voltar mostra o resultado; continua na primeira que falta). */
    public function rodada(Request $request, Material $material, MaterialRodada $rodada): View|RedirectResponse
    {
        $this->daRodada($request, $material, $rodada);
        $this->completarDoCaderno($material, $rodada);
        if ($rodada->emTeste() && $rodada->esgotado()) {
            $this->corrigirTeste($rodada);

            return redirect()->route('concursos.material.rodada.resultado', [$material, $rodada]);
        }
        $teste = $rodada->emTeste();
        $qs = DesempenhoQuestoes::prepararUltima(MaterialQuestao::with(['secao', 'ponto', 'capitulo', 'tentativas', 'lacuna'])->whereKey($rodada->questoes)->get())->keyBy('id');
        $respostas = $teste ? collect() : $rodada->respostas();
        $fila = collect($rodada->questoes)->map(fn ($id) => $qs[$id] ?? null)->filter()
            ->map(function (MaterialQuestao $q) use ($respostas, $teste, $rodada) {
                $tela = $this->paraTela($q, $rodada->id);
                if ($teste) { // nada que entregue o gabarito antes da hora
                    $tela['tec'] = null;
                    $tela['antes'] = null;
                    $tela['caixa'] = null;
                }
                if ($t = $respostas[$q->id] ?? null) {
                    $tela['feita'] = ['letra' => $t->resposta, 'selos' => $t->selos, 'r' => $this->retorno($q, $t->acertou, null, $t)];
                }

                return $tela;
            })->values();

        return view('concursos.material.refazer', [
            'material' => $material,
            'f' => ['situacao' => 'fila', 'ordem' => 'caderno', 'qtd' => 20],
            'fila' => $fila->all(),
            'rodada' => [
                'id' => $rodada->id,
                'titulo' => $rodada->titulo,
                'tipo' => $rodada->rotuloTipo(),
                'modo' => $rodada->modo,
                'explicar' => $rodada->explicar,
                'resultado' => route('concursos.material.rodada.resultado', [$material, $rodada]),
                'agora' => AcompanharController::agoraMs(), // a caneta de outro aparelho depois disto é buscada
                'teste' => $teste ? [
                    'respostas' => (object) ($rodada->respostas ?? []),
                    'tempo' => $rodada->tempo_seg,
                    'limite' => $rodada->limite_min,
                    'salvar' => route('concursos.material.rodada.teste', [$material, $rodada]),
                    'entregar' => route('concursos.material.rodada.entregar', [$material, $rodada]),
                ] : null,
            ],
        ]);
    }

    /** Modo teste: guarda as respostas e o tempo (autosave; também pelo sendBeacon ao sair da página). */
    public function salvarTeste(Request $request, Material $material, MaterialRodada $rodada): JsonResponse
    {
        $this->daRodada($request, $material, $rodada);
        if (!$rodada->emTeste()) {
            return response()->json(['ok' => false, 'terminada' => true], 409);
        }
        $this->guardarTeste($request, $rodada);

        return response()->json(['ok' => true, 'tempo' => $rodada->tempo_seg, 'esgotado' => $rodada->esgotado()]);
    }

    /** Modo teste: guarda o que chegou, corrige tudo de uma vez e mostra o resultado. */
    public function entregar(Request $request, Material $material, MaterialRodada $rodada): RedirectResponse
    {
        $this->daRodada($request, $material, $rodada);
        if ($rodada->emTeste()) {
            $this->guardarTeste($request, $rodada);
            $this->corrigirTeste($rodada);
        }

        return redirect()->route('concursos.material.rodada.resultado', [$material, $rodada]);
    }

    /**
     * Junta ao que já estava salvo as respostas de `dados` (JSON: {respostas: {id: {r, certeza, seg}}, tempo}).
     * Só aceita questões da rodada e letras da questão; r vazio apaga a resposta (o tempo fica).
     */
    private function guardarTeste(Request $request, MaterialRodada $rodada): void
    {
        $dados = json_decode((string) $request->input('dados', ''), true);
        if (!is_array($dados)) {
            return;
        }
        $qs = MaterialQuestao::whereKey($rodada->questoes)->get()->keyBy('id');
        $atual = $rodada->respostas ?? [];
        foreach ((array) ($dados['respostas'] ?? []) as $id => $r) {
            $q = $qs[(int) $id] ?? null;
            if (!$q || !is_array($r)) {
                continue;
            }
            $letra = $r['r'] ?? null;
            $atual[$q->id] = [
                'r' => is_string($letra) && in_array($letra, $q->opcoes(), true) ? $letra : null,
                'certeza' => in_array($r['certeza'] ?? null, array_keys(MaterialQuestao::CERTEZAS), true) ? $r['certeza'] : null,
                'selos' => MaterialTentativa::limparSelos($r['selos'] ?? null, $q->opcoes()),
                'seg' => max((int) ($atual[$q->id]['seg'] ?? 0), min(86400, (int) ($r['seg'] ?? 0))),
            ];
        }
        $tempo = max($rodada->tempo_seg, min(86400, (int) ($dados['tempo'] ?? 0)));
        $rodada->forceFill(['respostas' => $atual, 'tempo_seg' => $tempo])->save();
    }

    /** As respostas do teste viram tentativas (na ordem da rodada), mexem nas caixas e fecham a rodada. */
    private function corrigirTeste(MaterialRodada $rodada): void
    {
        $erradas = [];
        DB::connection(config('concursos.connection'))->transaction(function () use ($rodada, &$erradas) {
            $qs = MaterialQuestao::whereKey($rodada->questoes)->get()->keyBy('id');
            $respostas = $rodada->respostas ?? [];
            foreach ($rodada->questoes as $id) {
                $q = $qs[(int) $id] ?? null;
                $r = $respostas[$id] ?? $respostas[(string) $id] ?? null;
                if (!$q || empty($r['r'])) {
                    continue; // em branco: fica sem tentativa
                }
                $acertou = $r['r'] === $q->gabarito;
                MaterialTentativa::create([
                    'questao_id' => $q->id,
                    'user_id' => $rodada->user_id,
                    'resposta' => $r['r'],
                    'acertou' => $acertou,
                    'certeza' => $r['certeza'] ?? null,
                    'rodada_id' => $rodada->id,
                    'selos' => MaterialTentativa::limparSelos($r['selos'] ?? null, $q->opcoes()),
                    'tempo_seg' => isset($r['seg']) ? (int) $r['seg'] : null,
                ]);
                $q->registrarResposta($acertou, $r['certeza'] ?? null);
                if (!$acertou) {
                    $this->erroNosPontos($q);
                    $erradas[] = $q->id;
                }
            }
            $rodada->forceFill(['terminada_em' => now()])->save();
        });
        app(\App\Services\Concursos\OndeErroCartoes::class)->gerarEmSegundoPlano($erradas); // aba "Onde erro"
    }

    private function erroNosPontos(MaterialQuestao $questao): void
    {
        foreach ($this->pontosDa($questao) as $p) {
            $p->update(['vezes_errado' => $p->vezes_errado + 1, 'ultimo_erro_em' => today()]);
        }
    }

    /** Como foi a rodada: placar, cada questão, as rodadas anteriores do caderno e refazer as erradas. */
    public function rodadaResultado(Request $request, Material $material, MaterialRodada $rodada): View|RedirectResponse
    {
        $this->daRodada($request, $material, $rodada);
        if ($rodada->emTeste()) { // o placar só depois de entregar
            return redirect()->route('concursos.material.rodada', [$material, $rodada]);
        }
        $qs = MaterialQuestao::with(['ponto', 'capitulo', 'tentativas'])->whereKey($rodada->questoes)->get()->keyBy('id');
        $respostas = $rodada->respostas();
        $primeiras = $respostas->pluck('id')->flip();
        $tempos = $rodada->modo === 'teste' ? collect($rodada->respostas ?? [])->map(fn ($r) => (int) ($r['seg'] ?? 0))
            : $respostas->map(fn ($t) => $t->tempo_seg);
        $itens = collect($rodada->questoes)->map(fn ($id) => $qs[$id] ?? null)->filter()->values()
            ->map(fn (MaterialQuestao $q, int $n) => [
                'id' => $q->id,
                'n' => $n + 1,
                'assunto' => $q->assuntoTec() ?? $q->ponto?->titulo ?? $q->capitulo?->titulo ?? '—',
                'resposta' => self::nomeOpcao($q, $respostas[$q->id]->resposta ?? null),
                'gabarito' => self::nomeOpcao($q, $q->gabarito),
                'acertou' => $respostas[$q->id]->acertou ?? null,
                'certeza' => isset($respostas[$q->id]) ? (MaterialQuestao::CERTEZAS[$respostas[$q->id]->certeza] ?? null) : null,
                'tec' => $q->id_externo ? 'https://www.tecconcursos.com.br/questoes/' . $q->id_externo : null,
                'tec_n' => $q->id_externo,
                'seg' => $tempos[$q->id] ?? null,
                'motivo' => isset($respostas[$q->id]) ? (MaterialTentativa::MOTIVOS[$respostas[$q->id]->motivo_erro][0] ?? null) : null,
                'motivo_chave' => $respostas[$q->id]->motivo_erro ?? null,
                'motivo_url' => isset($respostas[$q->id]) && $respostas[$q->id]->acertou === false
                    ? route('concursos.material.tentativas.motivo', $respostas[$q->id]) : null,
                'confusao_url' => isset($respostas[$q->id]) && $respostas[$q->id]->acertou === false
                    ? route('concursos.confusoes.salvar', $respostas[$q->id]) : null,
                'achava' => $respostas[$q->id]->confusao_achava ?? null,
                'regra' => $respostas[$q->id]->regra ?? null,
                'explicacao' => $respostas[$q->id]->explicacao ?? null,
                'verdade' => $respostas[$q->id]->confusao_verdade ?? null,
                'ver' => route('concursos.material.rodada', [$material, $rodada]) . '?q=' . $q->id,
                'favorita' => $q->favorita_em !== null,
            ]);
        $rodadas = ($rodada->caderno_tec
            ? MaterialRodada::where('material_id', $material->id)->where('caderno_tec', $rodada->caderno_tec)
            : MaterialRodada::whereKey($rodada->id))
            ->orderByDesc('id')->get()
            ->map(function (MaterialRodada $r) {
                $resp = $r->respostas();

                return ['id' => $r->id, 'quando' => $r->created_at, 'n' => count($r->questoes), 'feitas' => $resp->count(),
                    'certas' => $resp->where('acertou', true)->count(), 'terminada' => $r->terminada_em !== null,
                    'tipo' => $r->rotuloTipo(), 'teste' => $r->modo === 'teste', 'tempo' => $r->modo === 'teste' ? $r->tempo_seg : null];
            });

        return view('concursos.material.rodada', [
            'material' => $material,
            'rodada' => $rodada,
            'itens' => $itens,
            'certas' => $itens->where('acertou', true)->count(),
            'erradas' => $itens->whereStrict('acertou', false)->count(),
            'faltam' => $itens->whereNull('acertou')->count(),
            'rodadas' => $rodadas,
            'estatisticas' => EstatisticasResolucao::de($qs->values(), fn ($t) => isset($primeiras[$t->id])),
            'caderno' => $rodada->caderno_tec ? $this->cadernosTec($this->todasDo($material))->firstWhere('id', $rodada->caderno_tec) : null,
            'naoFeitas' => count($this->naoFeitas($material, $rodada)),
        ]);
    }

    /** As erradas da rodada (no teste entregue, também as em branco). */
    private function erradasDa(MaterialRodada $rodada): array
    {
        $respostas = $rodada->respostas();
        $branco = $rodada->modo === 'teste' && $rodada->terminada_em !== null; // em branco no teste conta como errada

        return array_values(array_filter($rodada->questoes, fn ($id) => isset($respostas[$id]) ? !$respostas[$id]->acertou : $branco));
    }

    /**
     * As que ficaram por fazer: as da rodada sem resposta nela (fora do teste entregue, onde já contam como
     * erradas) e, num caderno do TEC, as do caderno que nunca foram respondidas no app.
     */
    private function naoFeitas(Material $material, MaterialRodada $rodada): array
    {
        $ids = [];
        if (!($rodada->modo === 'teste' && $rodada->terminada_em !== null)) {
            $respostas = $rodada->respostas();
            $ids = array_values(array_filter($rodada->questoes, fn ($id) => !isset($respostas[$id])));
        }
        if ($rodada->caderno_tec) {
            $doCaderno = MaterialQuestao::where('material_id', $material->id)->whereDoesntHave('tentativas')->get()
                ->filter(fn ($q) => collect($q->cadernos_tec ?? [])->firstWhere('id', $rodada->caderno_tec) !== null)
                ->sortBy('ordem')->pluck('id')->all();
            $ids = array_merge($ids, array_diff($doCaderno, $ids));
        }

        return array_map('intval', $ids);
    }

    /**
     * Nova rodada a partir desta: as que errou nela (no teste, também as em branco), todas dela de novo
     * ou, num caderno do TEC, as erradas, as certas ou todas do caderno. Em modo estudo ou teste.
     */
    public function rodadaRefazer(Request $request, Material $material, MaterialRodada $rodada): RedirectResponse
    {
        $this->daRodada($request, $material, $rodada);
        $dados = $request->validate([
            'quais' => ['required', Rule::in(['erradas', 'erradas_nf', 'todas', 'erradas_tec', 'certas_tec', 'todas_caderno'])],
            'modo' => ['nullable', Rule::in(['estudo', 'teste'])],
            'limite' => ['nullable', 'integer', 'min:1', 'max:600'],
        ]);
        $quais = $dados['quais'];
        if (in_array($quais, ['erradas_tec', 'certas_tec', 'todas_caderno'], true)) {
            abort_if($rodada->caderno_tec === null, 404);
            $tipo = $quais === 'todas_caderno' ? 'todas' : $quais;
            $ids = $this->doCaderno($this->todasDo($material), $rodada->caderno_tec, $tipo)->pluck('id')->all();
        } else {
            $tipo = 'refazer_' . $quais;
            $ids = match ($quais) {
                'todas' => $rodada->questoes,
                'erradas_nf' => array_values(array_unique(array_merge(array_map('intval', $this->erradasDa($rodada)), $this->naoFeitas($material, $rodada)))),
                default => $this->erradasDa($rodada),
            };
        }
        if ($ids === []) {
            return back()->with('status', $quais === 'erradas_nf' ? 'Não há erradas nem questões por fazer.' : ($quais === 'erradas' ? 'Você não errou nenhuma nesta rodada.' : 'Não há questões ' . MaterialRodada::TIPOS[$tipo] . '.'));
        }
        if ($rodada->caderno_tec) { // rodada aberta e nunca respondida (só deu uma olhada): sai do caminho
            MaterialRodada::where('material_id', $material->id)->where('caderno_tec', $rodada->caderno_tec)->whereNull('terminada_em')
                ->whereKeyNot($rodada->id)->get()->filter(fn (MaterialRodada $r) => !$r->tentativas()->exists() && empty($r->respostas))->each->delete();
        }
        if ($rodada->caderno_tec && ($aberta = MaterialRodada::where('material_id', $material->id)->where('caderno_tec', $rodada->caderno_tec)->whereNull('terminada_em')->latest('id')->first())) {
            return redirect()->route('concursos.material.rodada', [$material, $aberta])
                ->with('status', 'Este caderno tem uma rodada em andamento: termine-a antes de começar outra.');
        }
        $nova = $this->novaRodada($request, $material, $rodada->caderno_tec, $rodada->titulo, $ids, $tipo, $dados['modo'] ?? 'estudo', $dados['limite'] ?? null);

        return redirect()->route('concursos.material.rodada', [$material, $nova]);
    }

    private static function nomeOpcao(MaterialQuestao $q, ?string $x): ?string
    {
        return $q->tipo === 'CE' && $x !== null ? ($x === 'C' ? 'Certo' : 'Errado') : $x;
    }

    /** Modo "explicar primeiro": guarda a explicação do gabarito escrita antes de abrir o comentário. */
    public function explicacao(Request $request, MaterialTentativa $tentativa): JsonResponse
    {
        abort_unless($tentativa->user_id === $request->user()->id, 404);
        $dados = $request->validate(['explicacao' => ['nullable', 'string', 'max:4000']]);
        $tentativa->update(['explicacao' => trim($dados['explicacao'] ?? '') ?: null]);

        return response()->json(['explicacao' => $tentativa->explicacao]);
    }

    /** Causa do erro de uma tentativa errada (vazio desmarca). */
    public function motivo(Request $request, MaterialTentativa $tentativa): JsonResponse
    {
        abort_unless($tentativa->user_id === $request->user()->id && !$tentativa->acertou, 404);
        $dados = $request->validate(['motivo' => ['nullable', Rule::in(array_keys(MaterialTentativa::MOTIVOS))]]);
        $tentativa->update(['motivo_erro' => $dados['motivo'] ?? null]);

        return response()->json(['motivo' => $tentativa->motivo_erro]);
    }

    /** Liga/desliga a estrela da questão (favoritas aparecem no filtro do Refazer e no livro). */
    public function favoritar(Request $request, MaterialQuestao $questao): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        $liga = $request->has('favorita') ? $request->boolean('favorita') : $questao->favorita_em === null;
        $questao->forceFill(['favorita_em' => $liga ? now() : null])->save();

        return response()->json(['favorita' => $liga]);
    }

    /**
     * "Faltou no resumo": liga/desliga o pedido da questão (com uma nota opcional). Os pedidos viram
     * seções do resumo em lote (php artisan concursos:lacunas). Pedido já resolvido não volta a abrir.
     */
    public function lacuna(Request $request, MaterialQuestao $questao): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        $dados = $request->validate(['liga' => ['required', 'boolean'], 'nota' => ['nullable', 'string', 'max:2000']]);
        $atual = MaterialLacuna::where('questao_id', $questao->id)->first();

        if (!$dados['liga']) {
            if ($atual && !$atual->resolvida_em) {
                $atual->delete();
            }

            return response()->json(['lacuna' => self::lacunaDaTela($atual?->resolvida_em ? $atual : null)]);
        }

        $lacuna = $atual ?? new MaterialLacuna(['material_id' => $questao->material_id, 'questao_id' => $questao->id]);
        $lacuna->capitulo_id = MaterialLacuna::teoriaDa($questao);
        $lacuna->tipo = 'faltou';
        if (array_key_exists('nota', $dados)) {
            $lacuna->nota = $dados['nota'];
        }
        $lacuna->save();

        return response()->json(['lacuna' => self::lacunaDaTela($lacuna)]);
    }

    /**
     * Fim da bateria → "Revisar o resumo": as erradas viram pedidos "verificar" (as "📌 Faltou no resumo"
     * já são pedidos) e volta o prompt para o Antigravity (skill revisar-resumo).
     */
    public function revisarResumo(Request $request, Material $material, RevisaoResumo $revisao): JsonResponse
    {
        abort_unless($material->user_id === $request->user()->id, 404);
        $dados = $request->validate([
            'erradas' => ['array', 'max:500'], 'erradas.*' => ['integer'],
            'questoes' => ['array', 'max:500'], 'questoes.*' => ['integer'],
        ]);

        return response()->json($revisao->registrar($material, $dados['erradas'] ?? [], $dados['questoes'] ?? []));
    }

    private static function lacunaDaTela(?MaterialLacuna $l): ?array
    {
        return $l ? ['nota' => $l->nota, 'tipo' => $l->tipo, 'resolvida' => $l->resolvida_em?->toDateString(), 'onde' => $l->resolucao] : null;
    }

    private function daRodada(Request $request, Material $material, MaterialRodada $rodada): void
    {
        abort_unless($material->user_id === $request->user()->id && $rodada->material_id === $material->id, 404);
    }

    /**
     * Trechos que tornam cada alternativa errada, para grifar depois de um erro. Pedido à parte
     * (o Gemini pode levar alguns segundos) e só depois de o aluno ter respondido a questão.
     */
    public function trechos(Request $request, MaterialQuestao $questao, TrechosErrados $trechos, PreparoQuestao $preparo): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        abort_unless($questao->tentativas()->where('user_id', $request->user()->id)->exists(), 403);

        $t = $preparo->comTrava($questao, 'trechos', fn () => $trechos->para($questao));

        return $t === null
            ? response()->json(['erro' => 'Não consegui analisar as alternativas agora.'], 503)
            : response()->json(['trechos' => (object) $t]);
    }

    /**
     * Comentário da questão: o editado/gerado ou, quando o caderno não trouxe comentário de
     * professor, um novo escrito pelo Gemini (uma vez; fica salvo). Só depois de responder.
     */
    public function comentario(Request $request, MaterialQuestao $questao, ComentarioGemini $gemini, PreparoQuestao $preparo): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        abort_unless($questao->tentativas()->where('user_id', $request->user()->id)->exists(), 403);

        $ok = $preparo->comTrava($questao, 'comentario', fn () => !PreparoQuestao::faltaComentario($questao) || $gemini->gerar($questao) !== null);
        if (!$ok) {
            return response()->json(['erro' => 'Não consegui gerar o comentário agora.'], 503);
        }

        return response()->json(['html' => $questao->comentario_html, 'fonte' => $questao->comentario_fonte, 'origem' => $questao->comentario_origem]);
    }

    /**
     * Comentário novo do Gemini para ler ao lado do atual (mesmo que o caderno tenha comentário de
     * professor). Não troca nada: "Substituir" (substituirComentario) é que salva. Só depois de responder.
     */
    public function comentarioGemini(Request $request, MaterialQuestao $questao, ComentarioGemini $gemini): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        abort_unless($questao->tentativas()->where('user_id', $request->user()->id)->exists(), 403);

        $html = $gemini->sugerir($questao);

        return $html === null
            ? response()->json(['erro' => 'Não consegui gerar o comentário agora.'], 503)
            : response()->json(['html' => $html, 'origem' => $gemini->origem()]);
    }

    /** Troca o comentário do professor pelo do Gemini (o já sugerido ou um novo). "Editar" e apagar tudo volta ao do caderno. */
    public function substituirComentario(Request $request, MaterialQuestao $questao, ComentarioGemini $gemini): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        abort_unless($questao->tentativas()->where('user_id', $request->user()->id)->exists(), 403);

        if ($gemini->substituir($questao) === null) {
            return response()->json(['erro' => 'Não consegui gerar o comentário agora.'], 503);
        }

        return response()->json(['html' => $questao->comentario_html, 'fonte' => $questao->comentario_fonte, 'origem' => $questao->comentario_origem]);
    }

    /**
     * Adianta o Gemini (grifos, porquê, corrigida e comentário) enquanto a questão é lida. Não devolve
     * nada da questão, então pode ser chamado antes da resposta; a tela não espera o retorno.
     */
    public function preparar(Request $request, MaterialQuestao $questao, PreparoQuestao $preparo): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        ignore_user_abort(true); // a tela pode trocar de questão antes de terminar

        return response()->json(['situacao' => $preparo->preparar($questao)]);
    }

    /** Salva o comentário editado (HTML limpo; imagens só dos anexos do material). Vazio volta ao do caderno. */
    public function salvarComentario(Request $request, MaterialQuestao $questao): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        $dados = $request->validate(['html' => ['nullable', 'string', 'max:200000']]);
        $html = HtmlComentario::limpar($dados['html'] ?? '');
        $questao->forceFill(['comentario_html' => $html === '' ? null : $html, 'comentario_fonte' => $html === '' ? null : 'aluno', 'comentario_origem' => null])->save();

        return response()->json(['html' => $questao->comentario_html, 'fonte' => $questao->comentario_fonte, 'origem' => null, 'original' => $questao->comentario]);
    }

    /** Salva "Meus comentários" da questão (HTML limpo; imagens só dos anexos do material). Vazio apaga. */
    public function salvarMeuComentario(Request $request, MaterialQuestao $questao): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        $dados = $request->validate(['html' => ['nullable', 'string', 'max:200000']]);
        $html = HtmlComentario::limpar($dados['html'] ?? '');
        $questao->forceFill(['meu_comentario' => $html === '' ? null : $html])->save();

        return response()->json(['html' => $questao->meu_comentario]);
    }

    /**
     * Rabiscos da caneta por cima da questão: traços em unidades da largura da área (1000), mesma
     * limpeza da tinta do livro, e o espaço em branco acrescentado embaixo para fazer conta.
     */
    public function salvarTinta(Request $request, MaterialQuestao $questao, Documento $documento): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        // Cada vez que a questão é feita tem a sua: a da rodada (?rodada= na URL) ou a avulsa do dia.
        $rodadaId = $request->integer('rodada') ?: null;
        if ($rodadaId) {
            $rodada = MaterialRodada::find($rodadaId);
            abort_unless($rodada && $rodada->user_id === $request->user()->id && $rodada->tem($questao->id), 404);
        }
        $tinta = $this->tintaLimpa($request, $documento, 4000);
        $vez = MaterialTinta::daVez($questao->id, $rodadaId);
        if ($tinta) {
            $vez->forceFill(['tinta' => $tinta])->save();
        } elseif ($vez->exists) {
            $vez->delete();
        }
        AcompanharController::registrarTinta($request->user()->id, 'tinta', $questao->id, $rodadaId, $request->header('X-Aparelho'), $tinta);

        return response()->json(['tinta' => $tinta]);
    }

    /**
     * "Guardar rabiscos": a tinta desta vez sai da questão (a folha volta limpa para a próxima vez) e
     * vai para o histórico (tintas_antes), para ver depois como a questão foi feita.
     */
    public function guardarTinta(Request $request, MaterialQuestao $questao): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        $rodadaId = $request->integer('rodada') ?: null;
        $vez = MaterialTinta::daVez($questao->id, $rodadaId);
        if ($vez->exists) {
            $vez->forceFill(['guardada_em' => now()])->save();
        }
        AcompanharController::registrarTinta($request->user()->id, 'tinta', $questao->id, $rodadaId, $request->header('X-Aparelho'), null);
        $tintas = $questao->tintas()->with('rodada')->orderByDesc('updated_at')->orderByDesc('id')->get();

        return response()->json(['tinta' => null, 'tintas_antes' => self::tintasAntes($tintas, null)]);
    }

    /**
     * "Verificar com o Gemini" em Meus comentários: o texto e as transcrições vêm do que está salvo;
     * a caneta chega desenhada pelo navegador em PNG (até 6 faixas da página, de cima para baixo).
     * A resposta fica guardada na questão (meu_verificacao) até verificar de novo ou fechar no ✕.
     */
    public function verificarMeu(Request $request, MaterialQuestao $questao, VerificacaoGemini $gemini): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        $request->validate(['imagens' => ['nullable', 'array', 'max:6'], 'imagens.*' => ['string', 'max:6000000']]);
        $imagens = [];
        foreach ($request->input('imagens', []) as $img) {
            $bytes = base64_decode((string) preg_replace('#^data:image/png;base64,#', '', $img), true);
            if ($bytes !== false && substr($bytes, 1, 3) === 'PNG') {
                $imagens[] = $bytes;
            }
        }
        $texto = trim(implode(PHP_EOL . PHP_EOL, array_filter([
            HtmlComentario::texto($questao->meu_comentario),
            ...array_map(fn ($a) => trim((string) ($a['txt'] ?? '')), $questao->meu_audios ?? []),
        ])));
        if ($texto === '' && !$imagens) {
            return response()->json(['message' => 'Escreva alguma coisa (texto, caneta ou nota falada) antes de verificar.'], 422);
        }
        $html = $gemini->verificar($questao, $texto, $imagens);
        if ($html === null) {
            return response()->json(['message' => 'O Gemini não respondeu agora. Tente de novo em instantes.'], 503);
        }

        $verificacao = ['html' => $html, 'em' => now()->toIso8601String()];
        $questao->forceFill(['meu_verificacao' => $verificacao])->save();

        return response()->json($verificacao);
    }

    /** ✕ no quadro da verificação: tira a última verificação guardada. */
    public function apagarVerificacaoMeu(Request $request, MaterialQuestao $questao): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        $questao->forceFill(['meu_verificacao' => null])->save();

        return response()->json(['ok' => true]);
    }

    /** Notas faladas da página de "Meus comentários": a lista { id, dur, txt } (o áudio já foi enviado). */
    public function salvarMeuAudios(Request $request, MaterialQuestao $questao): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        $request->validate(['audios' => ['present', 'array']]);
        $audios = Documento::limparAudios($request->input('audios'));
        $questao->forceFill(['meu_audios' => $audios ?: null])->save();

        return response()->json(['audios' => $audios]);
    }

    /** Traços da caneta na página de "Meus comentários" (mesmo formato; a página cresce mais). */
    public function salvarMeuTinta(Request $request, MaterialQuestao $questao, Documento $documento): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        $questao->forceFill(['meu_tinta' => $this->tintaLimpa($request, $documento, 20000)])->save();
        AcompanharController::registrarTinta($request->user()->id, 'meu_tinta', $questao->id, null, $request->header('X-Aparelho'), $questao->meu_tinta);

        return response()->json(['tinta' => $questao->meu_tinta]);
    }

    /**
     * Nota num trecho da questão (o trecho é <mark data-nota="id"> no HTML): texto, tinta e áudios da
     * nota falada, no formato da nota do livro. Vazia, sai da lista.
     */
    public function salvarNota(Request $request, MaterialQuestao $questao, string $nota, Documento $documento): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        $dados = $request->validate([
            'texto' => ['nullable', 'string', 'max:5000'],
            'tracos' => ['nullable', 'array'],
            'altura' => ['nullable', 'integer'],
            'audios' => ['nullable', 'array'],
        ]);
        $limpa = $documento->limparNotaPonto(['id' => $nota] + $dados);
        $notas = $questao->notas ?? [];
        if ($limpa) {
            $notas[$nota] = $limpa;
        } else {
            unset($notas[$nota]);
        }
        $questao->forceFill(['notas' => $notas ?: null])->save();

        return response()->json(['nota' => $limpa]);
    }

    private function tintaLimpa(Request $request, Documento $documento, int $maxExtra): ?array
    {
        $dados = $request->validate(['tracos' => ['present', 'array'], 'extra' => ['nullable', 'integer']]);
        $tracos = $documento->limparTinta($dados['tracos']);
        $extra = max(0, min($maxExtra, (int) ($dados['extra'] ?? 0)));

        return $tracos || $extra ? ['tracos' => $tracos, 'extra' => $extra] : null;
    }

    /**
     * Salva a questão editada: enunciado e alternativas em HTML limpo (imagens só dos anexos do
     * material). O texto puro acompanha, para Gemini, busca e grifos. "restaurar" volta ao do caderno.
     */
    public function salvarQuestao(Request $request, MaterialQuestao $questao): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        $dados = $request->validate([
            'restaurar' => ['nullable', 'boolean'],
            'enunciado' => ['required_without:restaurar', 'nullable', 'string', 'max:200000'],
            'alternativas' => ['nullable', 'array'],
            'alternativas.*' => ['nullable', 'string', 'max:50000'],
        ]);

        if (!empty($dados['restaurar'])) {
            $o = $questao->original_questao;
            if ($o) {
                $questao->forceFill(['enunciado' => $o['enunciado'], 'alternativas' => $o['alternativas']]);
            }
            $questao->forceFill(['enunciado_html' => null, 'alternativas_html' => null, 'original_questao' => null])->save();

            return response()->json($this->paraTela($questao->fresh(['secao', 'ponto', 'capitulo', 'tentativas', 'lacuna'])));
        }

        $enun = HtmlComentario::limpar($dados['enunciado'] ?? '');
        if ($enun === '') {
            throw \Illuminate\Validation\ValidationException::withMessages(['enunciado' => 'O enunciado não pode ficar vazio.']);
        }
        $original = $questao->original_questao ?? ['enunciado' => $questao->enunciado, 'alternativas' => $questao->alternativas];
        $alts = $questao->alternativas;
        $altsHtml = null;
        if ($questao->tipo === 'ME' && is_array($alts)) {
            $altsHtml = [];
            foreach ($alts as $k => $a) {
                $novo = $dados['alternativas'][$a['letra']] ?? null;
                if ($novo === null) {
                    $altsHtml[$a['letra']] = $questao->alternativas_html[$a['letra']] ?? HtmlComentario::deTexto($a['texto']);
                    continue;
                }
                $h = HtmlComentario::limpar($novo);
                if ($h === '') {
                    throw \Illuminate\Validation\ValidationException::withMessages(['alternativas' => "A alternativa {$a['letra']} não pode ficar vazia."]);
                }
                $altsHtml[$a['letra']] = $h;
                $alts[$k]['texto'] = HtmlComentario::texto($h);
            }
        }
        $questao->forceFill([
            'enunciado' => HtmlComentario::texto($enun),
            'enunciado_html' => $enun,
            'alternativas' => $alts,
            'alternativas_html' => $altsHtml,
            'original_questao' => $original,
        ])->save();

        return response()->json($this->paraTela($questao->fresh(['secao', 'ponto', 'capitulo', 'tentativas', 'lacuna'])));
    }

    /** Pontos do resumo ligados à questão: o dela e os que citam o nº do TEC (baterias diferentes). */
    private function pontosDa(MaterialQuestao $q): Collection
    {
        $pontos = Material::pontosDe($q->material_id)->get();

        return $pontos->filter(fn (MaterialPonto $p) => $p->id === $q->ponto_id
            || ($q->id_externo && in_array($q->id_externo, array_map('strval', $p->questoes ?? []), true)))
            ->sortByDesc(fn ($p) => $p->id === $q->ponto_id)->values();
    }

    private function textoCaixa(?int $antes, MaterialQuestao $q): ?string
    {
        if (!$q->caixa) {
            return null;
        }
        if ($q->caixa > 3) {
            return 'Passou pelas três caixas: saiu da fila (dominada).';
        }
        $quando = $q->revisar_em->isTomorrow() ? 'amanhã' : 'em ' . (int) today()->diffInDays($q->revisar_em) . ' dias (' . $q->revisar_em->format('d/m') . ')';
        $mov = $antes && $antes !== $q->caixa ? "Caixa {$antes} → {$q->caixa}" : "Caixa {$q->caixa}";

        return "{$mov}: volta {$quando}.";
    }

    /** @return list<int> o capítulo e todos os subcapítulos dele, do mesmo livro */
    private function comSubcapitulos(Material $material, int $capituloId): array
    {
        $ids = MaterialCapitulo::where('material_id', $material->id)->whereKey($capituloId)->pluck('id')->all();
        for ($nivel = $ids; $nivel; ) {
            $nivel = MaterialCapitulo::where('material_id', $material->id)->whereIn('parent_id', $nivel)->pluck('id')->all();
            array_push($ids, ...$nivel);
        }

        return $ids ?: [0];
    }

    /** Números do topo: fila de hoje por caixa, próximos dias e situação de todas. */
    private function painel(Collection $todas): array
    {
        $naFila = $todas->filter(fn ($q) => $q->caixa >= 1 && $q->caixa <= 3);
        $hoje = $naFila->filter(fn ($q) => $q->naFilaHoje());

        return [
            'hoje' => $hoje->count(),
            'porCaixa' => [1 => $hoje->where('caixa', 1)->count(), 2 => $hoje->where('caixa', 2)->count(), 3 => $hoje->where('caixa', 3)->count()],
            'amanha' => $naFila->filter(fn ($q) => $q->revisar_em?->isTomorrow())->count(),
            'semana' => $naFila->filter(fn ($q) => $q->revisar_em && $q->revisar_em->gt(today()) && $q->revisar_em->lte(today()->addDays(7)))->count(),
            'estados' => $todas->countBy(fn ($q) => $q->estado())->all() + ['errando' => 0, 'revisando' => 0, 'dominado' => 0],
            'total' => $todas->count(),
            'quinzena' => $todas->filter(fn ($q) => $q->erradaDesde(self::inicioQuinzena()))->count(),
        ];
    }

    /** Uma linha da tabela "Já feitas": vezes, sequência de acertos/erros, próxima revisão. */
    private function paraHistorico(MaterialQuestao $q): array
    {
        $t = $q->tentativas->sortBy('id')->values();
        $acertos = $t->where('acertou', true)->count();

        return [
            'id' => $q->id,
            'tec' => $q->id_externo,
            'tec_url' => $q->id_externo ? 'https://www.tecconcursos.com.br/questoes/' . $q->id_externo : null,
            'assunto' => $q->assuntoTec() ?? $q->ponto?->titulo ?? '—',
            'caderno' => $q->secao?->titulo ?? '—',
            'resultado_tec' => $q->resultado_tec,
            'data_tec' => $q->data_tec,
            'vezes' => $t->count(),
            'acertos' => $acertos,
            'pct' => (int) round($acertos / max(1, $t->count()) * 100),
            'seq' => $t->take(-12)->map(fn ($x) => [
                'ok' => $x->acertou,
                'titulo' => $x->created_at->format('d/m/Y H:i') . ' · ' . ($x->acertou ? 'acertou' : 'errou (marcou ' . $x->resposta . ')')
                    . ($x->certeza ? ' · ' . (MaterialQuestao::CERTEZAS[$x->certeza] ?? $x->certeza) : ''),
            ])->values()->all(),
            'primeira' => $t->first()->created_at,
            'ultima' => $t->last()->created_at,
            'estado' => $q->estado(),
            'proxima' => $q->caixa >= 1 && $q->caixa <= 3 && $q->revisar_em ? $q->revisar_em : null,
            'caixa' => $q->caixa >= 1 && $q->caixa <= 3 ? $q->caixa : null,
            'refazer' => route('concursos.material.refazer', [$q->material_id, 'ids' => $q->id, 'situacao' => 'todas', 'iniciar' => 1]),
        ];
    }

    /**
     * Cadernos do TEC de onde vieram as questões, na ordem das seções e da data, com o total de
     * questões e de erradas de cada um. A data entra no rótulo porque há cadernos com o mesmo nome.
     *
     * @return Collection<int, array{id: string, titulo: string, total: int, erradas: int}>
     */
    private function cadernosTec(Collection $todas): Collection
    {
        $out = [];
        foreach ($todas as $q) {
            foreach ($q->cadernos_tec ?? [] as $c) {
                $out[$c['id']] ??= ['id' => $c['id'], 'nome' => $c['nome'], 'data' => $c['data'] ?? null, 'total' => 0, 'erradas' => 0, 'feitas' => 0];
                $out[$c['id']]['total']++;
                $out[$c['id']]['erradas'] += ! empty($c['errou']) ? 1 : 0; // errou naquele caderno
                $out[$c['id']]['feitas'] += ($c['feita'] ?? true) ? 1 : 0; // resolvida no TEC (caderno "APP": nenhuma)
            }
        }

        return collect($out)
            ->sortBy(fn ($c) => mb_strtolower($c['nome']) . '|' . ($c['data'] ?? '9999'))
            ->map(fn ($c) => [
                'id' => $c['id'],
                'titulo' => $c['nome'] . ($c['data'] ? ' · ' . Carbon::parse($c['data'])->format('d/m/Y') : ' · nº ' . $c['id']),
                'data' => $c['data'],
                'total' => $c['total'],
                'erradas' => $c['erradas'],
                'certas' => $c['feitas'] - $c['erradas'],
                'app' => $c['feitas'] === 0, // salvo no TEC para fazer aqui
            ])->values();
    }

    /**
     * Cadernos do TEC para a lista da tela de Questões: o desempenho das questões de cada um e a
     * última rodada feita aqui (em andamento → continuar; terminada → ver o resultado).
     */
    private function listaCadernos(Material $material, Collection $todas, Collection $cadernos): Collection
    {
        if ($cadernos->isEmpty()) {
            return collect();
        }
        $rodadas = MaterialRodada::where('material_id', $material->id)->whereNotNull('caderno_tec')
            ->orderBy('id')->get()->groupBy('caderno_tec');
        $porRodada = $todas->flatMap(fn ($q) => $q->tentativas)->whereNotNull('rodada_id')->groupBy('rodada_id');
        $porCaderno = [];
        foreach ($todas as $q) {
            foreach ($q->cadernos_tec ?? [] as $c) {
                $porCaderno[$c['id']][] = $q;
            }
        }

        return $cadernos->map(function (array $c) use ($rodadas, $porRodada, $porCaderno) {
            $r = ($rodadas[$c['id']] ?? collect())->last();
            $rodada = null;
            if ($r) {
                $ids = array_flip(array_map('intval', $r->questoes));
                $resp = ($porRodada[$r->id] ?? collect())->filter(fn ($t) => isset($ids[$t->questao_id]))->unique('questao_id');
                $rodada = [
                    'aberta' => $r->terminada_em === null,
                    'tipo' => MaterialRodada::TIPOS[$r->tipo] ?? $r->tipo,
                    'feitas' => $resp->count(),
                    'de' => count($ids),
                    'pct' => $resp->isNotEmpty() ? (int) round($resp->where('acertou', true)->count() / $resp->count() * 100) : null,
                    'quando' => ($r->terminada_em ?? $r->updated_at ?? $r->created_at)?->timezone(config('concursos.fuso')),
                    'url' => $r->terminada_em === null
                        ? route('concursos.material.rodada', [$r->material_id, $r])
                        : route('concursos.material.rodada.resultado', [$r->material_id, $r]),
                ];
            }

            return $c + ['linha' => DesempenhoQuestoes::linha(collect($porCaderno[$c['id']] ?? [])), 'rodada' => $rodada];
        });
    }

    /** "CESPE · 2024 · …" → banca (primeiro pedaço da origem). */
    private static function banca(MaterialQuestao $q): ?string
    {
        $b = trim(explode(' · ', (string) $q->origem)[0]);

        return $b !== '' && !preg_match('/^\d{4}$/', $b) ? $b : null;
    }

    /** As outras vezes (fora a de agora), da mais nova para a mais velha. */
    private static function tintasAntes($tintas, ?MaterialTinta $vez): array
    {
        return $tintas->reject(fn ($t) => $t === $vez)
            ->map(fn ($t) => ['rotulo' => $t->rotulo(), 'tinta' => $t->tinta])->values()->all();
    }

    private function paraTela(MaterialQuestao $q, ?int $rodadaId = null): array
    {
        $tintas = $q->tintas()->with('rodada')->orderByDesc('updated_at')->orderByDesc('id')->get();
        $vez = $tintas->first(fn ($t) => $t->daVezDe($rodadaId));
        // Itens "I. … II. …" que o PDF juntou numa linha voltam a ficar um por linha.
        $quebra = fn (string $t) => preg_replace('/\s+(?=(?:I|II|III|IV|V|VI)\s?[.\-–)]\s)/u', "\n", $t);
        $antes = $q->ultimaTentativa
            ? ($q->ultimaTentativa->acertou ? 'acertou' : 'errou') . ' no app em ' . $q->ultimaTentativa->created_at->format('d/m')
            : ($q->resultado_tec ? ($q->resultado_tec === 'certa' ? 'acertou' : 'errou') . ' no TEC' . ($q->data_tec ? ' em ' . $q->data_tec->format('d/m/y') : '') : null);

        return [
            'id' => $q->id,
            'url' => route('concursos.material.questoes.responder', $q),
            'trechos' => route('concursos.material.questoes.trechos', $q),
            'preparar' => PreparoQuestao::faltaTrechos($q) || PreparoQuestao::faltaComentario($q) ? route('concursos.material.questoes.preparar', $q) : null,
            'comentario' => route('concursos.material.questoes.comentario', $q),
            'meu_comentario' => $q->meu_comentario, // limpo ao salvar (HtmlComentario)
            'meu_comentario_url' => route('concursos.material.questoes.meu-comentario', $q),
            'tinta' => $vez?->tinta,
            'tinta_url' => route('concursos.material.questoes.tinta', ['questao' => $q, 'rodada' => $rodadaId]),
            // As outras vezes, da mais nova para a mais velha, para consultar sem misturar com a de agora.
            'tintas_antes' => self::tintasAntes($tintas, $vez),
            'tinta_guardar_url' => route('concursos.material.questoes.tinta.guardar', ['questao' => $q, 'rodada' => $rodadaId]),
            'meu_tinta' => $q->meu_tinta,
            'meu_tinta_url' => route('concursos.material.questoes.meu-tinta', $q),
            'meu_audios' => $q->meu_audios ?? [],
            'meu_audios_url' => route('concursos.material.questoes.meu-audios', $q),
            'meu_verificar_url' => route('concursos.material.questoes.meu-verificar', $q),
            'meu_verificacao' => $q->meu_verificacao, // { html (limpo, HtmlComentario), em }
            'notas' => (object) ($q->notas ?? []), // por id do <mark data-nota> no HTML
            'nota_url' => route('concursos.material.questoes.nota', ['questao' => $q, 'nota' => '__id__']),
            'anexos' => route('concursos.material.anexos.store', $q->material_id),
            'caderno' => $q->secao?->titulo,
            'assunto' => $q->assuntoTec() ?? $q->ponto?->titulo ?? $q->capitulo?->titulo,
            'origem' => $q->origem,
            'tipo' => $q->tipo,
            'caixa' => $q->caixa >= 1 && $q->caixa <= 3 ? $q->caixa : null,
            'editar' => route('concursos.material.questoes.salvar', $q),
            'tec' => $q->id_externo ? 'https://www.tecconcursos.com.br/questoes/' . $q->id_externo : null,
            'tec_n' => $q->id_externo,
            'editada' => $q->original_questao !== null, // importada com HTML (tabela em imagem) não é "editada"
            'enunciado' => $quebra($q->enunciado),
            'enunciado_html' => $q->enunciado_html, // limpo ao salvar (HtmlComentario)
            'alternativas' => $q->tipo === 'ME'
                ? array_map(fn ($a) => ['letra' => $a['letra'], 'texto' => $quebra($a['texto']), 'html' => $q->alternativas_html[$a['letra']] ?? null], $q->alternativas ?? [])
                : [['letra' => 'C', 'texto' => 'Certo'], ['letra' => 'E', 'texto' => 'Errado']],
            'antes' => $antes,
            'favorita' => $q->favorita_em !== null,
            'favoritar' => route('concursos.material.questoes.favorita', $q),
            'lacuna' => self::lacunaDaTela($q->lacuna),
            'lacuna_url' => route('concursos.material.questoes.lacuna', $q),
            'vezes' => $n = $q->tentativas->count(),
            'acertos' => $n ? $q->tentativas->where('acertou', true)->count() : 0,
        ];
    }
}
