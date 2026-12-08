<?php

namespace App\Services\Concursos;

use App\Services\GeminiCota;
use App\Models\Concursos\MaterialQuestao;
use App\Models\Concursos\MaterialTentativa;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Aba "Onde erro": transforma uma questão que o aluno errou em 1 a 4 flashcards. Quem decide
 * quantos é o Gemini, seguindo as regras de SISTEMA (CE → 1, ou 2 se o item junta duas ideias;
 * ME → núcleo + armadilha (a alternativa que ele marcou) + distratoras com conteúdo). Nada é
 * gravado aqui: quem grava é OndeErroCartoes. Sem chave ou com falha, devolve null.
 */
class OndeErroGemini
{
    protected const MODELS = ['gemini-3.5-flash', 'gemini-3.6-flash', 'gemini-3.5-flash-lite', 'gemini-3.1-flash-lite', 'gemini-flash-lite-latest'];

    protected const BUDGET_SECONDS = 60;

    public const MAX_CARDS = 4;

    public const TIPOS = ['basico', 'certo_errado'];

    public const PAPEIS = ['nucleo', 'armadilha', 'distratora', 'ideia'];

    /** Ordem de prioridade quando o Gemini passa do limite. */
    protected const PRIORIDADE = ['armadilha' => 0, 'nucleo' => 1, 'ideia' => 2, 'distratora' => 3];

    public const SISTEMA = <<<'TXT'
Você é um professor de cursinho para concursos públicos no Brasil que cria flashcards de revisão espaçada a partir das questões que o aluno ERROU. O objetivo é treinar exatamente o ponto onde ele erra, sem precisar reler a questão inteira.

QUANTOS CARDS (de 1 a 4, nunca mais):
- Certo/Errado: normalmente 1 card ("armadilha" se o aluno errou). Gere 2 quando o item junta duas regras independentes (ex.: "tanto X quanto Y devem..."), separando a parte verdadeira (papel "ideia", resposta "Certo") da parte que o torna errado (papel "armadilha", resposta "Errado").
- Múltipla escolha:
  • "nucleo" (sempre): a pergunta reescrita SEM alternativas, respondível de memória; de preferência tipo "basico" (pergunta direta → resposta curta com a regra/conteúdo correto).
  • "armadilha" (quando o aluno marcou uma alternativa errada): a alternativa que ele marcou vira uma afirmativa de Certo/Errado cuja resposta é "Errado". É o card mais importante.
  • "distratora": outra alternativa errada que testa uma regra real (prazo, competência, exceção, requisito trocado) vira afirmativa de Certo/Errado. Ignore distratoras absurdas ou que só repetem o que o núcleo já cobre.
  • Questão do tipo "assinale a INCORRETA/EXCETO": a alternativa incorreta (gabarito) vira o card "armadilha" ou "nucleo" com resposta "Errado"; alternativas corretas com regra útil podem virar afirmativas com resposta "Certo" (papel "ideia").
- Prioridade quando faltar espaço: armadilha > nucleo > ideia > distratora.

COMO ESCREVER:
- Frente curta e autossuficiente (até ~45 palavras). Mantenha os termos técnicos da banca.
- NUNCA mencione "questão", "alternativa", "item", "assertiva", "banca" ou letras (A, B...) na frente, no verso ou na dica: o card é lido sozinho, meses depois.
- Card certo_errado: frente = uma AFIRMATIVA (sem ponto de interrogação); resposta = "Certo" ou "Errado".
- Card basico: frente = pergunta direta; resposta = a resposta em até 15 palavras.
- Verso: 1 a 3 frases com o porquê. Quando a resposta é "Errado", diga o trecho que está errado e a versão correta. Fundamente na lei, Constituição, súmula ou jurisprudência; só cite número de artigo ou súmula se tiver certeza, senão descreva a regra.
- Dica (opcional): um macete curto para lembrar a regra, sem entregar a resposta. Use null se não houver um bom; nunca cite súmula ou artigo na dica.
- O gabarito informado é oficial e definitivo.
- Se um card que você criaria já está coberto por um dos CARDS EXISTENTES do assunto (mesmo conceito, mesmo que com outras palavras), não repita: devolva esse card só com "duplicado_de" = id do existente.
- Português do Brasil. Texto simples; pode usar **negrito** em 1 ou 2 palavras-chave. Sem listas, títulos ou tabelas.

Responda APENAS com JSON neste formato:
{"cards": [{"tipo": "basico"|"certo_errado", "papel": "nucleo"|"armadilha"|"distratora"|"ideia", "letra": "A"-"E" ou null, "frente": "...", "resposta": "...", "verso": "...", "dica": "..." ou null, "duplicado_de": null ou id}]}
"letra" é a alternativa de onde o card saiu (null no núcleo e em Certo/Errado).
TXT;

