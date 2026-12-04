<?php

namespace App\Http\Controllers\Concursos;

use App\Http\Controllers\Controller;
use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialQuestao;
use App\Models\Concursos\Midia;
use App\Services\Concursos\EdicaoAudio;
use App\Services\Concursos\RaciocinioGemini;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Biblioteca de áudios e vídeos de estudo. Arquivos chegam em partes de até 8 MB (o PHP aceita 64 MB
 * por pedido e um vídeo passa disso), são juntados no disco local e servidos com Range, para o
 * player poder pular para qualquer ponto. Cada mídia pode apontar para matéria, capítulo e questão.
 */
class MidiasController extends Controller
{
    private const PARTE_KB = 10240;     // folga sobre os 8 MB que o navegador manda

    private const MAX_PARTES = 400;     // ~3,2 GB

    public function audios(Request $request): View
    {
        return $this->biblioteca($request, 'audio');
    }

    public function videos(Request $request): View
    {
        return $this->biblioteca($request, 'video');
    }

    private function biblioteca(Request $request, string $tipo): View
    {
        $uid = $request->user()->id;
        $f = $request->validate([
            'material' => ['nullable', 'integer'],
            'capitulo' => ['nullable', 'integer'],
            'questao' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'pendentes' => ['nullable', 'boolean'],
        ]);

        $midias = Midia::with(['material:id,titulo,slug', 'capitulo:id,titulo,material_id', 'questao:id,id_externo,material_id'])
            ->where('user_id', $uid)->where('tipo', $tipo)
            ->when($f['material'] ?? null, fn ($q, $id) => $q->where('material_id', $id))
            ->when($f['capitulo'] ?? null, fn ($q, $id) => $q->where('capitulo_id', $id))
            ->when($f['questao'] ?? null, fn ($q, $id) => $q->where('questao_id', $id))
            ->when($f['q'] ?? null, fn ($q, $txt) => $q->where(fn ($w) => $w
                ->whereRaw('LOWER(titulo) LIKE ?', ['%' . mb_strtolower($txt) . '%'])
                ->orWhereRaw('LOWER(descricao) LIKE ?', ['%' . mb_strtolower($txt) . '%'])))
            ->when($request->boolean('pendentes'), fn ($q) => $q->where('concluida', false))
            ->latest('id')->get();

        $materiais = Material::where('user_id', $uid)->orderBy('titulo')->get(['id', 'titulo', 'slug']);

        return view('concursos.midias.index', [
            'tipo' => $tipo,
            'midias' => $midias,
            'itens' => $midias->map(fn (Midia $m) => $this->json($m))->values(),
            'materiais' => $materiais->map(fn (Material $m) => ['id' => $m->id, 'titulo' => $m->titulo, 'cor' => $m->cor()])->values(),
            'filtros' => $f,
            'capituloFiltro' => isset($f['capitulo']) ? MaterialCapitulo::whereIn('material_id', $materiais->pluck('id'))->find($f['capitulo']) : null,
            'totais' => Midia::where('user_id', $uid)->selectRaw('tipo, count(*) as n')->groupBy('tipo')->pluck('n', 'tipo'),
        ]);
    }

    /** Capítulos e questões de uma matéria, para os seletores de vínculo. */
    public function vinculos(Request $request): JsonResponse
    {
        $material = $this->materialDoAluno($request, (int) $request->query('material'));
        abort_unless($material, 404);

        $capitulos = MaterialCapitulo::where('material_id', $material->id)->orderBy('ordem')->orderBy('id')
            ->get(['id', 'titulo', 'parent_id']);
        $questoes = MaterialQuestao::where('material_id', $material->id)->orderBy('ordem')->orderBy('id')
            ->get(['id', 'id_externo', 'capitulo_id', 'enunciado']);

        return response()->json([
            'capitulos' => $capitulos->map(fn ($c) => ['id' => $c->id, 'titulo' => $c->titulo, 'sub' => (bool) $c->parent_id]),
            'questoes' => $questoes->map(fn ($q) => [
                'id' => $q->id,
                'capitulo_id' => $q->capitulo_id,
                'rotulo' => $this->rotuloQuestao($q),
            ]),
        ]);
    }

