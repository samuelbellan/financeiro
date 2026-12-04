<?php

namespace App\Services\Concursos\Leis;

use PDO;
use RuntimeException;

/**
 * Índice de pesquisa das normas federais da cópia local do acervo (E:\leis): número, ano, data,
 * título e ementa de cada arquivo, num SQLite com FTS5 em storage/app. É só cache, refeito por
 * `php artisan concursos:indexar-leis` sempre que o acervo for atualizado.
 *
 * Cada sigla dinâmica (lei6404, dec1234...) aparece uma vez só, apontando para o mesmo arquivo que
 * AcervoLeis::dinamica() abre (o mais recente quando o número se repete em épocas diferentes).
 */
class IndiceLeis
{
    /** Prefixo da sigla → peso na ordenação (leis antes de decretos, que são a maioria do acervo). */
    private const PESO = ['lei' => 0, 'lcp' => 0, 'emc' => 1, 'del' => 2, 'mpv' => 3, 'dec' => 4];

    /** Palavras da busca que indicam o tipo da norma. */
    private const TIPOS_DIGITADOS = [
        'lei' => 'lei', 'lc' => 'lcp', 'lcp' => 'lcp', 'decreto' => 'dec', 'dec' => 'dec',
        'dl' => 'del', 'del' => 'del', 'decretolei' => 'del', 'ec' => 'emc', 'emc' => 'emc', 'mp' => 'mpv', 'mpv' => 'mpv',
    ];

    private ?PDO $pdo = null;

    public function __construct(private AcervoLeis $acervo)
    {
    }

    public function arquivo(): string
    {
        return storage_path('app' . DIRECTORY_SEPARATOR . 'concursos' . DIRECTORY_SEPARATOR . 'leis-indice.sqlite');
    }

    public function existe(): bool
    {
        return is_file($this->arquivo());
    }

