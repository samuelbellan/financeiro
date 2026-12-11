<?php

namespace App\Http\Controllers\Concursos;

use App\Http\Controllers\Controller;
use App\Models\Concursos\GlossarioTermo;
use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialQuestao;
use App\Models\Concursos\MaterialTentativa;
use App\Models\Concursos\RevisaoGuiada;
use App\Services\Concursos\GlossarioGemini;
use App\Services\Concursos\RevisoesGuiadas;
use App\Services\GurujaMcpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Revisão guiada: a orientação de revisão de uma bateria (reforço da Guruja ou colada) passo a passo,
 * cada passo com a ferramenta dele — refazer os erros, achar no resumo, glossário, lado a lado.
 */
class RevisaoGuiadaController extends Controller
{
    public function index(Request $request, RevisoesGuiadas $servico): View
    {
        $userId = $request->user()->id;
        $servico->sincronizar($userId);
        $todas = RevisaoGuiada::with('material:id,titulo')->where('user_id', $userId)
            ->orderByRaw('concluida_em is not null')->orderByDesc('id')->get();

        return view('concursos.revisao_guiada.index', [
            'abertas' => $todas->whereNull('concluida_em')->values(),
            'concluidas' => $todas->whereNotNull('concluida_em')->values(),
            'materiais' => Material::where('user_id', $userId)->orderBy('titulo')->get(['id', 'titulo']),
        ]);
    }

    /** Lê a meta atual na Guruja agora (em vez de esperar o sync de hora em hora) e cria as revisões. */
    public function atualizar(Request $request, GurujaMcpService $guruja, RevisoesGuiadas $servico): RedirectResponse
    {
        $userId = $request->user()->id;
        try {
            $guruja->fetchCurrentMeta($userId);
        } catch (Throwable $e) {
            return back()->with('status', 'Não consegui ler a meta na Guruja agora (' . Str::limit($e->getMessage(), 120) . '). Mostrando a última leitura.');
        }
        $novas = $servico->sincronizar($userId);

        return back()->with('status', $novas ? "{$novas} " . ($novas === 1 ? 'revisão nova' : 'revisões novas') . ' da Guruja.' : 'Meta lida na Guruja: nenhuma revisão nova.');
    }

    /** Orientação colada à mão (sem Guruja), para qualquer matéria. */
    public function criar(Request $request, RevisoesGuiadas $servico): RedirectResponse
    {
        $userId = $request->user()->id;
        $d = $request->validate([
            'titulo' => ['required', 'string', 'max:300'],
            'material_id' => ['nullable', 'integer'],
            'caderno_tec' => ['nullable', 'string', 'max:20'],
            'instrucao' => ['required', 'string', 'max:20000'],
        ]);
        $material = isset($d['material_id']) ? Material::where('user_id', $userId)->find($d['material_id']) : null;
        $p = RevisaoGuiada::interpretar($d['instrucao']);
        if ($p['passos'] === []) {
            return back()->withInput()->with('status', 'Não achei passos na orientação: numere (1., 2., …) ou ponha um por linha.');
        }
        $rev = RevisaoGuiada::create([
            'user_id' => $userId,
            'material_id' => $material?->id,
            'caderno_tec' => $material ? ($d['caderno_tec'] ?? null ?: $servico->cadernoDo($material, $d['titulo'], null, null, $d['instrucao'])) : null,
            'titulo' => $d['titulo'],
            'instrucao' => nl2br(e($d['instrucao']), false),
            'passos' => $p['passos'],
            'feitos' => [],
        ]);

        return redirect()->route('concursos.revisao-guiada.show', $rev);
    }

