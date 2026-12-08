<?php

namespace App\Services\Concursos;

use App\Services\GeminiCota;
use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialPonto;
use App\Models\Concursos\MaterialQuestao;
use App\Models\Concursos\Midia;
use App\Services\Concursos\Livro\Documento;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Correção do raciocínio falado: o aluno grava a explicação de um assunto ou questão e o Gemini
 * ouve o áudio e diz o que está certo, o que está errado e o que faltou. O contexto do vínculo
 * (questão com gabarito e comentário, ou o texto do capítulo do resumo) vai junto como base, para
 * a correção não depender só do que o modelo lembra. Tempos citados voltam como ⟦m:ss⟧ e viram
 * botões que pulam o player (somando o início do trecho quando só o trecho foi verificado).
 */
class RaciocinioGemini
{
    protected const MODELS = ['gemini-3.5-flash', 'gemini-3.6-flash', 'gemini-3.5-flash-lite', 'gemini-3.1-flash-lite', 'gemini-flash-lite-latest'];

    protected const BUDGET_SECONDS = 110;

    public const MAX_BYTES = 15 * 1024 * 1024;

    public const SISTEMA = <<<'TXT'
Você é um professor experiente de cursinho preparatório para concursos públicos no Brasil. O aluno gravou um áudio explicando, com as próprias palavras, um assunto ou a resolução de uma questão. Sua tarefa é corrigir o raciocínio dele.

Regras de conteúdo:
- Corrija o que o aluno DISSE no áudio. Não invente falas que ele não disse; se um trecho for inaudível, ignore-o.
- Quando houver MATERIAL DE APOIO (questão com gabarito oficial, comentário, resumo do capítulo), ele é a base da correção. O gabarito oficial é definitivo.
- Fundamente cada correção: lei (artigo, parágrafo, inciso, com o nome da lei), Constituição, súmula, jurisprudência do STF/STJ ou doutrina majoritária. Só cite número de artigo ou súmula que você tenha certeza; na dúvida, descreva a regra sem o número. Nunca invente.
- Seja justo: não marque como erro uma simplificação aceitável nem uma forma diferente de dizer a mesma coisa. Erro é o que levaria o aluno a errar uma questão.
- Se o áudio não tiver fala clara ou não tratar de conteúdo de estudo, diga isso em uma linha e pare.

Regras de forma:
- Português do Brasil, Markdown simples (negrito, listas). Sem títulos com #, sem tabelas, sem emojis.
- Ao apontar um momento do áudio, escreva o tempo no formato ⟦m:ss⟧ (exemplo: ⟦1:05⟧), contado do início do áudio que você ouviu.
- No máximo 400 palavras. Nada de introdução nem despedida.
TXT;

    public const SISTEMA_NOTA = <<<'TXT'
Você é um professor experiente de cursinho preparatório para concursos públicos no Brasil. O aluno falou uma anotação de estudo (o raciocínio dele sobre uma questão, um artigo de lei ou um trecho do resumo) e você recebe a transcrição automática. Sua tarefa é corrigir o raciocínio dele.

Regras de conteúdo:
- A transcrição é automática e pode trocar palavras parecidas (ex.: "REI" no lugar de "errei"). Interprete pelo sentido; não trate erro de reconhecimento de voz como erro do aluno. Se uma troca mudar o sentido de forma importante, avise em uma linha no fim ("A transcrição entendeu X; você provavelmente disse Y").
- Quando houver MATERIAL DE APOIO (questão com gabarito oficial, comentário, resumo, texto da lei), ele é a base da correção. O gabarito oficial é definitivo.
- Fundamente cada correção: lei (artigo, parágrafo, inciso, com o nome da lei), Constituição, súmula, jurisprudência do STF/STJ, norma técnica ou doutrina majoritária. Só cite número de artigo, item ou súmula que você tenha certeza; na dúvida, descreva a regra sem o número. Nunca invente.
- Seja justo: não marque como erro uma simplificação aceitável nem uma forma diferente de dizer a mesma coisa. Erro é o que levaria o aluno a errar uma questão.

Regras de forma:
- Português do Brasil, Markdown simples (negrito, listas). Sem títulos com #, sem tabelas, sem emojis.
- No máximo 300 palavras. Nada de introdução nem despedida.
TXT;

    private const ROTEIRO_NOTA = "\nResponda seguindo este roteiro:\n"
        . "1. **Veredito:** Correto, Parcialmente correto ou Incorreto, e uma frase dizendo por quê.\n"
        . "2. **Está certo:** os acertos principais, em tópicos curtos (omita se o veredito for Incorreto e não houver acerto).\n"
        . "3. **Está errado:** cada erro com o que foi dito, a regra correta e o fundamento. Se não houver erro, escreva \"Nada errado.\"\n"
        . "4. **Faltou:** exceções, requisitos ou pegadinhas que importam para o tema e não foram ditos. Se nada relevante faltou, omita.";