    /**
     * Lê o cabeçalho de todos os .md das pastas federais e grava um índice novo (troca o arquivo
     * só no fim, então a busca continua funcionando enquanto indexa).
     *
     * @param  callable(string $tipo, int $feitos): void|null  $progresso
     * @return int normas indexadas
     */
    public function reconstruir(?callable $progresso = null): int
    {
        $raiz = $this->acervo->raizLocal();
        if (!$raiz) {
            throw new RuntimeException('Cópia local do acervo não configurada (CONCURSOS_LEIS_LOCAL).');
        }
        @mkdir(dirname($this->arquivo()), 0775, true);
        $tmp = $this->arquivo() . '.novo';
        @unlink($tmp);

        $pdo = new PDO('sqlite:' . $tmp);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA journal_mode = OFF; PRAGMA synchronous = OFF;');
        $pdo->exec('CREATE TABLE normas (id INTEGER PRIMARY KEY, sigla TEXT NOT NULL UNIQUE, tipo TEXT NOT NULL, peso INTEGER NOT NULL,
            numero INTEGER NOT NULL, ano INTEGER, data TEXT, titulo TEXT, ementa TEXT, revogada INTEGER NOT NULL DEFAULT 0, path TEXT NOT NULL)');
        // Sem conteúdo guardado (content=''): o começo do texto só entra no índice, para achar a lei por
        // palavras que não estão na ementa (ex.: "sociedade anônima" na Lei 6.404).
        $pdo->exec("CREATE VIRTUAL TABLE normas_fts USING fts5(titulo, ementa, inicio, content='', tokenize='unicode61 remove_diacritics 2')");
        $fts = $pdo->prepare('INSERT INTO normas_fts (rowid, titulo, ementa, inicio) VALUES (?,?,?,?)');

        // Texto de cada artigo (sem decretos, que são 3/4 do acervo e quase não caem em prova), para
        // achar a lei a partir de um trecho colado. norma = chave para abrir (catálogo ou sigla dinâmica).
        $pdo->exec('CREATE TABLE artigos (id INTEGER PRIMARY KEY, norma TEXT NOT NULL, ancora TEXT NOT NULL, rotulo TEXT, texto TEXT NOT NULL)');
        $pdo->exec("CREATE VIRTUAL TABLE artigos_fts USING fts5(texto, content='artigos', content_rowid='id', tokenize='unicode61 remove_diacritics 2')");
        $art = $pdo->prepare('INSERT INTO artigos (norma, ancora, rotulo, texto) VALUES (?,?,?,?)');
        $indexados = [];

        $ins = $pdo->prepare('INSERT INTO normas (sigla, tipo, peso, numero, ano, data, titulo, ementa, revogada, path) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $total = 0;
        foreach (AcervoLeis::TIPOS_FEDERAIS as $tipo => [$pasta, $arq]) {
            // Mesmo critério de AcervoLeis::dinamica(): por número, fica o arquivo de nome maior (data mais recente).
            $porNumero = [];
            foreach (glob($raiz . "/federal/{$pasta}/*/{$arq}-*.md") ?: [] as $f) {
                if (preg_match('/' . preg_quote($arq, '/') . '-(\d+)-(\d{4})-\d{2}-\d{2}\.md$/', $f, $m)
                    && strcmp(basename($f), basename($porNumero[$m[1]] ?? '')) > 0) {
                    $porNumero[$m[1]] = $f;
                }
            }
            $pdo->beginTransaction();
            $feitos = 0;
            foreach ($porNumero as $numero => $f) {
                $sigla = $tipo . ((int) $numero);
                $arquivo = $this->acervo->caminhoOverride($sigla) ?? $f;
                [$meta, $inicio] = $this->cabecalho($arquivo);
                preg_match('/-(\d{4})-(\d{2})-(\d{2})\.md$/', $f, $d);
                $rel = ltrim(substr(str_replace('\\', '/', $f), strlen(str_replace('\\', '/', $raiz))), '/');
                $ins->execute([
                    $sigla, $tipo, self::PESO[$tipo], (int) $numero, (int) $d[1], "{$d[1]}-{$d[2]}-{$d[3]}",
                    $meta['titulo'] ?? null, $meta['ementa'] ?? null, ($meta['revogada'] ?? '') === 'true' ? 1 : 0, $rel,
                ]);
                $fts->execute([$pdo->lastInsertId(), $meta['titulo'] ?? '', $meta['ementa'] ?? '', $inicio]);
                if ($tipo !== 'dec') {
                    $this->indexarArtigos($art, $arquivo, $rel, $sigla);
                    $indexados[$rel] = true;
                }
                $total++;
                if (++$feitos % 2000 === 0 && $progresso) {
                    $progresso($tipo, $feitos);
                }
            }
            $pdo->commit();
            if ($progresso) {
                $progresso($tipo, $feitos);
            }
        }
        // Leis do catálogo fora das pastas federais (a Constituição, na raiz do acervo).
        $pdo->beginTransaction();
        foreach ($this->acervo->catalogo() as $chave => $item) {
            $path = $item['path'];
            if (isset($indexados[$path])) {
                continue;
            }
            $f = $this->acervo->caminhoOverride($chave) ?? ($raiz . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path));
            if (is_file($f)) {
                $this->indexarArtigos($art, $f, $path, null);
                $indexados[$path] = true;
            }
        }
        $pdo->commit();
        if ($progresso) {
            $progresso('artigos', (int) $pdo->query('SELECT COUNT(*) FROM artigos')->fetchColumn());
        }
        $pdo->exec("INSERT INTO artigos_fts(artigos_fts) VALUES('rebuild')");
        $pdo->exec('CREATE INDEX normas_numero ON normas(numero); CREATE INDEX normas_ano ON normas(ano);');
        $ins = $fts = $art = $pdo = null; // statements abertos seguram o arquivo no Windows

        $this->pdo = null;
        if (is_file($this->arquivo()) && !@unlink($this->arquivo())) {
            throw new RuntimeException('Não consegui substituir o índice antigo (arquivo em uso?).');
        }
        rename($tmp, $this->arquivo());

        return $total;
    }

    /**
     * Pesquisa por número ("6404", "6.404/1976", "lei 6404"), ano ("1976", "lc 2003") e/ou palavras
     * da ementa ("sociedades por ações"). Combina tudo o que for digitado.
     *
     * @return list<array{chave: string, sigla: string, nome: string, ementa: ?string, data: ?string, revogada: bool}>
     */
    public function pesquisar(string $q, int $limite = 30): array
    {
        if (!$this->existe()) {
            return [];
        }
        $texto = mb_strtolower(trim($q));
        $texto = strtr($texto, [
            'decreto-lei' => 'decretolei', 'decreto lei' => 'decretolei', 'lei complementar' => 'lc',
            'medida provisória' => 'mp', 'medida provisoria' => 'mp', 'emenda constitucional' => 'ec',
            'n.º' => ' ', 'nº' => ' ', 'n°' => ' ',
        ]);
        // "6.404" → "6404"; "6404/1976" → número + ano
        $texto = preg_replace('/(?<=\d)\.(?=\d{3}\b)/', '', $texto);

        $tipo = null;
        $numeros = [];
        $palavras = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', $texto, -1, PREG_SPLIT_NO_EMPTY) as $t) {
            $sem = $this->semAcento($t);
            if (ctype_digit($t)) {
                $numeros[] = (int) $t;
            } elseif (!$tipo && isset(self::TIPOS_DIGITADOS[$sem])) {
                $tipo = self::TIPOS_DIGITADOS[$sem];
            } elseif (preg_match('/^(lei|lc|lcp|dec|dl|del|ec|emc|mp|mpv)(\d+)$/', $sem, $m)) {
                $tipo = self::TIPOS_DIGITADOS[$m[1]];
                $numeros[] = (int) $m[2];
            } elseif (mb_strlen($t) >= 3) {
                $palavras[] = $sem;
            }
        }

