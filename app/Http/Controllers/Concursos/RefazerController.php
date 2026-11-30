<?php

namespace App\Http\Controllers\Concursos;

use App\Http\Controllers\Controller;
use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialPonto;
use App\Models\Concursos\MaterialQuestao;
use App\Models\Concursos\MaterialRodada;
use App\Models\Concursos\MaterialTentativa;
use App\Services\Concursos\Leis\Citacoes;
use App\Services\Concursos\ComentarioGemini;
use App\Services\Concursos\DesempenhoQuestoes;
use App\Services\Concursos\HtmlComentario;
use App\Services\Concursos\Livro\Documento;
use App\Services\Concursos\PreparoQuestao;
use App\Services\Concursos\TrechosErrados;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
        ]) + ['situacao' => 'fila', 'ordem' => 'caderno', 'qtd' => 20];

        $todas = DesempenhoQuestoes::prepararUltima(MaterialQuestao::with(['secao', 'ponto', 'capitulo', 'tentativas'])
            ->where('material_id', $material->id)
            ->get()
            ->sortBy(fn ($q) => sprintf('%05d-%05d', $q->secao?->ordem ?? 0, $q->ordem))
            ->values());
        // Um caderno do TEC sozinho (situação "fila" ou "erradas no TEC") vira uma atividade: começa,
        // continua de onde parou ou mostra como foi. Outras situações e filtros seguem a busca livre.
        if ($request->boolean('iniciar') && ($f['caderno_tec'] ?? null) && in_array($f['situacao'], ['fila', 'erradas_tec'], true)
            && !array_filter(array_intersect_key($f, array_flip(['secao', 'ponto', 'capitulo', 'banca', 'assunto', 'de', 'ate', 'tec_de', 'tec_ate', 'ids', 'tec'])))) {
            return $this->abrirCaderno($request, $material, $f['caderno_tec'], $todas);
        }
        $de = isset($f['de']) ? Carbon::parse($f['de'])->startOfDay() : null;
        $ate = isset($f['ate']) ? Carbon::parse($f['ate'])->endOfDay() : null;

        $filtradas = $todas
            ->when($f['ids'] ?? null, fn ($c, $ids) => $c->whereIn('id', array_map('intval', explode(',', $ids))))
            ->when($f['tec'] ?? null, fn ($c, $tec) => $c->whereIn('id_externo', explode(',', $tec)))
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
        $fila = $request->boolean('iniciar') ? $filtradas->take($f['qtd'])->values() : collect();

        return view('concursos.material.refazer', [
            'material' => $material,
            'f' => $f,
            'painel' => $this->painel($todas),
            'geral' => DesempenhoQuestoes::linha($todas),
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
            'cadernosTec' => $this->cadernosTec($todas),
            'bancas' => $todas->map(fn ($q) => self::banca($q))->filter()->countBy()->sortKeys(),
            'disponiveis' => $filtradas->count(),
            'fila' => $fila->map(fn ($q) => $this->paraTela($q))->all(),
        ]);
    }

    public function responder(Request $request, MaterialQuestao $questao): JsonResponse
    {
        abort_unless($questao->material->user_id === $request->user()->id, 404);
        $dados = $request->validate([
            'resposta' => ['required', Rule::in($questao->opcoes())],
            'certeza' => ['nullable', Rule::in(array_keys(MaterialQuestao::CERTEZAS))],
            'rodada' => ['nullable', 'integer'],
        ]);
        $rodada = isset($dados['rodada']) ? MaterialRodada::find($dados['rodada']) : null;
        abort_if($rodada && ($rodada->user_id !== $request->user()->id || !$rodada->tem($questao->id)), 404);

        $acertou = $dados['resposta'] === $questao->gabarito;
        $caixaAntes = $questao->caixa;
        MaterialTentativa::create([
            'questao_id' => $questao->id,
            'user_id' => $request->user()->id,
            'resposta' => $dados['resposta'],
            'acertou' => $acertou,
            'certeza' => $dados['certeza'] ?? null,
            'rodada_id' => $rodada?->id,
        ]);
        $questao->registrarResposta($acertou, $dados['certeza'] ?? null);
        $rodada?->fecharSeCompleta();

        if (!$acertou) {
            foreach ($this->pontosDa($questao) as $p) {
                $p->update(['vezes_errado' => $p->vezes_errado + 1, 'ultimo_erro_em' => today()]);
            }
        }

        return response()->json($this->retorno($questao, $acertou, $this->textoCaixa($caixaAntes, $questao->fresh())));
    }

    /** O que a tela mostra depois de responder (também ao voltar a uma questão já respondida na rodada). */
    private function retorno(MaterialQuestao $questao, bool $acertou, ?string $caixa): array
    {
        $citacoes = app(Citacoes::class);

        return [
            'acertou' => $acertou,
            'gabarito' => $questao->gabarito,
            'comentario' => $questao->comentario,
            'comentario_html' => $questao->comentario_html,
            'comentario_fonte' => $questao->comentario_fonte,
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
     * "Começar" com um caderno do TEC: a última rodada dele (em andamento → continua; terminada → o
     * resultado) ou uma nova com as erradas do caderno. Sem rodada mas com as erradas já refeitas
     * depois do caderno (antes de existir a rodada), monta a rodada com essas respostas.
     */
    private function abrirCaderno(Request $request, Material $material, string $cadernoId, Collection $todas): RedirectResponse
    {
        $rodada = MaterialRodada::where('material_id', $material->id)->where('caderno_tec', $cadernoId)->latest('id')->first();
        if (!$rodada) {
            $caderno = $this->cadernosTec($todas)->firstWhere('id', $cadernoId);
            abort_if($caderno === null, 404);
            $doCaderno = $todas->filter(fn ($q) => collect($q->cadernos_tec ?? [])->contains('id', $cadernoId))->values();
            $erradas = $doCaderno->filter(fn ($q) => collect($q->cadernos_tec)->contains(fn ($c) => $c['id'] === $cadernoId && !empty($c['errou'])))->values();
            $rodada = MaterialRodada::create([
                'material_id' => $material->id,
                'user_id' => $request->user()->id,
                'caderno_tec' => $cadernoId,
                'titulo' => $caderno['titulo'],
                'questoes' => ($erradas->isNotEmpty() ? $erradas : $doCaderno)->pluck('id')->all(), // sem erradas: o caderno todo
            ]);
            $this->aproveitarRespostas($rodada, $erradas, $caderno['data']);
        }

        return redirect()->route($rodada->terminada_em ? 'concursos.material.rodada.resultado' : 'concursos.material.rodada', [$material, $rodada]);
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
    public function rodada(Request $request, Material $material, MaterialRodada $rodada): View
    {
        $this->daRodada($request, $material, $rodada);
        $qs = DesempenhoQuestoes::prepararUltima(MaterialQuestao::with(['secao', 'ponto', 'capitulo', 'tentativas'])->whereKey($rodada->questoes)->get())->keyBy('id');
        $respostas = $rodada->respostas();
        $fila = collect($rodada->questoes)->map(fn ($id) => $qs[$id] ?? null)->filter()
            ->map(function (MaterialQuestao $q) use ($respostas) {
                $tela = $this->paraTela($q);
                if ($t = $respostas[$q->id] ?? null) {
                    $tela['feita'] = ['letra' => $t->resposta, 'r' => $this->retorno($q, $t->acertou, null)];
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
                'resultado' => route('concursos.material.rodada.resultado', [$material, $rodada]),
            ],
        ]);
    }

    /** Como foi a rodada: placar, cada questão, as rodadas anteriores do caderno e refazer as erradas. */
    public function rodadaResultado(Request $request, Material $material, MaterialRodada $rodada): View
    {
        $this->daRodada($request, $material, $rodada);
        $qs = MaterialQuestao::with(['ponto', 'capitulo'])->whereKey($rodada->questoes)->get()->keyBy('id');
        $respostas = $rodada->respostas();
        $itens = collect($rodada->questoes)->map(fn ($id) => $qs[$id] ?? null)->filter()->values()
            ->map(fn (MaterialQuestao $q, int $n) => [
                'n' => $n + 1,
                'assunto' => $q->assuntoTec() ?? $q->ponto?->titulo ?? $q->capitulo?->titulo ?? '—',
                'resposta' => self::nomeOpcao($q, $respostas[$q->id]->resposta ?? null),
                'gabarito' => self::nomeOpcao($q, $q->gabarito),
                'acertou' => $respostas[$q->id]->acertou ?? null,
                'certeza' => isset($respostas[$q->id]) ? (MaterialQuestao::CERTEZAS[$respostas[$q->id]->certeza] ?? null) : null,
                'tec' => $q->id_externo ? 'https://www.tecconcursos.com.br/questoes/' . $q->id_externo : null,
            ]);
        $rodadas = MaterialRodada::where('material_id', $material->id)->where('caderno_tec', $rodada->caderno_tec)
            ->orderByDesc('id')->get()
            ->map(function (MaterialRodada $r) {
                $resp = $r->respostas();

                return ['id' => $r->id, 'quando' => $r->created_at, 'n' => count($r->questoes), 'feitas' => $resp->count(),
                    'certas' => $resp->where('acertou', true)->count(), 'terminada' => $r->terminada_em !== null];
            });

        return view('concursos.material.rodada', [
            'material' => $material,
            'rodada' => $rodada,
            'itens' => $itens,
            'certas' => $itens->where('acertou', true)->count(),
            'erradas' => $itens->where('acertou', false)->count(),
            'faltam' => $itens->whereNull('acertou')->count(),
            'rodadas' => $rodadas,
        ]);
    }

    /** Nova rodada do mesmo caderno: só as que errou nesta ou todas de novo. */
    public function rodadaRefazer(Request $request, Material $material, MaterialRodada $rodada): RedirectResponse
    {
        $this->daRodada($request, $material, $rodada);
        $quais = $request->validate(['quais' => ['required', Rule::in(['erradas', 'todas'])]])['quais'];
        $respostas = $rodada->respostas();
        $ids = $quais === 'todas' ? $rodada->questoes
            : array_values(array_filter($rodada->questoes, fn ($id) => isset($respostas[$id]) && !$respostas[$id]->acertou));
        if ($ids === []) {
            return back()->with('status', 'Você não errou nenhuma nesta rodada.');
        }
        $nova = MaterialRodada::create([
            'material_id' => $material->id,
            'user_id' => $request->user()->id,
            'caderno_tec' => $rodada->caderno_tec,
            'titulo' => $rodada->titulo,
            'questoes' => $ids,
        ]);

        return redirect()->route('concursos.material.rodada', [$material, $nova]);
    }

    private static function nomeOpcao(MaterialQuestao $q, ?string $x): ?string
    {
        return $q->tipo === 'CE' && $x !== null ? ($x === 'C' ? 'Certo' : 'Errado') : $x;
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

        return response()->json(['html' => $questao->comentario_html, 'fonte' => $questao->comentario_fonte]);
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
        $questao->forceFill(['comentario_html' => $html === '' ? null : $html, 'comentario_fonte' => $html === '' ? null : 'aluno'])->save();

        return response()->json(['html' => $questao->comentario_html, 'fonte' => $questao->comentario_fonte, 'original' => $questao->comentario]);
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
        $dados = $request->validate(['tracos' => ['present', 'array'], 'extra' => ['nullable', 'integer']]);
        $tracos = $documento->limparTinta($dados['tracos']);
        $extra = max(0, min(4000, (int) ($dados['extra'] ?? 0)));
        $questao->forceFill(['tinta' => $tracos || $extra ? ['tracos' => $tracos, 'extra' => $extra] : null])->save();

        return response()->json(['tinta' => $questao->tinta]);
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

            return response()->json($this->paraTela($questao->fresh(['secao', 'ponto', 'capitulo', 'tentativas'])));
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

        return response()->json($this->paraTela($questao->fresh(['secao', 'ponto', 'capitulo', 'tentativas'])));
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
                $out[$c['id']] ??= ['id' => $c['id'], 'nome' => $c['nome'], 'data' => $c['data'] ?? null, 'total' => 0, 'erradas' => 0];
                $out[$c['id']]['total']++;
                $out[$c['id']]['erradas'] += ! empty($c['errou']) ? 1 : 0; // errou naquele caderno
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
            ])->values();
    }

    /** "CESPE · 2024 · …" → banca (primeiro pedaço da origem). */
    private static function banca(MaterialQuestao $q): ?string
    {
        $b = trim(explode(' · ', (string) $q->origem)[0]);

        return $b !== '' && !preg_match('/^\d{4}$/', $b) ? $b : null;
    }

    private function paraTela(MaterialQuestao $q): array
    {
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
            'tinta' => $q->tinta,
            'tinta_url' => route('concursos.material.questoes.tinta', $q),
            'anexos' => route('concursos.material.anexos.store', $q->material_id),
            'caderno' => $q->secao?->titulo,
            'assunto' => $q->assuntoTec() ?? $q->ponto?->titulo ?? $q->capitulo?->titulo,
            'origem' => $q->origem,
            'tipo' => $q->tipo,
            'caixa' => $q->caixa >= 1 && $q->caixa <= 3 ? $q->caixa : null,
            'editar' => route('concursos.material.questoes.salvar', $q),
            'tec' => $q->id_externo ? 'https://www.tecconcursos.com.br/questoes/' . $q->id_externo : null,
            'editada' => $q->enunciado_html !== null,
            'enunciado' => $quebra($q->enunciado),
            'enunciado_html' => $q->enunciado_html, // limpo ao salvar (HtmlComentario)
            'alternativas' => $q->tipo === 'ME'
                ? array_map(fn ($a) => ['letra' => $a['letra'], 'texto' => $quebra($a['texto']), 'html' => $q->alternativas_html[$a['letra']] ?? null], $q->alternativas ?? [])
                : [['letra' => 'C', 'texto' => 'Certo'], ['letra' => 'E', 'texto' => 'Errado']],
            'antes' => $antes,
            'vezes' => $n = $q->tentativas->count(),
            'acertos' => $n ? $q->tentativas->where('acertou', true)->count() : 0,
        ];
    }
}