    public function __construct(private EdicaoAudio $edicao, private Documento $documento)
    {
    }

    /**
     * Ouve a mídia (inteira ou só o último trecho gravado) e devolve a correção em Markdown.
     *
     * @return array{ok: bool, texto?: string, erro?: string}
     */
    public function verificar(Midia $midia, string $escopo): array
    {
        $apiKey = GeminiCota::chaves()[0] ?? null;
        if (!$apiKey) {
            return ['ok' => false, 'erro' => 'O Gemini não está configurado (falta a chave).'];
        }
        $disco = Storage::disk('local');
        if (!$midia->caminho || !$disco->exists($midia->caminho)) {
            return ['ok' => false, 'erro' => 'Esta mídia não tem arquivo de áudio no app.'];
        }

        $trecho = $escopo === 'trecho' && $midia->trecho_seg;
        $bytes = $this->edicao->recortarParaIa(
            $disco->path($midia->caminho),
            $trecho ? (float) $midia->trecho_ini_seg : null,
            $trecho ? (float) $midia->trecho_seg : null,
            self::MAX_BYTES,
        );
        if ($bytes === null) {
            return ['ok' => false, 'erro' => 'Não deu para preparar o áudio (longo demais para mandar de uma vez: verifique só o trecho, ou grave em partes).'];
        }

        return $this->perguntar(self::SISTEMA, [
            ['inline_data' => ['mime_type' => 'audio/ogg', 'data' => base64_encode($bytes)]],
            ['text' => $this->prompt($midia, $trecho)],
        ]);
    }

    /**
     * Nota falada: corrige pela transcrição (já feita ao gravar), sem reenviar o áudio. O contexto
     * vem do lugar da nota: questão, capítulo do resumo e/ou o trecho de texto em volta.
     *
     * @return array{ok: bool, texto?: string, erro?: string}
     */
    public function verificarNota(string $transcricao, ?MaterialQuestao $questao, ?MaterialCapitulo $capitulo, ?string $trecho, ?string $onde): array
    {
        if (!config('services.gemini.key')) {
            return ['ok' => false, 'erro' => 'O Gemini não está configurado (falta a chave).'];
        }
        $p = "TRANSCRIÇÃO DA NOTA FALADA DO ALUNO (feita por reconhecimento de voz):\n\"\"\"\n" . Str::limit(trim($transcricao), 15000) . "\n\"\"\"\n";
        $apoio = $this->apoio($questao, $capitulo, $questao?->material ?? $capitulo?->material);
        if ($onde || $trecho) {
            $apoio .= "\nONDE A NOTA FOI ESCRITA" . ($onde ? " ({$onde})" : '') . ":\n" . Str::limit(trim((string) $trecho), 6000) . "\n";
        }
        $p .= $this->comApoio($apoio) . self::ROTEIRO_NOTA;

        return $this->perguntar(self::SISTEMA_NOTA, [['text' => $p]]);
    }

