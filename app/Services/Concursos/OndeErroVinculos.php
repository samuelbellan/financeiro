<?php

namespace App\Services\Concursos;

use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialQuestao;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Vínculo entre os capítulos do diário de erros (questões de um assunto do TEC) e o capítulo de
 * teoria do mesmo assunto (material_capitulos.teoria_id). A aba "Onde erro" da teoria junta os
 * cards dos vinculados. A sugestão procura as palavras do título do capítulo do diário no texto
 * de cada teoria do livro e fica com a melhor (o aluno confirma).
 */
class OndeErroVinculos
{
    /** Nota mínima (0 a 1) da melhor teoria para sugerir o vínculo. */
    public const LIMIAR = 0.45;

    /** Palavras que não dizem o assunto. */
    private const VAZIAS = [
        'das', 'dos', 'nas', 'nos', 'pela', 'pelo', 'para', 'com', 'sem', 'sobre', 'entre', 'que', 'uma', 'por',
        'art', 'arts', 'lei', 'leis', 'questoes', 'questao', 'mescladas', 'mesclados', 'topicos', 'topico',
        'direito', 'tributario', 'tributaria', 'tributarios', 'tributarias', 'tributos', 'tributo', 'geral', 'gerais',
        'disposicoes', 'jurisprudencia', 'tribunais', 'superiores', 'conceito', 'conceitos', 'expert', 'resumo',
        'complementar', 'ordinaria', 'federal', 'constituicao', '1988', 'ctn', 'cf',
    ];

    /** Ids dos capítulos que a aba do capítulo junta: ele mesmo e os vinculados a ele. */
    public function capitulosDaAba(MaterialCapitulo $cap): array
    {
        return array_merge([$cap->id], MaterialCapitulo::where('teoria_id', $cap->id)->orderBy('ordem')->orderBy('id')->pluck('id')->all());
    }

    /** @var array<int, array> índice de teoria por livro (no mesmo pedido) */
    private array $indices = [];

    /**
     * Capítulos do mesmo livro que têm questões, com o vínculo atual e a sugestão: cada capítulo do
     * diário é sugerido para a teoria cujo texto mais cobre as palavras do título dele (TF-IDF entre
     * as teorias do livro), e só se esta teoria for a melhor delas.
     *
     * @return Collection<int, array{id:int,titulo:string,questoes:int,erradas:int,vinculado:bool,vinculado_a:?string,nota:float,sugerido:bool}>
     */
    public function candidatos(MaterialCapitulo $teoria): Collection
    {
        $contagem = MaterialQuestao::where('material_id', $teoria->material_id)->whereNotNull('capitulo_id')
            ->selectRaw("capitulo_id, count(*) as n, sum(case when resultado_tec = 'errada' then 1 else 0 end) as erradas")
            ->groupBy('capitulo_id')->get()->keyBy('capitulo_id');
        $caps = MaterialCapitulo::where('material_id', $teoria->material_id)->whereIn('id', $contagem->keys())
            ->where('id', '!=', $teoria->id)->orderBy('ordem')->orderBy('id')->get(['id', 'titulo', 'teoria_id']);
        $comVinculados = MaterialCapitulo::whereIn('teoria_id', $caps->pluck('id'))->distinct()->pluck('teoria_id')->flip();
        $titulos = MaterialCapitulo::whereIn('id', $caps->pluck('teoria_id')->filter()->unique())->pluck('titulo', 'id');
        $indice = $this->indice($teoria->material_id);

        return $caps->reject(fn ($c) => $comVinculados->has($c->id) || isset($indice['docs'][$c->id])) // teorias não viram filhas
            ->map(function ($c) use ($contagem, $titulos, $teoria, $indice) {
                [$melhor, $notas] = self::melhorTeoria(self::palavras($c->titulo), $indice);
                $nota = $notas[$teoria->id] ?? 0.0;

                return [
                    'id' => (int) $c->id,
                    'titulo' => $c->titulo,
                    'questoes' => (int) $contagem[$c->id]->n,
                    'erradas' => (int) $contagem[$c->id]->erradas,
                    'vinculado' => (int) $c->teoria_id === $teoria->id,
                    'vinculado_a' => $c->teoria_id && (int) $c->teoria_id !== $teoria->id ? ($titulos[$c->teoria_id] ?? null) : null,
                    'nota' => round($nota, 2),
                    'sugerido' => !$c->teoria_id && $melhor === $teoria->id && $nota >= self::LIMIAR,
                ];
            })
            ->sortBy([fn ($a, $b) => $b['vinculado'] <=> $a['vinculado'], fn ($a, $b) => $b['sugerido'] <=> $a['sugerido'], fn ($a, $b) => $b['nota'] <=> $a['nota']])
            ->values();
    }

