<?php

namespace App\Models\Concursos;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma revisão guiada: a orientação (da Guruja ou colada) em passos, cada um com o tipo que decide a
 * ferramenta mostrada (refazer, material, glossário, lado a lado...), e o que já foi feito.
 */
class RevisaoGuiada extends ConcursosModel
{
    protected $table = 'revisoes_guiadas';

    protected $casts = [
        'passos' => 'array',
        'feitos' => 'array',
        'guruja_concluido' => 'boolean',
        'concluida_em' => 'datetime',
        'sugestoes' => 'array',
        'notas' => 'array',
        'sugestoes_em' => 'datetime',
    ];

    /** tipo => [rótulo curto, ícone] */
    public const TIPOS = [
        'antes' => ['Antes de refazer', '👀'],
        'refazer' => ['Refazer os erros', '↻'],
        'material' => ['Material teórico', '📘'],
        'comentario' => ['Comentários', '💬'],
        'glossario' => ['Glossário', '📖'],
        'lado_a_lado' => ['Lado a lado', '⚖️'],
        'pegadinha' => ['O detalhe que pegou', '🔎'],
        'tempo' => ['Tempo de prova', '⏱'],
        'praticar' => ['Praticar mais', '➕'],
        'livre' => ['Passo', '•'],
    ];

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /**
     * Revisão guiada de cada caderno da matéria do usuário logado (a aberta, senão a mais nova), para os
     * atalhos no caderno e na questão. Uma consulta por matéria por requisição.
     *
     * @return array<string, self> caderno_tec => revisão
     */
    public static function porCaderno(int $materialId): array
    {
        $userId = auth()->id();
        if (!$userId) {
            return [];
        }

        // Guardado na requisição atual (não em estático: num processo longo ou nos testes ficaria velho).
        $memo = request()->attributes;
        $chave = "revisoes-guiadas:{$userId}:{$materialId}";
        if (!$memo->has($chave)) {
            $memo->set($chave, self::where('user_id', $userId)->where('material_id', $materialId)
                ->whereNotNull('caderno_tec')
                ->orderByRaw('concluida_em is null')->orderBy('id')->get()
                ->keyBy('caderno_tec')->all()); // a última vence: abertas por último, e entre elas a mais nova
        }

        return $memo->get($chave);
    }

    public function feito(int $i): bool
    {
        return (bool) ($this->feitos[$i] ?? false);
    }

    public function progresso(): array
    {
        $n = count($this->passos ?? []);
        $f = collect(range(0, max(0, $n - 1)))->filter(fn ($i) => $n && $this->feito($i))->count();

        return ['feitos' => $f, 'total' => $n];
    }

    /**
     * Quebra a orientação em contexto + passos. Aceita o HTML da Guruja (<ol><li>) ou texto colado
     * ("1. … 2. …", um por linha).
     *
     * @return array{antes: string, passos: list<array{texto:string,tipo:string}>, depois: string}
     */
    public static function interpretar(string $instrucao): array
    {
        $limpa = fn (string $h) => trim(preg_replace('/[ \t]+/u', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>', '<br />'], "\n", $h)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        if (preg_match('/<ol[^>]*>(.*?)<\/ol>/isu', $instrucao, $ol, PREG_OFFSET_CAPTURE)) {
            preg_match_all('/<li[^>]*>(.*?)<\/li>/isu', $ol[1][0], $lis);
            $itens = array_map($limpa, $lis[1]);
            $antes = $limpa(substr($instrucao, 0, $ol[0][1]));
            $depois = $limpa(substr($instrucao, $ol[0][1] + strlen($ol[0][0])));
        } else {
            $texto = $limpa($instrucao);
            $partes = preg_split('/(?:^|\n)\s*\d{1,2}\s*[.)\-–]\s+/u', $texto);
            $antes = trim(array_shift($partes) ?? '');
            $itens = array_map(fn ($p) => trim(preg_replace('/\s+/u', ' ', $p)), $partes);
            $depois = '';
            if ($itens === [] && $antes !== '') { // sem numeração: cada linha é um passo
                $itens = array_values(array_filter(array_map('trim', preg_split('/\n+/u', $antes))));
                $antes = '';
            }
        }

        return [
            'antes' => $antes,
            'passos' => array_values(array_map(fn ($t) => ['texto' => $t, 'tipo' => self::tipoDo($t)], array_filter($itens, fn ($t) => $t !== ''))),
            'depois' => $depois,
        ];
    }

    /** Que ferramenta serve a este passo, pelas palavras dele. A ordem importa: o mais específico primeiro. */
    public static function tipoDo(string $passo): string
    {
        $t = mb_strtolower($passo);
        $tem = fn (string ...$ps) => collect($ps)->contains(fn ($p) => str_contains($t, $p));

        return match (true) {
            $tem('glossário', 'glossario') => 'glossario',
            $tem('lado a lado') => 'lado_a_lado',
            $tem('antes de refazer') => 'antes',
            $tem('tempo de prova', 'com pressa') => 'tempo',
            $tem('aprofundamento', 'praticar mais') => 'praticar',
            $tem('palavra ou o trecho', 'pegadinha', 'passaram batido', 'reescrev', 'etapa por etapa', 'palavras que levaram') => 'pegadinha',
            $tem('refaça', 'refazer') => 'refazer',
            $tem('comentário do professor', 'fórum', 'comentário das questões') => 'comentario',
            $tem('material', 'anotações', 'resumo') => 'material',
            default => 'livre',
        };
    }
}
