<?php

namespace App\Services\Concursos;

use App\Models\Concursos\MaterialQuestao;
use App\Services\GeminiCota;
use App\Services\OpenRouter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Comentário da questão escrito pelo Gemini, para quando o caderno do TEC não trouxe comentário de
 * professor (só "No TEC você marcou X; gabarito Y" e o assunto). Gerado uma vez e guardado em
 * comentario_html (fonte 'gemini'); o aluno pode editar depois. Sem chave ou com falha, devolve null.
 */
class ComentarioGemini
{
    protected const MODELS = ['gemini-3.5-flash', 'gemini-3.6-flash', 'gemini-3.5-flash-lite', 'gemini-3.1-flash-lite', 'gemini-flash-lite-latest'];

    protected const BUDGET_SECONDS = 50;

    /** Modelos desta instância: o lote noturno usa só os Lite (cota maior) e deixa os Flash para a tela. */
    protected array $modelos = self::MODELS;

    protected bool $reserva = true;

    /** Quem escreveu o último comentário (vai no título): "Gemini" ou o modelo do OpenRouter. */
    private string $autor = 'Gemini';

    /** De onde veio o último comentário: "API do Gemini · modelo · chave N" ou "OpenRouter · modelo". */
    private ?string $origem = null;

    public function origem(): ?string
    {
        return $this->origem;
    }

    /** $reserva = false: sem o OpenRouter (o lote noturno não gasta os 50 pedidos do dia). */
    public function usarModelos(array $modelos, bool $reserva = true): static
    {
        $c = clone $this;
        $c->modelos = $modelos;
        $c->reserva = $reserva;

        return $c;
    }

    /** Papel fixo do modelo (systemInstruction): vale para toda questão. */
    public const SISTEMA = <<<'TXT'
Você é um professor experiente de cursinho preparatório para concursos públicos no Brasil, que comenta questões no estilo dos melhores comentários de sites de questões: técnico, didático e direto ao ponto. Escreve para um concurseiro que está revisando a questão depois de respondê-la.

Regras de conteúdo:
- O gabarito informado é o oficial e é definitivo. Explique por que ele está certo; nunca diga que a banca errou nem sugira outro gabarito.
- Fundamente na fonte: lei seca (artigo, parágrafo, inciso, com o nome da lei), Constituição, súmulas e jurisprudência do STF/STJ, ou a doutrina majoritária. Quando a questão copia ou adapta um dispositivo, transcreva o trecho essencial entre aspas.
- Só cite número de artigo, súmula ou tema que você tenha certeza. Na dúvida, descreva a regra sem o número. Nunca invente.
- Se a questão é de lei e a lei mudou depois da prova, avise em uma linha qual é a regra atual.
- Aponte a "pegadinha" da banca: a palavra trocada, a exceção omitida, o "sempre"/"nunca", o prazo ou o órgão errado.

Regras de forma:
- Português do Brasil, Markdown simples (negrito, listas, citações com >). Sem títulos com #, sem tabelas, sem emojis.
- Não repita o enunciado nem as alternativas por inteiro; cite só o pedaço que importa.
- No máximo 350 palavras. Nada de introdução ("Vamos analisar…") nem despedida.
TXT;

    /** Linhas que o conversor do TEC põe no comentário e que não explicam nada. */
    public static function semComentarioReal(?string $comentario): bool
    {
        $resto = collect(preg_split('/\R/u', (string) $comentario))
            ->map(fn ($l) => trim($l))
            ->reject(fn ($l) => $l === '' || preg_match('/^(No TEC você marcou|Ainda não feita no TEC|Assunto:)/u', $l))
            ->implode(' ');

        return trim($resto) === '';
    }

    /** HTML gerado e salvo na questão, ou null se o Gemini não respondeu. */
    public function gerar(MaterialQuestao $q): ?string
    {
        $gemini = $this->html($q);
        if ($gemini === null) {
            return null;
        }
        $html = HtmlComentario::deTexto($q->comentario) . $gemini;
        $q->forceFill(['comentario_html' => $html, 'comentario_fonte' => 'gemini', 'comentario_origem' => $this->origem])->save();

        return $html;
    }

    /** Salva um comentário em Markdown escrito fora da API (lote do Antigravity), igual ao gerar(). */
    public static function salvarMarkdown(MaterialQuestao $q, string $md, ?string $origem = null): string
    {
        $html = HtmlComentario::deTexto($q->comentario) . self::deMarkdown($md);
        $q->forceFill(['comentario_html' => $html, 'comentario_fonte' => 'gemini', 'comentario_origem' => $origem])->save();

        return $html;
    }

