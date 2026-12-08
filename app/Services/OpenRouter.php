<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reserva para quando o Gemini falha em todas as chaves: modelos grátis do OpenRouter (conta sem
 * crédito = 50 pedidos por dia, somando os modelos). Fica fora do rodízio até a meia-noite UTC
 * quando a cota diária acaba, ou 1 min quando o modelo está congestionado.
 */
class OpenRouter
{
    public static function chave(): ?string
    {
        return config('services.openrouter.key') ?: null;
    }

    /** @return list<string> */
    public static function modelos(): array
    {
        return preg_split('/[\s,;]+/', (string) config('services.openrouter.models', ''), -1, PREG_SPLIT_NO_EMPTY);
    }

    public static function disponivel(): bool
    {
        if (!self::chave() || Cache::has('openrouter:esgotado:*')) {
            return false;
        }
        foreach (self::modelos() as $m) {
            if (!Cache::has('openrouter:esgotado:' . $m)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Texto da resposta e o modelo que respondeu, ou null.
     *
     * @return array{texto: string, modelo: string}|null
     */
    public static function perguntar(string $sistema, string $prompt, int $segundos, string $tarefa, int $maxTokens = 4096): ?array
    {
        $chave = self::chave();
        if (!$chave) {
            return null;
        }
        $fim = microtime(true) + $segundos;
        foreach (self::modelos() as $modelo) {
            if (Cache::has('openrouter:esgotado:*')) {
                break;
            }
            if (Cache::has('openrouter:esgotado:' . $modelo)) {
                continue;
            }
            $resta = (int) floor($fim - microtime(true));
            if ($resta < 5) {
                break;
            }
            try {
                $resp = Http::timeout(min(60, $resta))->withToken($chave)
                    ->withHeaders(['X-Title' => 'Financeiro - concursos'])
                    ->post('https://openrouter.ai/api/v1/chat/completions', [
                        'model' => $modelo,
                        'messages' => [['role' => 'system', 'content' => $sistema], ['role' => 'user', 'content' => $prompt]],
                        'temperature' => 0.2,
                        'max_tokens' => $maxTokens,
                    ]);
                $erro = $resp->json('error.code') ?? ($resp->successful() ? null : $resp->status());
                if ($erro !== null) {
                    if ((int) $erro === 429) {
                        $diaria = str_contains($resp->body(), 'free-models-per-day') || str_contains($resp->body(), 'per-day');
                        Cache::put($diaria ? 'openrouter:esgotado:*' : 'openrouter:esgotado:' . $modelo, true,
                            $diaria ? CarbonImmutable::now('UTC')->addDay()->startOfDay() : now()->addMinute());
                    }
                    Log::warning("OpenRouter ({$modelo}) falhou em {$tarefa}: " . mb_substr((string) $resp->json('error.message', $resp->status()), 0, 160));
                    continue;
                }
                $texto = trim((string) $resp->json('choices.0.message.content'));
                if ($texto !== '') {
                    return ['texto' => $texto, 'modelo' => $modelo];
                }
                Log::warning("OpenRouter ({$modelo}) devolveu resposta vazia em {$tarefa}");
            } catch (Throwable $e) {
                Log::warning("OpenRouter ({$modelo}) exceção em {$tarefa}: " . $e->getMessage());
            }
        }

        return null;
    }

    /** "google/gemma-4-31b-it:free" → "Gemma 4 31b It" (para o título do comentário). */
    public static function nome(string $modelo): string
    {
        $base = preg_replace('/:free$/', '', basename($modelo));

        return ucwords(str_replace('-', ' ', $base));
    }
}
