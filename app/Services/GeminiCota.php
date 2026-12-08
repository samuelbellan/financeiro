<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Rodízio das chaves do Gemini (uma por conta Google) e dos modelos. A cota grátis é por modelo e por
 * projeto: quando um par modelo+chave devolve 429, ele fica de fora até a cota voltar (meia-noite do
 * Pacífico na cota diária; o retryDelay ou 1 min na cota por minuto), e as próximas chamadas vão direto
 * para o próximo par, sem gastar o tempo da tela esperando um modelo que já acabou.
 */
class GeminiCota
{
    /** @return list<string> principal primeiro, depois as extras de GEMINI_API_KEYS */
    public static function chaves(): array
    {
        $extras = preg_split('/[\s,;]+/', (string) config('services.gemini.keys', ''), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_filter([config('services.gemini.key'), ...$extras])));
    }

    /**
     * Pares [modelo, chave] a tentar, na ordem dos modelos (o melhor primeiro) e, em cada modelo, das
     * chaves. Pula os pares esgotados.
     *
     * @param  list<string>  $modelos
     * @return list<array{0: string, 1: string}>
     */
    public static function tentativas(array $modelos): array
    {
        $pares = [];
        foreach ($modelos as $modelo) {
            foreach (self::chaves() as $chave) {
                if (!self::esgotado($modelo, $chave)) {
                    $pares[] = [$modelo, $chave];
                }
            }
        }

        return $pares;
    }

    /** Sobra algum par para estes modelos? (o lote noturno para quando acaba tudo) */
    public static function temCota(array $modelos): bool
    {
        return self::tentativas($modelos) !== [];
    }

    public static function esgotado(string $modelo, string $chave): bool
    {
        return Cache::has(self::cache($modelo, $chave)) || Cache::has(self::cache('*', $chave));
    }

    /** Anota a resposta que falhou: 429 tira o par do rodízio; chave recusada sai por 1 h. */
    public static function registrar(string $modelo, string $chave, Response $resp): void
    {
        $status = $resp->status();
        if ($status === 429) {
            $corpo = $resp->body();
            if (str_contains($corpo, 'PerDay')) {
                $ate = CarbonImmutable::now('America/Los_Angeles')->addDay()->startOfDay();
                $quando = 'até a cota diária voltar';
            } else {
                $seg = preg_match('/"retryDelay":\s*"(\d+)/', $corpo, $m) ? max(5, (int) $m[1]) : 60;
                $ate = CarbonImmutable::now()->addSeconds($seg);
                $quando = "por {$seg} s";
            }
            Cache::put(self::cache($modelo, $chave), true, $ate);
            Log::info("Gemini: {$modelo} na chave " . self::rotulo($chave) . " esgotou; fora do rodízio {$quando}");
        } elseif (in_array($status, [401, 403], true) || ($status === 400 && str_contains($resp->body(), 'API_KEY_INVALID'))) {
            Cache::put(self::cache('*', $chave), true, now()->addHour());
            Log::warning('Gemini: chave ' . self::rotulo($chave) . " recusada (status {$status}); fora do rodízio por 1 h");
        }
    }

    /**
     * Exceção na chamada: se foi tempo esgotado (o Google às vezes trava um modelo), o par sai do
     * rodízio por 10 min, para a próxima pergunta ir direto a um modelo que responde.
     */
    public static function falhou(string $modelo, string $chave, \Throwable $e): void
    {
        if (str_contains($e->getMessage(), 'cURL error 28') || str_contains($e->getMessage(), 'timed out')) {
            Cache::put(self::cache($modelo, $chave), true, now()->addMinutes(10));
            Log::info("Gemini: {$modelo} na " . self::rotulo($chave) . ' não respondeu a tempo; fora do rodízio por 10 min');
        }
    }

    /** "chave 2" em vez da chave: nunca vai para o log. */
    public static function rotulo(string $chave): string
    {
        $i = array_search($chave, self::chaves(), true);

        return $i === false ? 'desconhecida' : 'chave ' . ($i + 1);
    }

    private static function cache(string $modelo, string $chave): string
    {
        return 'gemini:esgotado:' . $modelo . ':' . substr(hash('sha256', $chave), 0, 16);
    }
}