    /**
     * Comentário novo do Gemini só para ver ao lado do atual (não salva na questão). Fica guardado
     * alguns dias para "Substituir" usar o mesmo texto que o aluno leu.
     */
    public function sugerir(MaterialQuestao $q): ?string
    {
        $html = $this->html($q);
        if ($html !== null) {
            Cache::put(self::chaveSugestao($q), $html, now()->addDays(7));
            Cache::put(self::chaveSugestao($q) . ':origem', $this->origem, now()->addDays(7));
        }

        return $html;
    }

    /** Sugestão guardada por sugerir(), se ainda houver. */
    public static function sugestao(MaterialQuestao $q): ?string
    {
        return Cache::get(self::chaveSugestao($q));
    }

    public static function origemDaSugestao(MaterialQuestao $q): ?string
    {
        return Cache::get(self::chaveSugestao($q) . ':origem');
    }

    /**
     * Troca o comentário do professor pelo do Gemini (o sugerido, ou um novo). Ficam só as linhas do
     * conversor ("No TEC você marcou…", "Assunto: …"); o texto do caderno continua em comentario.
     */
    public function substituir(MaterialQuestao $q): ?string
    {
        $gemini = self::sugestao($q);
        $origem = self::origemDaSugestao($q);
        if ($gemini === null) {
            $gemini = $this->html($q);
            $origem = $this->origem;
        }
        if ($gemini === null) {
            return null;
        }
        $html = HtmlComentario::deTexto(self::cabecalho($q->comentario)) . $gemini;
        $q->forceFill(['comentario_html' => $html, 'comentario_fonte' => 'gemini', 'comentario_origem' => $origem])->save();
        Cache::forget(self::chaveSugestao($q));
        Cache::forget(self::chaveSugestao($q) . ':origem');

        return $html;
    }

    /** Só as linhas que o conversor do TEC põe no comentário (o que marcou, o assunto). */
    public static function cabecalho(?string $comentario): string
    {
        return collect(preg_split('/\R/u', (string) $comentario))
            ->map(fn ($l) => trim($l))
            ->filter(fn ($l) => preg_match('/^(No TEC você marcou|Ainda não feita no TEC|Assunto:)/u', $l))
            ->implode("\n\n");
    }

    private static function chaveSugestao(MaterialQuestao $q): string
    {
        return "concursos:comentario-gemini:{$q->id}";
    }

    /** O comentário do Gemini em HTML limpo, com o título, ou null se ele não respondeu. */
    private function html(MaterialQuestao $q): ?string
    {
        $md = $this->perguntar($q);
        if ($md === null) {
            return null;
        }

        return self::deMarkdown($md, $this->autor);
    }

    private static function deMarkdown(string $md, string $autor = 'Gemini'): string
    {
        return '<h4>Comentário (gerado pelo ' . e($autor) . ')</h4>'
            . HtmlComentario::limpar(Str::markdown(trim($md),['html_input' => 'strip', 'allow_unsafe_links' => false, 'renderer' => ['soft_break' => "<br>\n"]]));
    }

    /** O pedido da questão: dados da questão e o roteiro do comentário. */
    public static function prompt(MaterialQuestao $q): string
    {
        $ce = $q->tipo === 'CE';
        $gab = $ce ? ($q->gabarito === 'C' ? 'CERTO' : 'ERRADO') : $q->gabarito;
        return self::dados($q) . self::roteiro($q);
    }

    /** Só o roteiro do comentário (o lote do Antigravity leva os dados da questão em campos à parte). */
    public static function roteiro(MaterialQuestao $q): string
    {
        $ce = $q->tipo === 'CE';
        $gab = $ce ? ($q->gabarito === 'C' ? 'CERTO' : 'ERRADO') : $q->gabarito;
        $marcou = self::marcou($q);
        $p = "\nEscreva o comentário seguindo este roteiro:\n"
            . "1. **Gabarito: {$gab}.** Em seguida, de 2 a 4 frases explicando a regra que resolve a questão e por que o gabarito está certo.\n"
            . "2. **Fundamento:** o dispositivo legal, súmula ou entendimento, com o trecho essencial citado entre aspas (> citação) quando for lei seca.\n";
        if ($ce) {
            $p .= $gab === 'ERRADO'
                ? "3. **Onde está o erro:** o trecho exato do item que o torna errado e como ficaria a versão correta.\n"
                : "3. **Atenção:** o detalhe do item que poderia fazer alguém marcar Errado, e por que ele não torna o item errado.\n";
        } else {
            $p .= "3. **Alternativas:** uma linha por alternativa errada, no formato **B)** o erro em poucas palavras (o que foi trocado ou omitido).\n";
        }
        if ($marcou !== null && $marcou !== $gab) {
            $p .= '4. **Por que ' . ($ce ? "{$marcou} parece certo" : "a {$marcou} engana") . ":** em 1 ou 2 frases, o raciocínio que leva a esse erro e como evitar.\n";
        }
        $p .= "Por fim, uma linha **Macete:** com um jeito curto de lembrar a regra (só se houver um bom; senão, omita).";

        return $p;
    }