    public function show(Request $request, RevisaoGuiada $revisao, RevisoesGuiadas $servico): View
    {
        $this->dono($request, $revisao);
        $p = RevisaoGuiada::interpretar($revisao->instrucao);
        ['erros' => $erros, 'refazer' => $refazer] = $servico->erros($revisao);
        $desde = $revisao->created_at;
        $itens = $erros->map(fn (MaterialQuestao $q) => $this->erro($q, $desde) + [
            'nota' => $revisao->notas[$q->id] ?? [],
            'nota_url' => route('concursos.revisao-guiada.nota', [$revisao, $q->id]),
        ])->values();
        $assuntos = $erros->map(fn ($q) => $q->assuntoTec())->filter()->unique()->values();
        $termos = $revisao->material_id
            ? GlossarioTermo::where('user_id', $request->user()->id)->where('material_id', $revisao->material_id)
                ->where(fn ($w) => $w->whereIn('assunto', $assuntos)->orWhereIn('questao_id', $erros->pluck('id')))
                ->orderBy('termo')->get()
            : collect();

        return view('concursos.revisao_guiada.show', [
            'rev' => $revisao,
            'antes' => $p['antes'],
            'depois' => $p['depois'],
            'passos' => collect($revisao->passos)->map(fn ($passo, $i) => $passo + ['i' => $i, 'feito' => $revisao->feito($i)]),
            'erros' => $itens,
            'assuntos' => $assuntos,
            'refazer' => [
                'n' => count($refazer),
                'extra' => count($refazer) - $erros->count(),
                'url' => $revisao->material_id && $revisao->caderno_tec ? route('concursos.material.revisar-erros', [$revisao->material_id, $revisao->caderno_tec]) : null,
                'refeitas' => $itens->whereNotNull('depois')->count(),
                'acertei' => $itens->where('depois', true)->count(),
            ],
            'termos' => $termos,
            'sugestoes' => $revisao->material_id ? self::sugestoesPendentes($revisao, GlossarioTermo::where('user_id', $request->user()->id)->where('material_id', $revisao->material_id)->get(['termo', 'sigla'])) : [],
            'assuntoPrincipal' => $erros->map(fn ($q) => $q->assuntoTec())->filter()->countBy()->sortDesc()->keys()->first(),
            'materiais' => Material::where('user_id', $request->user()->id)->orderBy('titulo')->get(['id', 'titulo']),
            'cadernos' => $revisao->material ? $servico->cadernosDa($revisao->material) : collect(),
        ]);
    }