        $where = [];
        $args = [];
        if ($tipo) {
            $where[] = 'n.tipo = ?';
            $args[] = $tipo;
        }
        // Dois números: um é o ano (o de 4 dígitos entre 1800 e o ano atual, de preferência o último).
        $ehAno = fn (int $n) => $n >= 1800 && $n <= (int) date('Y') + 1;
        if (count($numeros) >= 2) {
            $ano = null;
            foreach (array_reverse($numeros, true) as $i => $n) {
                if ($ehAno($n)) {
                    $ano = $n;
                    unset($numeros[$i]);
                    break;
                }
            }
            if ($ano) {
                $where[] = 'n.ano = ?';
                $args[] = $ano;
            }
            $where[] = 'n.numero = ?';
            $args[] = (int) reset($numeros);
        } elseif (count($numeros) === 1) {
            $n = $numeros[0];
            // Um número só: pode ser o número da norma ou o ano dela.
            $where[] = $ehAno($n) ? '(n.numero = ? OR n.ano = ?)' : 'n.numero = ?';
            array_push($args, ...($ehAno($n) ? [$n, $n] : [$n]));
        }
        $limite = max(1, min(100, $limite));
        $numeroExato = count($numeros) === 1 ? 'CASE WHEN n.numero = ' . (int) $numeros[0] . ' THEN 0 ELSE 1 END, ' : '';
        if (!$palavras) {
            if (!$where) {
                return [];
            }
            $st = $this->pdo()->prepare('SELECT n.* FROM normas n WHERE ' . implode(' AND ', $where)
                . " ORDER BY {$numeroExato}n.peso, n.revogada, n.data DESC LIMIT {$limite}");
            $st->execute($args);

            return array_map(fn ($r) => $this->formatar($r), $st->fetchAll(PDO::FETCH_ASSOC));
        }

        // Com palavras: o FTS traz candidatos e a ordem final sai de reordenarPorNome().
        $match = implode(' ', array_map(fn ($p) => '"' . str_replace('"', '', $p) . '"*', $palavras));
        // Dois lotes: as leis mais relevantes e as normas de qualquer tipo mais relevantes (senão um
        // decreto-lei como o Código Penal fica de fora quando muitas leis citam as mesmas palavras).
        $linhas = [];
        foreach (['n.peso, ' => 300, '' => 300] as $antes => $qtd) {
            $st = $this->pdo()->prepare('SELECT n.* FROM normas n JOIN normas_fts ON normas_fts.rowid = n.id AND normas_fts MATCH ?'
                . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
                . " ORDER BY {$antes}bm25(normas_fts, 2.0, 10.0, 1.0) LIMIT {$qtd}");
            $st->execute([$match, ...$args]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $linhas[$r['id']] ??= $r;
            }
        }
        $linhas = $this->reordenarPorNome(array_values($linhas), $palavras, $numeros[0] ?? null);

