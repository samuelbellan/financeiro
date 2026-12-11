<?php

namespace App\Http\Controllers\Concursos;

use App\Http\Controllers\Controller;
use App\Models\Concursos\GlossarioTermo;
use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialQuestao;
use App\Services\Concursos\GlossarioCartoes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Glossário da matéria: termos técnicos e siglas que eu ainda não conhecia, com a definição e para que
 * servem. Nasce na revisão dos erros (botão "📖 Glossário" na questão) e se consulta por letra ou assunto.
 */
class GlossarioController extends Controller
{
    public function index(Request $request, Material $material): View
    {
        $this->dono($request, $material);
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'assunto' => ['nullable', 'string', 'max:500'],
        ]);
        $todos = GlossarioTermo::where('material_id', $material->id)->where('user_id', $request->user()->id)->get();
        $q = mb_strtolower(trim($f['q'] ?? ''));
        $termos = $todos
            ->when($f['assunto'] ?? null, fn ($c, $a) => $c->where('assunto', $a))
            ->when($q !== '', fn ($c) => $c->filter(fn (GlossarioTermo $t) => str_contains(
                mb_strtolower($t->termo . ' ' . $t->sigla . ' ' . $t->definicao . ' ' . $t->serve_para),
                $q,
            )))
            ->sortBy(fn (GlossarioTermo $t) => mb_strtolower(\Illuminate\Support\Str::ascii($t->sigla ?: $t->termo)))
            ->values();

        return view('concursos.glossario.index', [
            'material' => $material,
            'f' => $f,
            'total' => $todos->count(),
            'porLetra' => $termos->groupBy(fn (GlossarioTermo $t) => $t->letra()),
            'assuntos' => $todos->whereNotNull('assunto')->countBy('assunto')->sortKeys(),
            'assuntosMateria' => MaterialQuestao::where('material_id', $material->id)->get(['assunto', 'comentario'])
                ->map(fn ($x) => $x->assuntoTec())->filter()->unique()->sort()->values(),
        ]);
    }

    /** Para a janelinha na questão: os termos ligados a ela e os outros do mesmo assunto. */
    public function daQuestao(Request $request, MaterialQuestao $questao): JsonResponse
    {
        $this->dono($request, $questao->material);
        $assunto = $questao->assuntoTec();
        $termos = GlossarioTermo::where('material_id', $questao->material_id)->where('user_id', $request->user()->id)
            ->where(fn ($w) => $w->where('questao_id', $questao->id)->when($assunto, fn ($w) => $w->orWhere('assunto', $assunto)))
            ->get()
            ->sortBy(fn (GlossarioTermo $t) => [$t->questao_id === $questao->id ? 0 : 1, mb_strtolower($t->sigla ?: $t->termo)])
            ->values();

        // Revisão guiada aberta de algum caderno desta questão (atalho na barra da questão).
        $doCaderno = \App\Models\Concursos\RevisaoGuiada::porCaderno($questao->material_id);
        $rev = collect($questao->cadernos_tec ?? [])->map(fn ($c) => $doCaderno[(string) ($c['id'] ?? '')] ?? null)
            ->filter(fn ($r) => $r && !$r->concluida_em)->first();

        return response()->json([
            'revisao' => $rev ? ['titulo' => $rev->titulo, 'url' => route('concursos.revisao-guiada.show', $rev), 'progresso' => $rev->progresso()] : null,
            'assunto' => $assunto,
            'criar' => route('concursos.glossario.criar', $questao->material_id),
            'pagina' => route('concursos.glossario.index', [$questao->material_id, 'assunto' => $assunto]),
            'termos' => $termos->map(fn (GlossarioTermo $t) => $t->paraJson() + ['desta' => $t->questao_id === $questao->id])->all(),
        ]);
    }

    public function criar(Request $request, Material $material, GlossarioCartoes $cartoes): JsonResponse
    {
        $this->dono($request, $material);
        $dados = $this->validar($request);
        $questao = isset($dados['questao_id'])
            ? MaterialQuestao::where('material_id', $material->id)->find($dados['questao_id'])
            : null;
        $termo = GlossarioTermo::create([...$dados,
            'user_id' => $request->user()->id,
            'material_id' => $material->id,
            'questao_id' => $questao?->id,
            'assunto' => $dados['assunto'] ?? $questao?->assuntoTec(),
        ]);
        $cartoes->sincronizar($termo);

        return response()->json(['termo' => $termo->paraJson()], 201);
    }

    public function salvar(Request $request, Material $material, GlossarioTermo $termo, GlossarioCartoes $cartoes): JsonResponse
    {
        $this->doTermo($request, $material, $termo);
        $termo->update($this->validar($request, false));
        $cartoes->sincronizar($termo);

        return response()->json(['termo' => $termo->paraJson()]);
    }

    public function apagar(Request $request, Material $material, GlossarioTermo $termo, GlossarioCartoes $cartoes): JsonResponse
    {
        $this->doTermo($request, $material, $termo);
        $cartoes->remover($termo->id);
        $termo->delete();

        return response()->json(['ok' => true]);
    }

    /** Termo ou sigla (um dos dois); sem termo, a sigla faz as vezes dele. */
    private function validar(Request $request, bool $novo = true): array
    {
        $d = $request->validate([
            'termo' => ['nullable', 'string', 'max:200', 'required_without:sigla'],
            'sigla' => ['nullable', 'string', 'max:60'],
            'definicao' => ['nullable', 'string', 'max:5000'],
            'serve_para' => ['nullable', 'string', 'max:5000'],
            'assunto' => ['nullable', 'string', 'max:500'],
            'questao_id' => ['nullable', 'integer'],
        ]);
        $limpo = fn ($v) => ($v = trim((string) $v)) === '' ? null : $v;
        $out = [
            'termo' => $limpo($d['termo'] ?? null) ?? $limpo($d['sigla'] ?? null),
            'sigla' => $limpo($d['sigla'] ?? null),
            'definicao' => $limpo($d['definicao'] ?? null),
            'serve_para' => $limpo($d['serve_para'] ?? null),
        ];
        if ($request->has('assunto')) {
            $out['assunto'] = $limpo($d['assunto']);
        }
        if ($novo && isset($d['questao_id'])) {
            $out['questao_id'] = (int) $d['questao_id'];
        }

        return $out;
    }

    private function dono(Request $request, ?Material $material): void
    {
        abort_unless($material && $material->user_id === $request->user()->id, 404);
    }

    private function doTermo(Request $request, Material $material, GlossarioTermo $termo): void
    {
        $this->dono($request, $material);
        abort_unless($termo->material_id === $material->id && $termo->user_id === $request->user()->id, 404);
    }
}
