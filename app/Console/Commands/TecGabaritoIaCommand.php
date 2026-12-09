<?php

namespace App\Console\Commands;

use App\Services\GeminiCota;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Caderno do TEC extraído só com as questões (sem resposta e sem comentário do professor, ex.: um
 * caderno compartilhado que não deu para salvar): o Gemini resolve cada questão sem gabarito e a
 * letra vai para o campo "gabaritoIa" do JSON. O converter_tec.py usa esse campo quando não acha
 * gabarito oficial e avisa no comentário da questão que o gabarito é do Gemini (conferir).
 *   php artisan concursos:tec-gabarito-ia storage/concursos/tec/dtrib-expert/<arquivo>.json
 * Rode antes do concursos:tec-novos.
 */
class TecGabaritoIaCommand extends Command
{
    protected $signature = 'concursos:tec-gabarito-ia {arquivo : JSON do caderno salvo pelo receptor} {--refazer : pergunta de novo mesmo as que já têm gabaritoIa}';

    protected $description = 'Preenche com o Gemini o gabarito das questões do caderno do TEC que vieram sem gabarito.';

    private const MODELOS = ['gemini-3.5-flash', 'gemini-3.6-flash', 'gemini-3.8-flash']; // o lite erra demais o gabarito (2 de 5 no C17)

    private const SISTEMA = <<<'TXT'
Você é um professor experiente de cursinho preparatório para concursos públicos no Brasil. Resolva a questão de prova abaixo, com base na lei seca, Constituição, súmulas e jurisprudência do STF/STJ.
Responda SOMENTE com um JSON: {"gabarito": "<letra>", "certeza": "alta"|"media"|"baixa"}.
Múltipla escolha: a letra da alternativa correta (A a E). Certo/Errado: "C" ou "E".
TXT;

    public function handle(): int
    {
        $arq = $this->argument('arquivo');
        if (!is_file($arq)) {
            $this->error("Arquivo não encontrado: {$arq}");

            return self::FAILURE;
        }
        if (!GeminiCota::chaves()) {
            $this->error('Sem chave do Gemini configurada.');

            return self::FAILURE;
        }
        $dados = json_decode((string) file_get_contents($arq), true);
        $feitas = $falhas = 0;
        foreach ($dados['questoes'] as &$q) {
            if (($q['correta'] ?? null) !== null || (!$this->option('refazer') && !empty($q['gabaritoIa']))) {
                continue;
            }
            $ce = ($q['tipo'] ?? '') === 'CERTO_ERRADO';
            $r = $this->perguntar($q, $ce);
            if ($r === null) {
                $falhas++;
                $this->warn("  #{$q['id']}: o Gemini não respondeu");
                continue;
            }
            $q['gabaritoIa'] = $r['gabarito'];
            $q['gabaritoIaCerteza'] = $r['certeza'];
            $q['gabaritoIaModelo'] = $r['modelo'];
            $feitas++;
            $this->line("  {$q['pos']}. #{$q['id']}: {$r['gabarito']} (certeza {$r['certeza']}, {$r['modelo']})");
        }
        unset($q);
        file_put_contents($arq, json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        $this->info("Gabarito do Gemini: {$feitas} questões" . ($falhas ? ", {$falhas} sem resposta (rode de novo)" : '') . '.');

        return $falhas ? self::FAILURE : self::SUCCESS;
    }

    /** @return ?array{gabarito: string, certeza: string, modelo: string} */
    private function perguntar(array $q, bool $ce): ?array
    {
        $txt = fn ($h) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['<br>', '</p>'], ["\n", "\n"], (string) $h)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $p = 'QUESTÃO (' . ($ce ? 'Certo ou Errado' : 'múltipla escolha') . ') — ' . implode(' · ', array_filter([$q['banca'] ?? null, $q['ano'] ?? null, $q['orgao'] ?? null, $q['cargo'] ?? null]))
            . "\nAssunto: " . ($q['assunto'] ?? '') . "\n\n" . $txt($q['enunciado']) . "\n";
        if (!$ce) {
            foreach (array_values($q['alternativas'] ?? []) as $i => $a) {
                $p .= "\n" . chr(65 + $i) . ') ' . $txt($a);
            }
        }
        $validas = $ce ? ['C', 'E'] : array_map(fn ($i) => chr(65 + $i), array_keys(array_values($q['alternativas'] ?? [])));

        foreach (GeminiCota::tentativas(self::MODELOS) as [$modelo, $chave]) {
            try {
                $resp = Http::timeout(60)->withHeaders(['x-goog-api-key' => $chave])
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/{$modelo}:generateContent", [
                        'systemInstruction' => ['parts' => [['text' => self::SISTEMA]]],
                        'contents' => [['parts' => [['text' => $p]]]],
                        'generationConfig' => ['temperature' => 0, 'maxOutputTokens' => 16384, 'responseMimeType' => 'application/json'],
                    ]);
                if (!$resp->successful()) {
                    GeminiCota::registrar($modelo, $chave, $resp);
                    continue;
                }
                $out = '';
                foreach ($resp->json('candidates.0.content.parts') ?? [] as $part) {
                    if (empty($part['thought'])) {
                        $out .= $part['text'] ?? '';
                    }
                }
                $j = json_decode(trim($out), true);
                $g = strtoupper(trim((string) ($j['gabarito'] ?? '')));
                if (in_array($g, $validas, true)) {
                    return ['gabarito' => $g, 'certeza' => (string) ($j['certeza'] ?? '?'), 'modelo' => $modelo];
                }
            } catch (Throwable $e) {
                GeminiCota::falhou($modelo, $chave, $e);
            }
        }

        return null;
    }
}
