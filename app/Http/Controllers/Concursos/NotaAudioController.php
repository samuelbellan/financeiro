<?php

namespace App\Http\Controllers\Concursos;

use App\Http\Controllers\Controller;
use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialQuestao;
use App\Models\Concursos\NotaAudio;
use App\Services\Concursos\RaciocinioGemini;
use App\Services\Concursos\TranscricaoGemini;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Nota falada: o modal da nota (nota-ponto.js) grava com o MediaRecorder e manda o áudio aqui; o
 * servidor guarda, indexa com o ffmpeg (para o player poder pular) e transcreve com o Gemini. A nota
 * guarda só { id, dur, txt }; quem pode ouvir é o dono do áudio.
 */
class NotaAudioController extends Controller
{
    private const MAX_KB = 40960; // ~40 min de opus a 64 kbps

    public const PICO_MUDO_DB = -50.0; // pico abaixo disso: a gravação veio muda

    public function store(Request $request, TranscricaoGemini $gemini): JsonResponse
    {
        set_time_limit(180); // o Gemini pode levar ~1 min (com 429 nos primeiros modelos); 30 s matava o pedido no meio
        $d = $request->validate([
            'arquivo' => ['required', 'file', 'max:' . self::MAX_KB],
            'duracao' => ['nullable', 'integer', 'min:0', 'max:7200'],
        ]);
        $f = $request->file('arquivo');
        $mime = (string) ($f->getMimeType() ?: $f->getClientMimeType());
        abort_unless(str_starts_with($mime, 'audio/') || str_starts_with($mime, 'video/'), 422, 'Isso não é um áudio.');
        $ext = match (true) {
            str_contains($mime, 'mp4'), str_contains($mime, 'm4a') => 'm4a',
            str_contains($mime, 'ogg') => 'ogg',
            str_contains($mime, 'mpeg') => 'mp3',
            str_contains($mime, 'wav') => 'wav',
            default => 'webm',
        };
        $uid = $request->user()->id;
        $caminho = $f->storeAs("concursos/notas-audio/{$uid}", Str::uuid() . ".{$ext}", 'local');
        $abs = Storage::disk('local')->path($caminho);
        $this->remontar($abs, $ext);

        // Microfone mudo: não guarda nem manda ao Gemini (ele inventa texto para o silêncio).
        if (($pico = $gemini->picoDb($abs)) !== null && $pico < self::PICO_MUDO_DB) {
            Storage::disk('local')->delete($caminho);
            abort(422, 'A gravação chegou muda (o microfone não mandou som). Com fone Bluetooth isso é comum: escolha outro microfone ou desconecte o fone e grave de novo.');
        }

        $audio = NotaAudio::create([
            'user_id' => $uid,
            'caminho' => $caminho,
            'mime' => str_starts_with($mime, 'video/') ? 'audio/' . $ext : $mime,
            'tamanho' => (int) filesize($abs),
            'duracao_seg' => $d['duracao'] ?? null,
            'transcricao' => $gemini->transcrever($abs, $mime),
        ]);

        return response()->json($this->json($audio), 201);
    }

    /** Tenta de novo quando o Gemini falhou na hora de gravar. */
    public function transcrever(Request $request, NotaAudio $audio, TranscricaoGemini $gemini): JsonResponse
    {
        $this->doAluno($request, $audio);
        set_time_limit(180);
        $txt = $gemini->transcrever(Storage::disk('local')->path($audio->caminho), $audio->mime);
        abort_if($txt === null, 503, 'O Gemini não respondeu. Tente de novo daqui a pouco.');
        $audio->update(['transcricao' => $txt]);

        return response()->json($this->json($audio));
    }