        return array_map(fn ($r) => $this->formatar($r), array_slice($linhas, 0, $limite));
    }

    /**
     * Quem pesquisa "código civil" quer a lei que É o código, não as dezenas que o alteram: ementa
     * com as palavras na ordem digitada vale mais, ementa curta vale mais e "Altera/Acrescenta..."
     * vale menos. Leis antes de decretos e vigentes antes de revogadas continuam valendo.
     */
    private function reordenarPorNome(array $linhas, array $palavras, ?int $numero): array
    {
        $frase = implode(' ', $palavras);
        $pontuar = function (array $r) use ($palavras, $frase, $numero): float {
            $ementa = $this->normalizar($r['ementa'] ?? '');
            $p = 0.0;
            if ($numero !== null && (int) $r['numero'] === $numero) {
                $p += 100;
            }
            if (preg_match('/\b' . preg_quote($frase, '/') . '/', $ementa)) {
                $p += 40;
            }
            // A ementa é o próprio nome: "Código Penal.", "Institui o Código Civil.", "Código de Processo Penal."
            if (preg_match('/\b' . preg_quote($frase, '/') . '\b/', $ementa)
                && substr_count($ementa, ' ') + 1 <= count($palavras) + 3) {
                $p += 50;
            }
            $naEmenta = count(array_filter($palavras, fn ($w) => preg_match('/\b' . preg_quote($w, '/') . '/', $ementa)));
            $p += 20 * $naEmenta / count($palavras);
            if (preg_match('/^(altera|acrescenta|acresce|da nova redacao|modifica|revoga|prorroga|inclui|insere|retifica|regulamenta|promulga)\b/', $ementa)) {
                $p -= 25;
            } elseif (preg_match('/\b(altera|acrescenta|revoga)\b/', $ementa)) {
                $p -= 12;
            }
            $p -= min(15, mb_strlen($ementa) / 40); // ementa curta: a lei trata disso e só disso
            $p -= 4 * (int) $r['peso'] + 8 * (int) $r['revogada'];

            return $p;
        };
        foreach ($linhas as $i => &$r) {
            $r['_p'] = $pontuar($r) - $i / 1000; // empate: mantém a ordem do bm25
        }
        unset($r);
        usort($linhas, fn ($a, $b) => $b['_p'] <=> $a['_p']);

        return $linhas;
    }

    private function normalizar(string $s): string
    {
        $s = mb_strtolower($s);
        $s = strtr($s, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c']);

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
    }

    /**
     * Artigos que contêm um trecho colado/digitado: primeiro a frase exata (sem acento e pontuação);
     * se nada bater, todos os termos em qualquer ordem dentro do mesmo artigo.
     *
     * @return list<array{chave: string, sigla: string, nome: string, ancora: string, rotulo: ?string, trecho: string}>
     */
    public function pesquisarTrecho(string $q, int $limite = 8): array
    {
        if (!$this->existe()) {
            return [];
        }
        $palavras = array_slice(preg_split('/\s+/', $this->normalizar($q), -1, PREG_SPLIT_NO_EMPTY), 0, 40);
        if (count($palavras) < 3) {
            return [];
        }
        $termos = array_values(array_filter($palavras, fn ($p) => mb_strlen($p) >= 3));
        $tentativas = ['"' . implode(' ', $palavras) . '"'];
        if (count($termos) >= 2) {
            $tentativas[] = implode(' ', array_map(fn ($p) => '"' . $p . '"', $termos));
        }
        $st = $this->pdo()->prepare("SELECT a.norma, a.ancora, a.rotulo, snippet(artigos_fts, 0, char(1), char(2), '…', 32) AS trecho
            FROM artigos_fts JOIN artigos a ON a.id = artigos_fts.rowid WHERE artigos_fts MATCH ? ORDER BY rank LIMIT " . max(1, min(30, $limite)));
        $linhas = [];
        foreach ($tentativas as $match) {
            $st->execute([$match]);
            if ($linhas = $st->fetchAll(PDO::FETCH_ASSOC)) {
                break;
            }
        }
        if (!$linhas) {
            return [];
        }

        $cat = $this->acervo->catalogo();
        $normas = $this->porSiglas(array_values(array_unique(array_filter(array_column($linhas, 'norma'), fn ($n) => !isset($cat[$n])))));

        return array_map(function ($r) use ($cat, $normas) {
            $n = $cat[$r['norma']] ?? $normas[$r['norma']] ?? ['sigla' => $r['norma'], 'nome' => $r['norma']];

            return [
                'chave' => $r['norma'],
                'sigla' => $n['sigla'],
                'nome' => $n['nome'],
                'ancora' => $r['ancora'],
                'rotulo' => $r['rotulo'],
                'trecho' => $r['trecho'],
            ];
        }, $linhas);
    }

    /** Grava cada artigo do arquivo (texto sem marcação) na tabela de artigos. */
    private function indexarArtigos(\PDOStatement $art, string $arquivo, string $rel, ?string $sigla): void
    {
        $md = @file_get_contents($arquivo);
        $md = $md === false ? false : mb_scrub($md, 'UTF-8');
        if ($md === false || $md === '') {
            return;
        }
        // Chave para abrir: a do catálogo quando a lei está nele (ctn, cf, adct...), senão a sigla dinâmica.
        $doCatalogo = collect($this->acervo->catalogo())->filter(fn ($l) => $l['path'] === $rel);
        foreach (AcervoLeis::analisar($md)['blocos'] as $b) {
            if ($b['tipo'] !== 'artigo' || !$b['ancora']) {
                continue;
            }
            $chave = $doCatalogo->filter(fn ($l) => isset($l['prefixo'])
                ? str_starts_with($b['ancora'], $l['prefixo'])
                : !str_starts_with($b['ancora'], 'adct-'))->keys()->first() ?? $sigla;
            if (!$chave) {
                continue;
            }
            $texto = trim(preg_replace('/\s+/u', ' ', preg_replace('/[*_#>|`]+/', '', $b['md'])) ?? '');
            $art->execute([$chave, $b['ancora'], $b['rotulo'], mb_substr($texto, 0, 20000)]);
        }
    }

    /** Dados para exibir normas já conhecidas pela sigla (favoritas), na ordem pedida. */
    public function porSiglas(array $siglas): array
    {
        if (!$siglas || !$this->existe()) {
            return [];
        }
        $st = $this->pdo()->prepare('SELECT * FROM normas WHERE sigla IN (' . implode(',', array_fill(0, count($siglas), '?')) . ')');
        $st->execute(array_values($siglas));

        return collect($st->fetchAll(PDO::FETCH_ASSOC))->mapWithKeys(fn ($r) => [$r['sigla'] => $this->formatar($r)])->all();
    }

    private function formatar(array $r): array
    {
        [, , $nomeTipo] = AcervoLeis::TIPOS_FEDERAIS[$r['tipo']];
        $sigla = $r['tipo'] === 'emc'
            ? "EC {$r['numero']}/{$r['ano']}"
            : $nomeTipo . ' ' . number_format((int) $r['numero'], 0, ',', '.') . '/' . $r['ano'];
        // Se a norma é uma das leis do catálogo, abre pela chave dele (ctn, lef...), onde ficam os grifos.
        $chave = $this->chaveDoCatalogo($r['path']) ?? $r['sigla'];
        $cat = $this->acervo->catalogo()[$chave] ?? null;

        return [
            'chave' => $chave,
            'sigla' => $cat['sigla'] ?? $sigla,
            'nome' => $cat['nome'] ?? $sigla,
            'ementa' => $r['ementa'],
            'data' => $r['data'],
            'revogada' => (bool) $r['revogada'],
        ];
    }

    private function chaveDoCatalogo(string $path): ?string
    {
        static $mapa = null;
        $mapa ??= collect($this->acervo->catalogo())->mapWithKeys(fn ($l, $k) => [$l['path'] => $k])->all();

        return $mapa[$path] ?? null;
    }

    /**
     * Front matter YAML simples (chave: "valor") e o começo do texto, sem marcação.
     *
     * @return array{0: array<string, string>, 1: string}
     */
    private function cabecalho(string $arquivo): array
    {
        $h = @fopen($arquivo, 'rb');
        if (!$h) {
            return [[], ''];
        }
        $ini = fread($h, 4096) ?: '';
        fclose($h);
        if (!preg_match('/\A---\r?\n(.*?)\r?\n---\r?\n?(.*)/s', $ini, $m)) {
            return [[], ''];
        }
        // fread pode cortar um caractere no meio: limpa antes da regex /u
        $inicio = trim(preg_replace('/\s+/u', ' ', preg_replace('/[#*_>|`\[\]]+/', ' ', mb_scrub($m[2], 'UTF-8'))) ?? '');
        $inicio = mb_substr($inicio, 0, 1500);
        $meta = [];
        foreach (preg_split('/\r?\n/', $m[1]) as $linha) {
            if (preg_match('/^([a-z_]+):\s*(.*)$/', $linha, $kv)) {
                $v = trim($kv[2]);
                if (strlen($v) >= 2 && $v[0] === '"' && str_ends_with($v, '"')) {
                    $v = stripcslashes(substr($v, 1, -1));
                }
                $meta[$kv[1]] = $v;
            }
        }

        return [$meta, $inicio];
    }

    private function semAcento(string $s): string
    {
        return strtolower(preg_replace('/[^a-z0-9]/i', '', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s));
    }

    private function pdo(): PDO
    {
        if (!$this->pdo) {
            $this->pdo = new PDO('sqlite:' . $this->arquivo(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        }

        return $this->pdo;
    }
}
