<?php

namespace App\Services\Concursos;

use App\Services\GeminiCota;
use App\Models\Concursos\MaterialQuestao;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Verificar com o Gemini" na página Meus comentários: o Gemini lê o que o aluno anotou sobre a
 * questão (texto digitado, transcrição das notas faladas e a caneta, que chega como imagem PNG
 * desenhada no navegador) e diz o que está certo, o que está errado e como corrigir. Não é guardado.
 * Sem chave ou com falha, devolve null.
 */
class VerificacaoGemini
{
    protected const MODELS = ['gemini-3.5-flash', 'gemini-3.6-flash', 'gemini-3.5-flash-lite', 'gemini-3.1-flash-lite', 'gemini-flash-lite-latest'];

    protected const BUDGET_SECONDS = 80;

    public const SISTEMA = <<<'TXT'
Você é um professor experiente de cursinho preparatório para concursos públicos no Brasil. Um aluno resolveu a questão abaixo e escreveu as próprias anotações sobre ela (o porquê do gabarito, regras, macetes). Sua tarefa é CORRIGIR essas anotações: dizer o que está certo, o que está errado ou incompleto e como fica a versão correta.

Regras:
- O gabarito informado é o oficial e é definitivo.
- Fundamente na lei seca, Constituição, súmulas, jurisprudência do STF/STJ ou doutrina majoritária. Só cite número de artigo ou súmula que você tenha certeza; na dúvida, descreva a regra sem o número. Nunca invente.
- As imagens são o que o aluno escreveu à mão com a caneta (pode ter setas, abreviações e rabiscos). Leia com cuidado; se um trecho estiver ilegível, diga que não conseguiu ler em vez de adivinhar.
- Avalie só o que o aluno escreveu; não reescreva o comentário da questão inteiro.
- Português do Brasil, Markdown simples (negrito, listas). Sem títulos com #, sem tabelas. No máximo 400 palavras. Nada de introdução nem despedida.
TXT;

    /**
     * @param  string  $texto  texto digitado e transcrições, já em texto puro
     * @param  list<string>  $imagens  PNGs (bytes) com a caneta
     * @return ?string HTML limpo
     */
    public function verificar(MaterialQuestao $q, string $texto, array $imagens): ?string
    {
        $apiKey = GeminiCota::chaves()[0] ?? null;
        if (!$apiKey || (trim($texto) === '' && !$imagens)) {
            return null;
        }

        $parts = [['text' => self::prompt($q, $texto, count($imagens))]];
        foreach ($imagens as $png) {
            $parts[] = ['inline_data' => ['mime_type' => 'image/png', 'data' => base64_encode($png)]];
        }

        $deadline = microtime(true) + self::BUDGET_SECONDS;
        foreach (GeminiCota::tentativas(self::MODELS) as [$model, $apiKey]) {
            $left = (int) floor($deadline - microtime(true));
            if ($left < 5) {
                break;
            }
            try {
                $resp = Http::timeout(min(60, $left))
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                        'systemInstruction' => ['parts' => [['text' => self::SISTEMA]]],
                        'contents' => [['parts' => $parts]],
                        'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 8192],
                    ]);
                if (!$resp->successful()) {
                    GeminiCota::registrar($model, $apiKey, $resp);
                    Log::warning("Gemini ({$model}) falhou na verificação das anotações: status {$resp->status()}");
                    continue;
                }
                $md = '';
                foreach ($resp->json('candidates.0.content.parts') ?? [] as $part) {
                    if (empty($part['thought'])) {
                        $md .= $part['text'] ?? '';
                    }
                }
                if (trim($md) !== '') {
                    return HtmlComentario::limpar(Str::markdown(trim($md), ['html_input' => 'strip', 'allow_unsafe_links' => false, 'renderer' => ['soft_break' => "<br>\n"]]));
                }
                Log::warning("Gemini ({$model}) devolveu verificação vazia");
            } catch (Throwable $e) {
                GeminiCota::falhou($model, $apiKey, $e);
                Log::warning("Gemini ({$model}) exceção na verificação das anotações: " . $e->getMessage());
            }
        }

        return null;
    }

    public static function prompt(MaterialQuestao $q, string $texto, int $imagens): string
    {
        $p = ComentarioGemini::dados($q);
        $oficial = trim(HtmlComentario::texto($q->comentario_html)) ?: (ComentarioGemini::semComentarioReal($q->comentario) ? '' : (string) $q->comentario);
        if ($oficial !== '') {
            $p .= "\nCOMENTÁRIO DA QUESTÃO (referência):\n" . mb_substr($oficial, 0, 4000) . "\n";
        }
        $p .= "\nANOTAÇÕES DO ALUNO" . (trim($texto) !== '' ? " (digitadas ou faladas):\n" . mb_substr($texto, 0, 8000) : ': nenhuma digitada.') . "\n";
        if ($imagens) {
            $p .= $imagens === 1 ? "\nA imagem anexa é o que ele escreveu à mão.\n" : "\nAs {$imagens} imagens anexas, em ordem de cima para baixo, são o que ele escreveu à mão.\n";
        }
        $p .= "\nResponda neste formato:\n"
            . ($imagens ? "**O que li na caneta:** a transcrição curta do manuscrito (marque [ilegível] onde não der para ler).\n" : '')
            . "Depois, uma lista com cada afirmação do aluno: ✅ se está correta, ❌ se está errada, ⚠️ se está incompleta ou imprecisa; nas ❌ e ⚠️, a versão correta em uma frase com o fundamento.\n"
            . "Por fim, uma linha **Faltou:** com o ponto principal da questão que o aluno não anotou (omita se não faltou nada).";

        return $p;
    }
}
