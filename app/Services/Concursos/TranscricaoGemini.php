<?php

namespace App\Services\Concursos;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Transcreve o áudio da nota falada com o Gemini (áudio inline, até ~15 MB). O webm do navegador é
 * convertido antes para ogg/opus mono pelo ffmpeg (formato que o Gemini aceita e bem menor); sem
 * ffmpeg, manda o original. Sem chave ou com falha, devolve null (a nota fica só com o áudio).
 */
class TranscricaoGemini
{
    protected const MODELS = ['gemini-3.5-flash', 'gemini-3.6-flash', 'gemini-3.5-flash-lite', 'gemini-flash-lite-latest'];

    protected const BUDGET_SECONDS = 60;

    protected const MAX_BYTES = 15 * 1024 * 1024;

    public const PEDIDO = <<<'TXT'
Transcreva este áudio em português do Brasil, palavra por palavra. É uma anotação de estudo para concurso público falada pelo próprio aluno.
- Escreva só a transcrição: sem introdução, sem comentários, sem rótulos de quem fala.
- Pontue normalmente e quebre em parágrafos quando o assunto mudar.
- Escreva números de artigos, leis, súmulas e valores como o aluno disse (ex.: "art. 150, VI, da CF", "Súmula 473 do STF", "R$ 400,00").
- Tire hesitações ("é…", "hum") e repetições involuntárias; não resuma nem reescreva o conteúdo.
- Se não houver fala, responda exatamente: [sem fala]
TXT;

    public function transcrever(string $arquivo, string $mime): ?string
    {
        $apiKey = config('services.gemini.key');
        if (!$apiKey || !is_file($arquivo)) {
            return null;
        }

        [$bytes, $mime] = $this->preparar($arquivo, $mime);
        if ($bytes === null) {
            return null;
        }
        $audio = base64_encode($bytes);

        $deadline = microtime(true) + self::BUDGET_SECONDS;
        foreach (self::MODELS as $model) {
            $left = (int) floor($deadline - microtime(true));
            if ($left < 5) {
                break;
            }
            try {
                $resp = Http::timeout(min(45, $left))
                    ->withQueryParameters(['key' => $apiKey])
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                        'contents' => [['parts' => [
                            ['inline_data' => ['mime_type' => $mime, 'data' => $audio]],
                            ['text' => self::PEDIDO],
                        ]]],
                        'generationConfig' => ['temperature' => 0, 'maxOutputTokens' => 8192],
                    ]);
                if (!$resp->successful()) {
                    Log::warning("Gemini ({$model}) falhou na transcrição da nota: status {$resp->status()}");
                    continue;
                }
                $txt = '';
                foreach ($resp->json('candidates.0.content.parts') ?? [] as $part) {
                    if (empty($part['thought'])) {
                        $txt .= $part['text'] ?? '';
                    }
                }
                $txt = trim($txt);
                if ($txt === '[sem fala]') {
                    return '';
                }
                if ($txt !== '') {
                    return mb_substr($txt, 0, 20000);
                }
                Log::warning("Gemini ({$model}) devolveu transcrição vazia");
            } catch (Throwable $e) {
                Log::warning("Gemini ({$model}) exceção na transcrição da nota: " . $e->getMessage());
            }
        }

        return null;
    }

    /** @return array{0: ?string, 1: string} bytes e mime a mandar */
    private function preparar(string $arquivo, string $mime): array
    {
        $base = tempnam(sys_get_temp_dir(), 'nota');
        $tmp = $base . '.ogg';
        try {
            $p = Process::timeout(120)->run([config('concursos.midias.ffmpeg'), '-v', 'error', '-y', '-i', $arquivo,
                '-vn', '-ac', '1', '-c:a', 'libopus', '-b:a', '24k', $tmp]);
            if ($p->successful() && is_file($tmp) && filesize($tmp) > 0 && filesize($tmp) <= self::MAX_BYTES) {
                return [file_get_contents($tmp), 'audio/ogg'];
            }
        } catch (Throwable) {
            // sem ffmpeg: vai o original
        } finally {
            @unlink($tmp);
            @unlink($base);
        }
        if (filesize($arquivo) > self::MAX_BYTES) {
            return [null, $mime];
        }

        return [file_get_contents($arquivo), explode(';', $mime)[0] ?: 'audio/webm'];
    }
}