    /** Uma parte do arquivo (o navegador fatia em 8 MB). */
    public function parte(Request $request): JsonResponse
    {
        $d = $request->validate([
            'upload_id' => ['required', 'uuid'],
            'indice' => ['required', 'integer', 'min:0', 'max:' . (self::MAX_PARTES - 1)],
            'arquivo' => ['required', 'file', 'max:' . self::PARTE_KB],
        ]);
        $request->file('arquivo')->storeAs($this->pastaPartes($request, $d['upload_id']), sprintf('%05d', $d['indice']), 'local');

        return response()->json(['ok' => true]);
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate([
            'tipo' => ['required', Rule::in(['audio', 'video'])],
            'origem' => ['required', Rule::in(['gravacao', 'arquivo', 'link'])],
            'titulo' => ['required', 'string', 'max:200'],
            'descricao' => ['nullable', 'string', 'max:5000'],
            'upload_id' => ['required_unless:origem,link', 'nullable', 'uuid'],
            'partes' => ['required_unless:origem,link', 'nullable', 'integer', 'min:1', 'max:' . self::MAX_PARTES],
            'nome' => ['nullable', 'string', 'max:200'],
            'url' => ['required_if:origem,link', 'nullable', 'url:http,https', 'max:500'],
            'duracao_seg' => ['nullable', 'integer', 'min:0', 'max:86400'],
        ] + $this->regrasVinculo());
        $vinculo = $this->vinculo($request, $d);
        $uid = $request->user()->id;

        $arquivo = [];
        if ($d['origem'] !== 'link') {
            $arquivo = $this->juntarPartes($request, $d['upload_id'], (int) $d['partes'], (string) ($d['nome'] ?? ''), $d['tipo']);
            if ($d['origem'] === 'gravacao') {
                $arquivo['tamanho'] = $this->remontar($arquivo['caminho']) ?? $arquivo['tamanho'];
            }
        }

        $midia = Midia::create([
            'user_id' => $uid,
            'tipo' => $d['tipo'],
            'origem' => $d['origem'],
            'titulo' => $d['titulo'],
            'descricao' => $d['descricao'] ?? null,
            'url' => $d['origem'] === 'link' ? $d['url'] : null,
            'duracao_seg' => $d['duracao_seg'] ?? null,
        ] + $arquivo + $vinculo);

        return response()->json(['midia' => $this->json($midia->load(['material', 'capitulo', 'questao']))], 201);
    }

    public function update(Request $request, Midia $midia): JsonResponse
    {
        $this->doAluno($request, $midia);
        $d = $request->validate([
            'titulo' => ['required', 'string', 'max:200'],
            'descricao' => ['nullable', 'string', 'max:5000'],
        ] + $this->regrasVinculo());
        $midia->update(['titulo' => $d['titulo'], 'descricao' => $d['descricao'] ?? null] + $this->vinculo($request, $d));

        return response()->json(['midia' => $this->json($midia->load(['material', 'capitulo', 'questao']))]);
    }

    /** Onde parou (o player manda a cada poucos segundos e ao pausar). */
    public function progresso(Request $request, Midia $midia): JsonResponse
    {
        $this->doAluno($request, $midia);
        $d = $request->validate([
            'posicao' => ['required', 'integer', 'min:0', 'max:86400'],
            'duracao' => ['nullable', 'integer', 'min:1', 'max:86400'],
            'concluida' => ['nullable', 'boolean'],
            'iniciou' => ['nullable', 'boolean'],
        ]);
        $midia->posicao_seg = $d['posicao'];
        if (($d['duracao'] ?? null) && !$midia->duracao_seg) {
            $midia->duracao_seg = $d['duracao'];
        }
        if (array_key_exists('concluida', $d) && $d['concluida'] !== null) {
            $midia->concluida = (bool) $d['concluida'];
            if ($midia->concluida) {
                $midia->posicao_seg = 0;
            }
        }
        if ($request->boolean('iniciou')) {
            $midia->vezes++;
            $midia->ouvida_em = now();
        }
        $midia->save();

        return response()->json(['ok' => true]);
    }