    /** Matéria, caderno, esquema do "lado a lado", concluir/reabrir. */
    public function salvar(Request $request, RevisaoGuiada $revisao): RedirectResponse|JsonResponse
    {
        $this->dono($request, $revisao);
        $d = $request->validate([
            'material_id' => ['sometimes', 'nullable', 'integer'],
            'caderno_tec' => ['sometimes', 'nullable', 'string', 'max:20'],
            'esquema' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'concluida' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('material_id', $d)) {
            $m = $d['material_id'] ? Material::where('user_id', $request->user()->id)->find($d['material_id']) : null;
            if ($m?->id !== $revisao->material_id) {
                $revisao->caderno_tec = null;
            }
            $revisao->material_id = $m?->id;
        }
        if (array_key_exists('caderno_tec', $d)) {
            $revisao->caderno_tec = $d['caderno_tec'] ?: null;
        }
        if (array_key_exists('esquema', $d)) {
            $revisao->esquema = trim((string) $d['esquema']) ?: null;
        }
        if (array_key_exists('concluida', $d)) {
            $revisao->concluida_em = $d['concluida'] ? now() : null;
        }
        $revisao->save();

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }

    public function passo(Request $request, RevisaoGuiada $revisao, int $passo): JsonResponse
    {
        $this->dono($request, $revisao);
        abort_unless(isset($revisao->passos[$passo]), 404);
        $feitos = $revisao->feitos ?? [];
        $feitos[$passo] = $request->boolean('feito');
        $revisao->feitos = $feitos;
        $p = $revisao->progresso();
        if ($p['total'] && $p['feitos'] === $p['total'] && !$revisao->concluida_em) {
            $revisao->concluida_em = now();
        } elseif ($p['feitos'] < $p['total']) {
            $revisao->concluida_em = null;
        }
        $revisao->save();

        return response()->json($p + ['concluida' => $revisao->concluida_em !== null]);
    }

    /** Termos e siglas das questões erradas sugeridos pelo Gemini (o aluno escolhe quais guardar). */
    public function sugerirTermos(Request $request, RevisaoGuiada $revisao, RevisoesGuiadas $servico, GlossarioGemini $gemini): JsonResponse
    {
        $this->dono($request, $revisao);
        @set_time_limit(120); // o Gemini pode levar mais que os 30 s padrão do PHP
        ['erros' => $erros] = $servico->erros($revisao);
        if ($erros->isEmpty()) {
            return response()->json(['erro' => 'Escolha o caderno da bateria para eu saber quais questões você errou.'], 422);
        }
        $jaTem = GlossarioTermo::where('user_id', $request->user()->id)->where('material_id', $revisao->material_id)->get(['termo', 'sigla'])
            ->flatMap(fn ($t) => array_filter([$t->termo, $t->sigla]))->unique()->values()->all();
        $termos = $gemini->sugerir($erros, $jaTem);
        if ($termos === null) {
            return response()->json(['erro' => 'O Gemini não respondeu agora (cota ou falha). Tente de novo daqui a pouco.'], 503);
        }
        $revisao->forceFill(['sugestoes' => $termos, 'sugestoes_em' => now()])->save();

        return response()->json(['termos' => $termos]);
    }

    /** Anotação de uma questão errada da revisão: o que me pegou, eu achava, o correto (vazio apaga). */
    public function nota(Request $request, RevisaoGuiada $revisao, int $questao): JsonResponse
    {
        $this->dono($request, $revisao);
        abort_unless(MaterialQuestao::where('material_id', $revisao->material_id)->whereKey($questao)->exists(), 404);
        $d = $request->validate([
            'pegadinha' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'achava' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'verdade' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
        $notas = $revisao->notas ?? [];
        $atual = $notas[$questao] ?? [];
        foreach ($d as $campo => $texto) {
            $atual[$campo] = trim((string) $texto) ?: null;
        }
        $atual = array_filter($atual, fn ($v) => $v !== null);
        if ($atual) {
            $notas[$questao] = $atual;
        } else {
            unset($notas[$questao]);
        }
        $revisao->notas = $notas;
        $revisao->save();

        return response()->json(['nota' => $atual]);
    }

    /** Tira uma sugestão da lista guardada ("não preciso desta"). */
    public function descartarSugestao(Request $request, RevisaoGuiada $revisao): JsonResponse
    {
        $this->dono($request, $revisao);
        $termo = (string) $request->validate(['termo' => ['required', 'string', 'max:200']])['termo'];
        $revisao->sugestoes = array_values(array_filter($revisao->sugestoes ?? [], fn ($t) => ($t['termo'] ?? null) !== $termo));
        $revisao->save();

        return response()->json(['restam' => count($revisao->sugestoes)]);
    }

    /** As sugestões guardadas que ainda não estão no glossário (as já guardadas somem da lista). */
    private static function sugestoesPendentes(RevisaoGuiada $rev, $termosMateria): array
    {
        $ja = collect($termosMateria)->flatMap(fn ($t) => array_filter([$t->termo, $t->sigla]))->map(fn ($s) => mb_strtolower($s))->flip();

        return array_values(array_filter($rev->sugestoes ?? [], fn ($t) => !$ja->has(mb_strtolower((string) ($t['termo'] ?? '')))
            && !(!empty($t['sigla']) && $ja->has(mb_strtolower($t['sigla'])))));
    }

    public function apagar(Request $request, RevisaoGuiada $revisao): RedirectResponse
    {
        $this->dono($request, $revisao);
        $revisao->delete();

        return redirect()->route('concursos.revisao-guiada.index')->with('status', 'Revisão apagada.' . ($revisao->guruja_reforco_id ? ' (Ela volta se o reforço ainda estiver na meta da Guruja.)' : ''));
    }

    private function dono(Request $request, RevisaoGuiada $r): void
    {
        abort_unless($r->user_id === $request->user()->id, 404);
    }

    /** Uma questão errada para a tela: onde está no resumo, por que errei, e como foi ao refazer depois. */
    private function erro(MaterialQuestao $q, $desde): array
    {
        $ts = $q->tentativas->sortBy('id');
        $errada = $ts->where('acertou', false)->last();
        $depois = $ts->filter(fn ($t) => $t->created_at->gte($desde))->last(); // refeita desde que a revisão começou

        return [
            'id' => $q->id,
            'enunciado' => Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags((string) $q->enunciado))), 280),
            'assunto' => $q->assuntoTec(),
            'capitulo' => $q->capitulo ? ['titulo' => $q->capitulo->titulo, 'url' => route('concursos.material.capitulo', [$q->material_id, $q->capitulo_id])] : null,
            'ponto' => $q->ponto?->titulo,
            'motivo' => $errada?->motivo_erro ? (MaterialTentativa::MOTIVOS[$errada->motivo_erro][0] ?? $errada->motivo_erro) : null,
            'confusao' => $errada?->motivo_erro === 'confusao',
            'tempo' => $errada?->tempo_seg,
            'certeza' => $errada?->certeza,
            'questao' => route('concursos.material.refazer', [$q->material_id, 'ids' => $q->id, 'situacao' => 'todas', 'iniciar' => 1]),
            'tentativa' => $errada?->id,
            'achava' => $errada?->confusao_achava,
            'verdade' => $errada?->confusao_verdade,
            'conf_url' => $errada && \Illuminate\Support\Facades\Route::has('concursos.confusoes.salvar') ? route('concursos.confusoes.salvar', $errada) : null,
            'depois' => $depois ? (bool) $depois->acertou : null,
        ];
    }
}
