<?php

namespace App\Services\Concursos;

use App\Models\Concursos\MaterialQuestao;
use App\Services\GeminiCota;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sugere termos técnicos e siglas para o glossário a partir das questões que o aluno errou: o que é e
 * para que serve, em linguagem de base. Nada é gravado aqui; o aluno escolhe quais entram. Sem chave ou
 * com falha em todos os modelos, devolve null.
 */
class GlossarioGemini
{
    protected const MODELS = ['gemini-3.5-flash', 'gemini-3.6-flash', 'gemini-3.5-flash-lite', 'gemini-3.1-flash-lite', 'gemini-flash-lite-latest'];

    protected const BUDGET_SECONDS = 70;

    public const MAX_TERMOS = 12;

    public const SISTEMA = <<<'TXT'
Você é um professor de cursinho para concursos públicos no Brasil. O aluno errou as questões abaixo e está montando um GLOSSÁRIO com os termos técnicos e as siglas que ainda não conhecia, para construir a base do assunto (sem esgotar o tema).

Escolha de 4 a 12 termos ou siglas que:
- aparecem nas questões, nas alternativas ou no comentário, ou são indispensáveis para entendê-las;
- são técnicos de verdade (nada de palavras comuns);
- não estão na lista JÁ NO GLOSSÁRIO.
Prefira os termos ligados aos erros e os que costumam ser confundidos entre si.

Para cada um:
- "termo": o nome por extenso (em português quando a banca usa assim; mantenha o inglês quando é o uso corrente, ex.: "Stemming");
- "sigla": a sigla, se houver (ex.: "NLTK"), senão null;
- "definicao": o que é, em 1 ou 2 frases simples e corretas;
- "serve_para": para que serve / onde aparece na prática, em 1 frase;
- "confunde_com": outro termo com que costuma ser confundido e a diferença em poucas palavras, ou null.
Não cite "questão", "alternativa" ou "banca". Português do Brasil, texto simples.

Responda APENAS com JSON: {"termos": [{"termo": "...", "sigla": null, "definicao": "...", "serve_para": "...", "confunde_com": null}]}
TXT;

    /**
     * @param  Collection<int, MaterialQuestao>  $questoes
     * @param  list<string>  $jaTem  rótulos que já estão no glossário
     * @return ?list<array{termo:string,sigla:?string,definicao:string,serve_para:?string,confunde_com:?string}>
     */
    public function sugerir(Collection $questoes, array $jaTem = []): ?array
    {
        if (!(GeminiCota::chaves()[0] ?? null) || $questoes->isEmpty()) {
            return null;
        }
        $prompt = self::prompt($questoes, $jaTem);
        $deadline = microtime(true) + self::BUDGET_SECONDS;
        foreach (GeminiCota::tentativas(self::MODELS) as [$model, $apiKey]) {
            $left = (int) floor($deadline - microtime(true));
            if ($left < 5) {
                break;
            }
            try {
                $resp = Http::timeout(min(55, $left))
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                        'systemInstruction' => ['parts' => [['text' => self::SISTEMA]]],
                        'contents' => [['parts' => [['text' => $prompt]]]],
                        'generationConfig' => ['temperature' => 0.3, 'maxOutputTokens' => 8192, 'responseMimeType' => 'application/json'],
                    ]);
                if (!$resp->successful()) {
                    GeminiCota::registrar($model, $apiKey, $resp);
                    Log::warning("Gemini ({$model}) falhou no glossário: status {$resp->status()}");
                    continue;
                }
                $texto = '';
                foreach ($resp->json('candidates.0.content.parts') ?? [] as $part) {
                    if (empty($part['thought'])) {
                        $texto .= $part['text'] ?? '';
                    }
                }
                $termos = self::validar($texto, $jaTem);
                if ($termos !== null) {
                    return $termos;
                }
                Log::warning("Gemini ({$model}) devolveu glossário inválido");
            } catch (Throwable $e) {
                GeminiCota::falhou($model, $apiKey, $e);
                Log::warning("Gemini ({$model}) exceção no glossário: " . $e->getMessage());
            }
        }

        return null;
    }

    public static function prompt(Collection $questoes, array $jaTem): string
    {
        $p = "QUESTÕES QUE O ALUNO ERROU:\n\n";
        foreach ($questoes->take(15)->values() as $i => $q) {
            $p .= '--- ' . ($i + 1) . " ---\n" . mb_substr(ComentarioGemini::dados($q), 0, 6000) . "\n\n";
        }

        return $p . 'JÁ NO GLOSSÁRIO: ' . ($jaTem ? implode('; ', $jaTem) : '(nenhum)');
    }

    /** @return ?list<array> */
    public static function validar(string $texto, array $jaTem = []): ?array
    {
        $texto = trim(preg_replace('/^```(?:json)?|```$/m', '', trim($texto)));
        $json = json_decode($texto, true);
        if (!is_array($json) || !is_array($json['termos'] ?? null)) {
            return null;
        }
        $ja = array_map(fn ($s) => mb_strtolower(trim($s)), $jaTem);
        $s = fn ($v, int $max) => is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, $max) : null;
        $out = [];
        foreach ($json['termos'] as $t) {
            $termo = $s($t['termo'] ?? null, 200);
            $def = $s($t['definicao'] ?? null, 2000);
            if (!$termo || !$def) {
                continue;
            }
            $sigla = $s($t['sigla'] ?? null, 60);
            if (in_array(mb_strtolower($termo), $ja, true) || ($sigla && in_array(mb_strtolower($sigla), $ja, true))) {
                continue;
            }
            $serve = $s($t['serve_para'] ?? null, 2000);
            $confunde = $s($t['confunde_com'] ?? null, 600);
            $out[] = [
                'termo' => $termo,
                'sigla' => $sigla,
                'definicao' => $def,
                'serve_para' => trim(($serve ?? '') . ($confunde ? "\nNão confundir: " . $confunde : '')) ?: null,
                'confunde_com' => $confunde,
            ];
            if (count($out) >= self::MAX_TERMOS) {
                break;
            }
        }

        return $out ?: null;
    }
}