    /**
     * Grava mais numa mídia que já existe: o trecho novo (enviado em partes) entra no fim ou na
     * posição pedida, e o arquivo é trocado pelo resultado. Guarda onde o trecho ficou, para a
     * verificação poder ouvir só ele.
     */
    public function trecho(Request $request, Midia $midia, EdicaoAudio $edicao): JsonResponse
    {
        $this->doAluno($request, $midia);
        abort_unless($midia->tipo === 'audio' && $midia->caminho, 422, 'Só dá para gravar mais em áudio guardado no app.');
        $d = $request->validate([
            'upload_id' => ['required', 'uuid'],
            'partes' => ['required', 'integer', 'min:1', 'max:' . self::MAX_PARTES],
            'nome' => ['nullable', 'string', 'max:200'],
            'posicao' => ['nullable', 'numeric', 'min:0', 'max:86400'],
            'duracao_seg' => ['nullable', 'integer', 'min:0', 'max:86400'],
        ]);

        $disco = Storage::disk('local');
        abort_unless($disco->exists($midia->caminho), 404);
        @set_time_limit(900);
        $novo = $this->juntarPartes($request, $d['upload_id'], (int) $d['partes'], (string) ($d['nome'] ?? ''), 'audio');
        $original = $disco->path($midia->caminho);
        $durOriginal = $edicao->duracao($original) ?? (float) ($midia->duracao_seg ?? 0);
        $posicao = isset($d['posicao']) ? ($durOriginal > 0 ? min((float) $d['posicao'], $durOriginal) : (float) $d['posicao']) : null;
        if ($posicao !== null && $durOriginal > 0 && $posicao >= $durOriginal - 0.5) {
            $posicao = null; // no finzinho é o mesmo que no fim
        }

        $ext = in_array(strtolower(pathinfo($midia->caminho, PATHINFO_EXTENSION)), ['m4a', 'mp4', 'aac'], true) ? 'm4a' : 'webm';
        $destino = 'concursos/midias/' . $request->user()->id . '/' . Str::uuid() . '.' . $ext;
        $ok = $edicao->juntar($original, $disco->path($novo['caminho']), $posicao, $disco->path($destino));
        $durTrecho = $edicao->duracao($disco->path($novo['caminho'])) ?: (float) ($d['duracao_seg'] ?? 0);
        $disco->delete($novo['caminho']);
        if (!$ok) {
            $disco->delete($destino);
            abort(422, 'Não deu para juntar o trecho ao áudio (o ffmpeg falhou). A gravação original ficou como estava.');
        }

        $disco->delete($midia->caminho);
        $durTotal = $edicao->duracao($disco->path($destino));
        $midia->forceFill([
            'caminho' => $destino,
            'mime' => $ext === 'm4a' ? 'audio/mp4' : 'audio/webm',
            'tamanho' => (int) $disco->size($destino),
            'duracao_seg' => $durTotal ? (int) round($durTotal) : (int) round($durOriginal + $durTrecho),
            'trecho_ini_seg' => (int) floor($posicao ?? $durOriginal),
            'trecho_seg' => max(1, (int) round($durTrecho)),
            'trecho_em' => now(),
            'concluida' => false,
        ])->save();

        return response()->json(['midia' => $this->json($midia->load(['material', 'capitulo', 'questao']))]);
    }

    /** O Gemini ouve a gravação (inteira ou só o último trecho) e corrige o raciocínio. */
    public function verificar(Request $request, Midia $midia, RaciocinioGemini $gemini): JsonResponse
    {
        $this->doAluno($request, $midia);
        $d = $request->validate(['escopo' => ['required', Rule::in(['tudo', 'trecho'])]]);
        abort_if($d['escopo'] === 'trecho' && !$midia->trecho_seg, 422, 'Esta gravação não tem trecho acrescentado.');

        @set_time_limit(180);
        $r = $gemini->verificar($midia->loadMissing(['material', 'capitulo', 'questao']), $d['escopo']);
        abort_unless($r['ok'], 422, $r['erro'] ?? 'Não deu para verificar.');
        $midia->forceFill(['verificacao' => $r['texto'], 'verificacao_escopo' => $d['escopo'], 'verificada_em' => now()])->save();

        return response()->json(['midia' => $this->json($midia)]);
    }