    /** @return array{ok: bool, texto?: string, erro?: string} */
    private function perguntar(string $sistema, array $partes): array
    {
        $apiKey = GeminiCota::chaves()[0] ?? null;
        $deadline = microtime(true) + self::BUDGET_SECONDS;
        foreach (GeminiCota::tentativas(self::MODELS) as [$model, $apiKey]) {
            $left = (int) floor($deadline - microtime(true));
            if ($left < 5) {
                break;
            }
            try {
                $resp = Http::timeout(min(90, $left))
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                        'systemInstruction' => ['parts' => [['text' => $sistema]]],
                        'contents' => [['parts' => $partes]],
                        'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 8192],
                    ]);
                if (!$resp->successful()) {
                    GeminiCota::registrar($model, $apiKey, $resp);
                    Log::warning("Gemini ({$model}) falhou na verificação do raciocínio: status {$resp->status()}");
                    continue;
                }
                $txt = '';
                foreach ($resp->json('candidates.0.content.parts') ?? [] as $part) {
                    if (empty($part['thought'])) {
                        $txt .= $part['text'] ?? '';
                    }
                }
                if (trim($txt) !== '') {
                    return ['ok' => true, 'texto' => mb_substr(trim($txt), 0, 20000)];
                }
                Log::warning("Gemini ({$model}) devolveu verificação vazia");
            } catch (Throwable $e) {
                GeminiCota::falhou($model, $apiKey, $e);
                Log::warning("Gemini ({$model}) exceção na verificação do raciocínio: " . $e->getMessage());
            }
        }

        return ['ok' => false, 'erro' => 'O Gemini não respondeu agora. Tente de novo em instantes.'];
    }

    /** O pedido: o que é a gravação, o material de apoio do vínculo e o roteiro da resposta. */
    public function prompt(Midia $midia, bool $trecho): string
    {
        $p = 'GRAVAÇÃO DO ALUNO: "' . $midia->titulo . "\"\n";
        if ($midia->descricao) {
            $p .= 'Descrição: ' . Str::limit($midia->descricao, 600) . "\n";
        }
        if ($trecho) {
            $p .= "Você vai ouvir SÓ um trecho que o aluno acabou de acrescentar à gravação. Corrija apenas esse trecho.\n";
        }

        $p .= $this->comApoio($this->apoio($midia->questao, $midia->capitulo, $midia->material));

        $p .= "\nResponda seguindo este roteiro:\n"
            . "1. **Veredito:** Correto, Parcialmente correto ou Incorreto, e uma frase dizendo por quê.\n"
            . "2. **Está certo:** os acertos principais, em tópicos curtos.\n"
            . "3. **Está errado:** cada erro com o tempo ⟦m:ss⟧ em que aparece, o que foi dito, a regra correta e o fundamento. Se não houver erro, escreva \"Nada errado.\"\n"
            . "4. **Faltou:** exceções, requisitos ou pegadinhas de prova que o aluno não mencionou e que importam para o tema. Se nada relevante faltou, omita.\n"
            . 'Por fim, uma linha **Para regravar:** com a frase correta, curta, que o aluno pode gravar para corrigir o principal erro (omita se não houver erro).';

        return $p;
    }

    private function comApoio(string $apoio): string
    {
        return $apoio !== ''
            ? "\nMATERIAL DE APOIO (base da correção):\n" . $apoio
            : "\nNão há material de apoio ligado: corrija pelo conhecimento consolidado da matéria e seja conservador.\n";
    }

    /** Questão (enunciado, gabarito, comentário) e capítulo do resumo, em texto. */
    private function apoio(?MaterialQuestao $q, ?MaterialCapitulo $c, ?Material $m): string
    {
        $apoio = '';
        if ($q) {
            $apoio .= $this->questao($q);
        }
        if ($c) {
            $apoio .= "\nCAPÍTULO DO RESUMO: {$c->titulo}\n";
            $texto = is_array($c->conteudo) ? $this->documento->texto($c->conteudo) : '';
            if (trim($texto) === '') {
                $texto = $c->pontos()->orderBy('id')->get()
                    ->map(fn (MaterialPonto $pt) => trim($pt->titulo . ': ' . $pt->regra, ': '))
                    ->filter()->implode("\n");
            }
            if (trim($texto) !== '') {
                $apoio .= Str::limit($texto, 12000) . "\n";
            }
        }
        if ($m && $apoio !== '') {
            $apoio = "Matéria: {$m->titulo}\n" . $apoio;
        }

        return $apoio;
    }

    private function questao(MaterialQuestao $q): string
    {
        $ce = $q->tipo === 'CE';
        $gab = $ce ? ($q->gabarito === 'C' ? 'CERTO' : 'ERRADO') : $q->gabarito;
        $s = "\nQUESTÃO LIGADA (" . ($ce ? 'Certo/Errado' : 'múltipla escolha') . ")\n";
        $s .= Str::limit(trim(strip_tags((string) $q->enunciado)), 4000) . "\n";
        if (!$ce) {
            $s .= collect($q->alternativas ?? [])->map(fn ($a) => ($a['letra'] ?? '?') . ') ' . strip_tags((string) ($a['texto'] ?? '')))->implode("\n") . "\n";
        }
        $s .= "GABARITO OFICIAL: {$gab}\n";
        $coment = $q->comentario_html
            ? trim(strip_tags((string) $q->comentario_html))
            : (ComentarioGemini::semComentarioReal($q->comentario) ? '' : trim((string) $q->comentario));
        if ($coment !== '') {
            $s .= 'COMENTÁRIO: ' . Str::limit($coment, 4000) . "\n";
        }

        return $s;
    }

    /**
     * Markdown → HTML seguro, com os tempos ⟦m:ss⟧ virando botões que pulam o player.
     * $offset soma o início do trecho quando só ele foi ouvido.
     */
    public static function html(string $md, int $offset = 0): string
    {
        $html = Str::markdown($md, ['html_input' => 'strip', 'allow_unsafe_links' => false, 'renderer' => ['soft_break' => "<br>\n"]]);

        return preg_replace_callback('/⟦\s*(?:(\d+):)?(\d{1,2}):(\d{2})\s*⟧/u', function ($m) use ($offset) {
            $s = (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3] + $offset;
            $rotulo = $s >= 3600 ? sprintf('%d:%02d:%02d', intdiv($s, 3600), intdiv($s % 3600, 60), $s % 60) : sprintf('%d:%02d', intdiv($s, 60), $s % 60);

            return '<button type="button" class="tempo" data-pular="' . $s . '">' . $rotulo . '</button>';
        }, $html);
    }
}