    /** Letra que o aluno marcou no TEC (CERTO/ERRADO em Certo/Errado), ou null. */
    public static function marcou(MaterialQuestao $q): ?string
    {
        $m = preg_match('/No TEC você marcou ([A-E])\b/u', (string) $q->comentario, $x) ? $x[1] : null;

        return $m !== null && $q->tipo === 'CE' ? ($m === 'C' ? 'CERTO' : 'ERRADO') : $m;
    }

    /** Os dados da questão (prova, enunciado, alternativas, gabarito, o que marcou), sem o roteiro. */
    public static function dados(MaterialQuestao $q): string
    {
        $ce = $q->tipo === 'CE';
        $gab = $ce ? ($q->gabarito === 'C' ? 'CERTO' : 'ERRADO') : $q->gabarito;
        $info = (string) $q->comentario;
        $marcou = self::marcou($q);

        $p = 'QUESTÃO DE CONCURSO (' . ($ce ? 'Certo/Errado' : 'múltipla escolha') . ")\n";
        foreach (['Prova' => $q->origem, 'Assunto' => $q->assunto] as $rotulo => $valor) {
            if ($valor) {
                $p .= "{$rotulo}: {$valor}\n";
            }
        }
        $p .= "\n" . ($ce ? 'ITEM' : 'ENUNCIADO') . ":\n{$q->enunciado}\n";
        if (!$ce) {
            $p .= "\nALTERNATIVAS:\n" . collect($q->alternativas ?? [])->map(fn ($a) => "{$a['letra']}) {$a['texto']}")->implode("\n") . "\n";
        }
        $p .= "\nGABARITO OFICIAL: {$gab}\n";
        if ($marcou !== null && $marcou !== $gab) {
            $p .= "O aluno marcou {$marcou} e errou.\n";
        } elseif ($marcou !== null) {
            $p .= "O aluno marcou {$marcou} e acertou.\n";
        }
        if (str_contains($info, 'desatualizada')) {
            $p .= "Atenção: o site marcou esta questão como desatualizada (a lei ou o entendimento pode ter mudado).\n";
        }
        if (!self::semComentarioReal($info)) {
            $p .= "\nANOTAÇÕES DO CADERNO:\n" . mb_substr($info, 0, 1500) . "\n";
        }

        return $p;
    }

    private function perguntar(MaterialQuestao $q): ?string
    {
        $this->autor = 'Gemini';
        $this->origem = null;
        if (!GeminiCota::chaves() && !OpenRouter::chave()) {
            return null;
        }

        $prompt = self::prompt($q);

        $deadline = microtime(true) + self::BUDGET_SECONDS;
        foreach (GeminiCota::tentativas($this->modelos) as [$model, $apiKey]) {
            $left = (int) floor($deadline - microtime(true));
            if ($left < 3) {
                break;
            }
            try {
                $resp = Http::timeout(min(20, $left))
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                        'systemInstruction' => ['parts' => [['text' => self::SISTEMA]]],
                        'contents' => [['parts' => [['text' => $prompt]]]],
                        'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 4096],
                    ]);
                if (!$resp->successful()) {
                    GeminiCota::registrar($model, $apiKey, $resp);
                    Log::warning("Gemini ({$model}) falhou no comentário da questão: status {$resp->status()}");
                    continue;
                }
                $txt = '';
                foreach ($resp->json('candidates.0.content.parts') ?? [] as $part) {
                    if (empty($part['thought'])) {
                        $txt .= $part['text'] ?? '';
                    }
                }
                if (trim($txt) !== '') {
                    $this->origem = "API do Gemini · {$model} · " . GeminiCota::rotulo($apiKey);

                    return trim($txt);
                }
                Log::warning("Gemini ({$model}) devolveu comentário vazio");
            } catch (Throwable $e) {
                GeminiCota::falhou($model, $apiKey, $e);
                Log::warning("Gemini ({$model}) exceção no comentário da questão: " . $e->getMessage());
            }
        }

        // Nenhuma chave do Gemini deu conta: a reserva do OpenRouter, com o título dizendo quem escreveu.
        $or = !$this->reserva ? null : OpenRouter::perguntar(self::SISTEMA, $prompt, max(20, min(40, (int) floor($deadline - microtime(true)))), 'comentário da questão');
        if ($or !== null) {
            $this->autor = OpenRouter::nome($or['modelo']) . ', via OpenRouter';
            $this->origem = 'OpenRouter · ' . $or['modelo'];

            return $or['texto'];
        }

        return null;
    }
}