    public function arquivo(Request $request, Midia $midia): BinaryFileResponse
    {
        $this->doAluno($request, $midia);
        $disco = Storage::disk('local');
        abort_unless($midia->caminho && $disco->exists($midia->caminho), 404);

        // BinaryFileResponse responde Range (206): o player pula no tempo sem baixar tudo.
        return response()->file($disco->path($midia->caminho), [
            'Content-Type' => $midia->mime ?: 'application/octet-stream',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, Midia $midia): JsonResponse
    {
        $this->doAluno($request, $midia);
        if ($midia->caminho) {
            Storage::disk('local')->delete($midia->caminho);
        }
        $midia->delete();

        return response()->json(['ok' => true]);
    }

    /** @return array<string, mixed> */
    private function json(Midia $m): array
    {
        $yt = $m->youtubeId();

        return [
            'id' => $m->id,
            'tipo' => $m->tipo,
            'origem' => $m->origem,
            'titulo' => $m->titulo,
            'descricao' => $m->descricao,
            // ?v= muda quando o arquivo é trocado (gravar mais): o navegador guarda o antigo por um dia.
            'src' => $m->caminho ? route('concursos.midias.arquivo', $m, false) . '?v=' . substr(md5($m->caminho), 0, 8) : ($yt ? null : $m->url),
            'youtube' => $yt,
            'url' => $m->url,
            'mime' => $m->mime,
            'tamanho' => $m->tamanho,
            'duracao' => $m->duracao_seg,
            'posicao' => $m->posicao_seg,
            'concluida' => $m->concluida,
            'vezes' => $m->vezes,
            'criada' => $m->created_at?->format('d/m/Y'),
            'editavel' => $m->tipo === 'audio' && (bool) $m->caminho,
            'trecho' => $m->trecho_seg ? ['ini' => $m->trecho_ini_seg, 'dur' => $m->trecho_seg] : null,
            'verificacao' => $m->verificacao ? [
                'html' => RaciocinioGemini::html($m->verificacao, $m->verificacao_escopo === 'trecho' ? (int) $m->trecho_ini_seg : 0),
                'escopo' => $m->verificacao_escopo,
                'em' => $m->verificada_em?->format('d/m/Y H:i'),
                'antiga' => $m->trecho_em && $m->verificada_em && $m->verificada_em->lt($m->trecho_em),
            ] : null,
            'material_id' => $m->material_id,
            'capitulo_id' => $m->capitulo_id,
            'questao_id' => $m->questao_id,
            'material' => $m->material ? ['titulo' => $m->material->titulo, 'cor' => $m->material->cor(),
                'url' => route('concursos.material.show', $m->material, false)] : null,
            'capitulo' => $m->capitulo ? ['titulo' => $m->capitulo->titulo,
                'url' => route('concursos.material.capitulo', [$m->capitulo->material_id, $m->capitulo->id], false)] : null,
            'questao' => $m->questao ? ['rotulo' => $m->questao->id_externo ? 'Questão TEC ' . $m->questao->id_externo : 'Questão #' . $m->questao->id,
                'url' => route('concursos.material.refazer', $m->questao->material_id, false) . '?' . http_build_query(['ids' => $m->questao->id, 'situacao' => 'todas', 'iniciar' => 1])] : null,
        ];
    }

    private function rotuloQuestao(MaterialQuestao $q): string
    {
        $texto = trim(preg_replace('/\s+/', ' ', strip_tags((string) $q->enunciado)));

        return ($q->id_externo ? 'TEC ' . $q->id_externo : '#' . $q->id) . ' · ' . Str::limit($texto, 70);
    }

    /** @return array<string, list<string>> */
    private function regrasVinculo(): array
    {
        return [
            'material_id' => ['nullable', 'integer'],
            'capitulo_id' => ['nullable', 'integer'],
            'questao_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * Confere que matéria, capítulo e questão são do aluno e combinam entre si.
     *
     * @return array{material_id: ?int, capitulo_id: ?int, questao_id: ?int}
     */
    private function vinculo(Request $request, array $d): array
    {
        $material = ($d['material_id'] ?? null) ? $this->materialDoAluno($request, (int) $d['material_id']) : null;
        abort_if(($d['material_id'] ?? null) && !$material, 422, 'Matéria inválida.');

        $capitulo = null;
        $questao = null;
        if ($material) {
            $capitulo = ($d['capitulo_id'] ?? null) ? MaterialCapitulo::where('material_id', $material->id)->find($d['capitulo_id']) : null;
            $questao = ($d['questao_id'] ?? null) ? MaterialQuestao::where('material_id', $material->id)->find($d['questao_id']) : null;
            abort_if(($d['capitulo_id'] ?? null) && !$capitulo, 422, 'Capítulo inválido.');
            abort_if(($d['questao_id'] ?? null) && !$questao, 422, 'Questão inválida.');
        }

        return ['material_id' => $material?->id, 'capitulo_id' => $capitulo?->id, 'questao_id' => $questao?->id];
    }

    private function materialDoAluno(Request $request, int $id): ?Material
    {
        return $id ? Material::where('user_id', $request->user()->id)->find($id) : null;
    }

    private function pastaPartes(Request $request, string $uploadId): string
    {
        return 'concursos/midias/tmp/' . $request->user()->id . '/' . strtolower($uploadId);
    }

    /** @return array{caminho: string, mime: string, tamanho: int} */
    private function juntarPartes(Request $request, string $uploadId, int $partes, string $nome, string $tipo): array
    {
        $disco = Storage::disk('local');
        $pasta = $this->pastaPartes($request, $uploadId);
        for ($i = 0; $i < $partes; $i++) {
            abort_unless($disco->exists($pasta . '/' . sprintf('%05d', $i)), 422, 'O envio ficou incompleto. Tente de novo.');
        }

        $ext = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
        $ext = preg_match('/^[a-z0-9]{2,5}$/', $ext) ? $ext : ($tipo === 'audio' ? 'webm' : 'mp4');
        $destino = 'concursos/midias/' . $request->user()->id . '/' . Str::uuid() . '.' . $ext;
        $disco->makeDirectory(dirname($destino));

        $saida = fopen($disco->path($destino), 'wb');
        for ($i = 0; $i < $partes; $i++) {
            $entrada = fopen($disco->path($pasta . '/' . sprintf('%05d', $i)), 'rb');
            stream_copy_to_stream($entrada, $saida);
            fclose($entrada);
        }
        fclose($saida);
        $disco->deleteDirectory($pasta);

        // Gravação do navegador sai em webm/mp4, que o finfo chama de vídeo mesmo só com som: os dois valem.
        $mime = (string) File::mimeType($disco->path($destino));
        if (!str_starts_with($mime, 'audio/') && !str_starts_with($mime, 'video/')) {
            $disco->delete($destino);
            abort(422, 'O arquivo não é de áudio nem de vídeo.');
        }

        return ['caminho' => $destino, 'mime' => $mime, 'tamanho' => (int) $disco->size($destino)];
    }

    /**
     * O MediaRecorder grava sem índice de tempo (webm sem Cues): o navegador não consegue pular nem
     * retomar do meio. O ffmpeg copia as faixas para um arquivo novo, já indexado. Sem ffmpeg, fica
     * o original. Devolve o tamanho novo.
     */
    private function remontar(string $caminho): ?int
    {
        if (!config('concursos.midias.remontar')) {
            return null;
        }
        $abs = Storage::disk('local')->path($caminho);
        $tmp = preg_replace('/(\.[a-z0-9]+)$/', '.remontado$1', $abs);
        try {
            $mp4 = in_array(strtolower(pathinfo($abs, PATHINFO_EXTENSION)), ['mp4', 'm4a'], true);
            $p = Process::timeout(300)->run(array_merge([config('concursos.midias.ffmpeg'), '-v', 'error', '-y', '-i', $abs,
                '-map', '0', '-c', 'copy'], $mp4 ? ['-movflags', '+faststart'] : [], [$tmp]));
        } catch (\Throwable) {
            return null;
        }
        if (!$p->successful() || !is_file($tmp) || filesize($tmp) === 0) {
            @unlink($tmp);

            return null;
        }
        rename($tmp, $abs);
        clearstatcache(true, $abs);

        return (int) filesize($abs);
    }

    private function doAluno(Request $request, Midia $midia): void
    {
        abort_unless($midia->user_id === $request->user()->id, 404);
    }
}