    /**
     * Teorias do livro (capítulos com texto de teoria): frequência das palavras (título vale 5x) e IDF.
     *
     * @return array{docs: array<int, array<string, int>>, idf: array<string, float>}
     */
    public function indice(int $materialId): array
    {
        if (isset($this->indices[$materialId])) {
            return $this->indices[$materialId];
        }
        $documento = app(\App\Services\Concursos\Livro\Documento::class);
        $docs = [];
        foreach (MaterialCapitulo::where('material_id', $materialId)->get(['id', 'titulo', 'texto', 'conteudo']) as $c) {
            if (str_word_count((string) $c->texto) < 150 || !$documento->temTeoria($c->conteudo)) {
                continue;
            }
            $tf = array_count_values(self::tokens($c->texto));
            foreach (self::palavras($c->titulo) as $p) {
                $tf[$p] = ($tf[$p] ?? 0) + 5;
            }
            $docs[$c->id] = $tf;
        }
        $n = max(1, count($docs));
        $df = [];
        foreach ($docs as $tf) {
            foreach (array_keys($tf) as $p) {
                $df[$p] = ($df[$p] ?? 0) + 1;
            }
        }
        $idf = array_map(fn ($d) => log(1 + $n / $d), $df);

        return $this->indices[$materialId] = ['docs' => $docs, 'idf' => $idf];
    }

    /**
     * Para as palavras do título de um capítulo do diário: a teoria escolhida é a de maior
     * densidade das palavras no texto (IDF × log da frequência por mil palavras, título conta 5x);
     * a nota (0 a 1) é a cobertura dela, ponderada pelo IDF (3 ocorrências já contam inteiro).
     *
     * @param  list<string>  $palavras
     * @return array{0: ?int, 1: array<int, float>}  [id da melhor teoria, cobertura por teoria]
     */
    public static function melhorTeoria(array $palavras, array $indice): array
    {
        $palavras = array_values(array_filter($palavras, fn ($p) => isset($indice['idf'][$p])));
        $peso = array_sum(array_map(fn ($p) => $indice['idf'][$p], $palavras));
        if (!$palavras || $peso <= 0) {
            return [null, []];
        }
        $cobertura = [];
        $densidade = [];
        foreach ($indice['docs'] as $id => $tf) {
            $total = max(1, array_sum($tf));
            $c = $d = 0.0;
            foreach ($palavras as $p) {
                $f = $tf[$p] ?? 0;
                $c += $indice['idf'][$p] * min(1.0, $f / 3);
                $d += $indice['idf'][$p] * log(1 + 1000 * $f / $total);
            }
            $cobertura[$id] = $c / $peso;
            $densidade[$id] = $d;
        }
        arsort($densidade);

        return [array_key_first($densidade), $cobertura];
    }

    /**
     * Grava os vínculos da teoria: os ids passam a apontar para ela; os que apontavam e saíram da
     * lista ficam sem vínculo. Só capítulos com questões do mesmo livro, que não sejam ela, outra
     * teoria nem teoria de outros. Vínculos vindos de outro livro (feitos por script, ex.: os livros
     * de TI apontando para a teoria do livro "TI") não aparecem no seletor e por isso ficam intactos.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function vincular(MaterialCapitulo $teoria, array $ids): array
    {
        $validos = $this->candidatos($teoria)->pluck('id')->intersect($ids)->values()->all();
        MaterialCapitulo::where('teoria_id', $teoria->id)->where('material_id', $teoria->material_id)
            ->whereNotIn('id', $validos)->update(['teoria_id' => null]);
        if ($validos) {
            MaterialCapitulo::whereIn('id', $validos)->update(['teoria_id' => $teoria->id]);
        }

        return $validos;
    }

    /** Palavras distintas que dizem o assunto. @return list<string> */
    public static function palavras(?string $texto): array
    {
        return array_values(array_unique(self::tokens($texto)));
    }

    /** Todas as palavras (com repetição), sem acento e sem as vazias. @return list<string> */
    public static function tokens(?string $texto): array
    {
        $t = Str::lower(Str::ascii((string) $texto));
        preg_match_all('/[a-z0-9]{3,}/', $t, $m);

        return array_values(array_diff($m[0], self::VAZIAS));
    }
}