    /**
     * @param  list<array{id:int,frente:string}>  $existentes  cards que o capítulo já tem (de outras questões)
     * @return ?list<array{tipo:string,papel:string,letra:?string,frente:string,resposta:string,verso:string,dica:?string,duplicado_de:?int}>
     */
    public function gerar(MaterialQuestao $q, array $existentes = []): ?array
    {
        $apiKey = GeminiCota::chaves()[0] ?? null;
        if (!$apiKey) {
            return null;
        }

        $prompt = self::prompt($q, $existentes);
        $marcou = self::marcouErrado($q);
        $deadline = microtime(true) + self::BUDGET_SECONDS;
        foreach (GeminiCota::tentativas(self::MODELS) as [$model, $apiKey]) {
            $left = (int) floor($deadline - microtime(true));
            if ($left < 5) {
                break;
            }
            try {
                $resp = Http::timeout(min(45, $left))
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                        'systemInstruction' => ['parts' => [['text' => self::SISTEMA]]],
                        'contents' => [['parts' => [['text' => $prompt]]]],
                        'generationConfig' => ['temperature' => 0.3, 'maxOutputTokens' => 8192, 'responseMimeType' => 'application/json'],
                    ]);
                if (!$resp->successful()) {
                    GeminiCota::registrar($model, $apiKey, $resp);
                    Log::warning("Gemini ({$model}) falhou nos cards do Onde erro (questão {$q->id}): status {$resp->status()}");
                    continue;
                }
                $texto = '';
                foreach ($resp->json('candidates.0.content.parts') ?? [] as $part) {
                    if (empty($part['thought'])) {
                        $texto .= $part['text'] ?? '';
                    }
                }
                $cards = self::validar(self::decodificar($texto), $q, $existentes, $marcou);
                if ($cards !== null) {
                    return $cards;
                }
                Log::warning("Gemini ({$model}) devolveu cards inválidos do Onde erro (questão {$q->id})");
            } catch (Throwable $e) {
                GeminiCota::falhou($model, $apiKey, $e);
                Log::warning("Gemini ({$model}) exceção nos cards do Onde erro (questão {$q->id}): " . $e->getMessage());
            }
        }

        return null;
    }

    /** A alternativa que o aluno marcou da última vez que errou: no app ou, sem tentativa no app, no TEC. */
    public static function marcouErrado(MaterialQuestao $q): ?string
    {
        $app = MaterialTentativa::where('questao_id', $q->id)->where('acertou', false)
            ->latest('created_at')->value('resposta');
        $letra = $app ?: (preg_match('/No TEC você marcou ([A-E])\b/u', (string) $q->comentario, $x) ? $x[1] : null);

        return $letra !== null && strtoupper($letra) !== strtoupper((string) $q->gabarito) ? strtoupper($letra) : null;
    }

    /** @param list<array{id:int,frente:string}> $existentes */
    public static function prompt(MaterialQuestao $q, array $existentes = []): string
    {
        $ce = $q->tipo === 'CE';
        $p = ComentarioGemini::dados($q);

        $marcou = self::marcouErrado($q);
        if ($marcou !== null) {
            $p .= $ce
                ? "\nNA ÚLTIMA TENTATIVA o aluno respondeu " . ($marcou === 'C' ? 'CERTO' : 'ERRADO') . " e errou.\n"
                : "\nNA ÚLTIMA TENTATIVA o aluno marcou a alternativa {$marcou} e errou: ela é o card \"armadilha\".\n";
        }

        $trechos = collect($q->trechos_errados ?? [])->filter(fn ($i) => is_array($i) && !empty($i['motivo']));
        if ($trechos->isNotEmpty()) {
            $p .= "\nO QUE TORNA CADA ALTERNATIVA ERRADA (já analisado):\n"
                . $trechos->map(fn ($i, $k) => ($k === 'enunciado' ? 'Item' : "{$k})") . ' ' . $i['motivo']
                    . (!empty($i['corrigida']) ? ' | Versão correta: ' . $i['corrigida'] : ''))->implode("\n") . "\n";
        }

        $oficial = trim(HtmlComentario::texto($q->comentario_html));
        if ($oficial !== '') {
            $p .= "\nCOMENTÁRIO DA QUESTÃO (referência):\n" . mb_substr($oficial, 0, 3000) . "\n";
        }
        $meu = trim(HtmlComentario::texto($q->meu_comentario));
        if ($meu !== '') {
            $p .= "\nANOTAÇÕES DO PRÓPRIO ALUNO (mostram como ele pensa; corrija se estiverem erradas):\n" . mb_substr($meu, 0, 2000) . "\n";
        }

        if ($existentes) {
            $p .= "\nCARDS EXISTENTES DESTE ASSUNTO (não repita):\n"
                . collect($existentes)->take(60)->map(fn ($c) => "#{$c['id']}: " . mb_substr(trim($c['frente']), 0, 200))->implode("\n") . "\n";
        }

        return $p . "\nGere os flashcards desta questão.";
    }

    public static function decodificar(string $texto): mixed
    {
        $limpo = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($texto));

        return json_decode((string) $limpo, true);
    }

    /**
     * Confere e normaliza a resposta do Gemini. Descarta card malformado, corrige o tipo pela
     * resposta, garante que a "armadilha" de ME é a alternativa que o aluno marcou ($marcou) e
     * aplica o limite por prioridade. Null se nada aproveitável (nem duplicados).
     *
     * @param  list<array{id:int,frente:string}>  $existentes
     */
    public static function validar(mixed $json, MaterialQuestao $q, array $existentes = [], ?string $marcou = null): ?array
    {
        $lista = is_array($json) ? ($json['cards'] ?? (array_is_list($json) ? $json : null)) : null;
        if (!is_array($lista)) {
            return null;
        }
        $idsExistentes = array_map(fn ($c) => (int) $c['id'], $existentes);
        $letras = $q->tipo === 'CE' ? [] : collect($q->alternativas ?? [])->pluck('letra')->map(fn ($l) => strtoupper((string) $l))->all();

        $cards = [];
        foreach ($lista as $c) {
            if (!is_array($c)) {
                continue;
            }
            $dup = isset($c['duplicado_de']) && is_numeric($c['duplicado_de']) ? (int) $c['duplicado_de'] : null;
            if ($dup !== null && in_array($dup, $idsExistentes, true)) {
                $cards[] = ['tipo' => 'basico', 'papel' => self::papel($c['papel'] ?? null), 'letra' => null, 'frente' => '', 'resposta' => '', 'verso' => '', 'dica' => null, 'duplicado_de' => $dup];

                continue;
            }
            $frente = self::texto($c['frente'] ?? '');
            $resposta = self::texto($c['resposta'] ?? '');
            $verso = self::texto($c['verso'] ?? '');
            if ($frente === '' || $resposta === '' || $verso === '') {
                continue;
            }
            $ce = self::certoErrado($resposta);
            $letra = strtoupper(trim((string) ($c['letra'] ?? '')));
            $dica = self::texto($c['dica'] ?? '');
            $cards[] = [
                'tipo' => $ce !== null ? 'certo_errado' : 'basico',
                'papel' => self::papel($c['papel'] ?? null),
                'letra' => in_array($letra, $letras, true) ? $letra : null,
                'frente' => mb_substr($frente, 0, 1000),
                'resposta' => $ce ?? mb_substr($resposta, 0, 300),
                'verso' => mb_substr($verso, 0, 2000),
                'dica' => $dica !== '' && mb_strtolower($dica) !== 'null' ? mb_substr($dica, 0, 300) : null,
                'duplicado_de' => null,
            ];
        }
        if (!$cards) {
            return null;
        }

        // Em ME, só a alternativa marcada é "armadilha"; outra letra marcada assim vira distratora.
        if ($q->tipo !== 'CE') {
            foreach ($cards as &$c) {
                if ($c['duplicado_de'] !== null || $c['letra'] === null) {
                    continue;
                }
                if ($marcou !== null && $c['letra'] === $marcou) {
                    $c['papel'] = 'armadilha';
                } elseif ($c['papel'] === 'armadilha' && $c['letra'] !== strtoupper((string) $q->gabarito)) {
                    $c['papel'] = 'distratora';
                }
            }
            unset($c);
        }

        // Limite por prioridade, mantendo a ordem original entre os que ficam.
        $novos = array_keys(array_filter($cards, fn ($c) => $c['duplicado_de'] === null));
        if (count($novos) > self::MAX_CARDS) {
            usort($novos, fn ($a, $b) => [self::PRIORIDADE[$cards[$a]['papel']], $a] <=> [self::PRIORIDADE[$cards[$b]['papel']], $b]);
            foreach (array_slice($novos, self::MAX_CARDS) as $i) {
                unset($cards[$i]);
            }
        }

        return array_values($cards);
    }

    private static function papel(mixed $p): string
    {
        $p = mb_strtolower(trim((string) $p));

        return in_array($p, self::PAPEIS, true) ? $p : 'ideia';
    }

    private static function certoErrado(string $resposta): ?string
    {
        $r = mb_strtolower(trim($resposta, " .!\t\n"));

        return match (true) {
            in_array($r, ['certo', 'c', 'correto', 'verdadeiro', 'v'], true) => 'Certo',
            in_array($r, ['errado', 'e', 'incorreto', 'falso', 'f'], true) => 'Errado',
            default => null,
        };
    }

    private static function texto(mixed $v): string
    {
        return is_string($v) ? trim(preg_replace('/[ \t]+/u', ' ', $v)) : '';
    }
}