    /**
     * O Gemini corrige o raciocínio da nota falada pela transcrição. O lugar da nota dá o contexto:
     * questão e/ou capítulo do aluno (conferidos aqui) e o texto em volta (lei, parágrafo, trecho).
     * A correção fica guardada; mesma transcrição e mesmo contexto devolvem a guardada (refazer=1 pede outra).
     */
    public function verificar(Request $request, NotaAudio $audio, RaciocinioGemini $gemini): JsonResponse
    {
        $this->doAluno($request, $audio);
        $d = $request->validate([
            'questao_id' => ['nullable', 'integer'],
            'capitulo_id' => ['nullable', 'integer'],
            'trecho' => ['nullable', 'string', 'max:20000'],
            'onde' => ['nullable', 'string', 'max:300'],
            'refazer' => ['nullable', 'boolean'],
        ]);
        $txt = trim((string) $audio->transcricao);
        abort_if($txt === '', 422, 'Este áudio ainda não tem transcrição para verificar.');

        $materiais = Material::where('user_id', $request->user()->id)->pluck('id');
        $questao = ($d['questao_id'] ?? null) ? MaterialQuestao::whereIn('material_id', $materiais)->find($d['questao_id']) : null;
        $capitulo = ($d['capitulo_id'] ?? null) ? MaterialCapitulo::whereIn('material_id', $materiais)->find($d['capitulo_id']) : null;
        $trecho = isset($d['trecho']) ? trim($d['trecho']) : null;
        $onde = isset($d['onde']) ? trim($d['onde']) : null;

        $chave = sha1(json_encode([$txt, $questao?->id, $capitulo?->id, $trecho, $onde]));
        if ($audio->verificacao && $audio->verificacao_chave === $chave && !$request->boolean('refazer')) {
            return response()->json($this->jsonVerificacao($audio));
        }

        set_time_limit(180);
        $r = $gemini->verificarNota($txt, $questao, $capitulo, $trecho, $onde);
        abort_unless($r['ok'], 503, $r['erro'] ?? 'Não deu para verificar.');
        $audio->update(['verificacao' => $r['texto'], 'verificacao_chave' => $chave, 'verificada_em' => now()]);

        return response()->json($this->jsonVerificacao($audio));
    }

    /** A correção guardada (feita em outro aparelho, ex.: no tablet), para o cartão voltar ao abrir a nota. */
    public function verificacao(Request $request, NotaAudio $audio): JsonResponse
    {
        $this->doAluno($request, $audio);

        return response()->json($audio->verificacao ? $this->jsonVerificacao($audio) : ['html' => null]);
    }

    private function jsonVerificacao(NotaAudio $a): array
    {
        return [
            'html' => RaciocinioGemini::html((string) $a->verificacao),
            'texto' => (string) $a->verificacao,
            'em' => $a->verificada_em?->format('d/m H:i'),
        ];
    }

    public function arquivo(Request $request, NotaAudio $audio): BinaryFileResponse
    {
        $this->doAluno($request, $audio);
        $disco = Storage::disk('local');
        abort_unless($disco->exists($audio->caminho), 404);

        return response()->file($disco->path($audio->caminho), [
            'Content-Type' => $audio->mime ?: 'application/octet-stream',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function json(NotaAudio $a): array
    {
        return ['id' => $a->id, 'dur' => $a->duracao_seg, 'txt' => $a->transcricao, 'transcrito' => $a->transcricao !== null];
    }

    /** O webm do MediaRecorder vem sem índice de tempo; o ffmpeg copia para um arquivo indexado. */
    private function remontar(string $abs, string $ext): void
    {
        if (!config('concursos.midias.remontar')) {
            return;
        }
        $tmp = preg_replace('/(\.[a-z0-9]+)$/', '.remontado$1', $abs);
        try {
            $p = Process::timeout(120)->run(array_merge([config('concursos.midias.ffmpeg'), '-v', 'error', '-y', '-i', $abs,
                '-map', '0', '-c', 'copy'], in_array($ext, ['m4a', 'mp4'], true) ? ['-movflags', '+faststart'] : [], [$tmp]));
            if ($p->successful() && is_file($tmp) && filesize($tmp) > 0) {
                rename($tmp, $abs);
                clearstatcache(true, $abs);
            }
        } catch (\Throwable) {
            // sem ffmpeg: fica o original
        } finally {
            @unlink($tmp);
        }
    }

    private function doAluno(Request $request, NotaAudio $audio): void
    {
        abort_unless($audio->user_id === $request->user()->id, 404);
    }
}
