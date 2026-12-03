<?php

namespace App\Services\Concursos\Busca;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Concursos e processos seletivos abertos, raspados das páginas regionais do PCI Concursos e
 * geolocalizados pela cidade (ou, sem cidade, pela capital do estado) para o mapa.
 *
 * Porte em PHP da edge function `scraper-concursos` do projeto Buscar Concursos
 * (https://github.com/danielnery46/buscar-concursos), Copyright 2025 Daniel Nery Frangilo Paiva,
 * licenciado sob Apache 2.0. As coordenadas em resources/data/concursos/cidades vêm do mesmo projeto.
 *
 * O resultado fica em cache por algumas horas; se o PCI cair, serve a última lista boa.
 */
class PciConcursos
{
    private const BASE = 'https://www.pciconcursos.com.br/concursos/';

    private const REGIOES = ['nacional', 'sudeste', 'sul', 'norte', 'nordeste', 'centrooeste'];

    private const CHAVE = 'concursos.busca.pci.v1';

    private const CHAVE_ULTIMA = 'concursos.busca.pci.v1.ultima';

    private const NIVEIS = ['Fundamental', 'Médio', 'Técnico', 'Superior'];

    /** sigla => [nome, região, capital] */
    public const ESTADOS = [
        'AC' => ['Acre', 'Norte', 'Rio Branco'], 'AL' => ['Alagoas', 'Nordeste', 'Maceió'],
        'AM' => ['Amazonas', 'Norte', 'Manaus'], 'AP' => ['Amapá', 'Norte', 'Macapá'],
        'BA' => ['Bahia', 'Nordeste', 'Salvador'], 'CE' => ['Ceará', 'Nordeste', 'Fortaleza'],
        'DF' => ['Distrito Federal', 'Centro-Oeste', 'Brasília'], 'ES' => ['Espírito Santo', 'Sudeste', 'Vitória'],
        'GO' => ['Goiás', 'Centro-Oeste', 'Goiânia'], 'MA' => ['Maranhão', 'Nordeste', 'São Luís'],
        'MG' => ['Minas Gerais', 'Sudeste', 'Belo Horizonte'], 'MS' => ['Mato Grosso do Sul', 'Centro-Oeste', 'Campo Grande'],
        'MT' => ['Mato Grosso', 'Centro-Oeste', 'Cuiabá'], 'PA' => ['Pará', 'Norte', 'Belém'],
        'PB' => ['Paraíba', 'Nordeste', 'João Pessoa'], 'PE' => ['Pernambuco', 'Nordeste', 'Recife'],
        'PI' => ['Piauí', 'Nordeste', 'Teresina'], 'PR' => ['Paraná', 'Sul', 'Curitiba'],
        'RJ' => ['Rio de Janeiro', 'Sudeste', 'Rio de Janeiro'], 'RN' => ['Rio Grande do Norte', 'Nordeste', 'Natal'],
        'RO' => ['Rondônia', 'Norte', 'Porto Velho'], 'RR' => ['Roraima', 'Norte', 'Boa Vista'],
        'RS' => ['Rio Grande do Sul', 'Sul', 'Porto Alegre'], 'SC' => ['Santa Catarina', 'Sul', 'Florianópolis'],
        'SE' => ['Sergipe', 'Nordeste', 'Aracaju'], 'SP' => ['São Paulo', 'Sudeste', 'São Paulo'],
        'TO' => ['Tocantins', 'Norte', 'Palmas'],
    ];

    /** @var array<string, array<string, array{0: float, 1: float, 2: string}>> uf => nome normalizado => [lat, lon, nome] */
    private array $cidades = [];

    /**
     * @return array{atualizado: string, itens: list<array<string, mixed>>, origem: string}
     */
    public function lista(bool $forcar = false): array
    {
        if ($forcar) {
            Cache::forget(self::CHAVE);
        }

        return Cache::remember(self::CHAVE, now()->addHours(6), function () {
            try {
                $itens = $this->raspar();
            } catch (Throwable $e) {
                Log::warning('Busca de concursos: falha ao raspar o PCI', ['erro' => $e->getMessage()]);
                $itens = [];
            }
            // Raspagem muito curta = página mudou ou caiu; não troca a última lista boa por ela.
            if (count($itens) < 50 && ($ultima = Cache::get(self::CHAVE_ULTIMA))) {
                return $ultima + ['origem' => 'cache'];
            }
            $dados = ['atualizado' => now()->toIso8601String(), 'itens' => $itens, 'origem' => 'pci'];
            if (count($itens) >= 50) {
                Cache::forever(self::CHAVE_ULTIMA, $dados);
            }

            return $dados;
        });
    }

    /** @return list<array<string, mixed>> */
    public function raspar(): array
    {
        $respostas = Http::pool(fn (Pool $pool) => array_map(
            fn (string $r) => $pool->as($r)->withUserAgent('Mozilla/5.0 (estudos pessoais)')->timeout(25)->retry(2, 1500, throw: false)->get(self::BASE.$r.'/'),
            self::REGIOES,
        ));

        $vistos = [];
        $itens = [];
        foreach (self::REGIOES as $regiao) {
            $resp = $respostas[$regiao] ?? null;
            if (! $resp instanceof Response || ! $resp->successful()) {
                continue;
            }
            foreach ($this->extrair($resp->body(), $regiao) as $item) {
                if (isset($vistos[$item['link']])) {
                    continue;
                }
                $vistos[$item['link']] = true;
                $itens[] = $item;
            }
        }

        return $itens;
    }

    /** @return list<array<string, mixed>> */
    public function extrair(string $html, string $regiao = 'nacional'): array
    {
        $doc = new DOMDocument;
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        $xp = new DOMXPath($doc);

        $itens = [];
        $classe = fn (string $c) => "contains(concat(' ', normalize-space(@class), ' '), ' {$c} ')";
        foreach ($xp->query("//div[{$classe('da')} or {$classe('na')} or {$classe('ea')}]") as $el) {
            /** @var DOMElement $el */
            $a = $xp->query(".//div[{$classe('ca')}]//a", $el)->item(0);
            $detalhes = $xp->query(".//div[{$classe('cd')}]", $el)->item(0);
            if (! $a instanceof DOMElement || ! $detalhes instanceof DOMElement || ! ($href = $a->getAttribute('href'))) {
                continue;
            }
            $orgao = $this->limpo($a->textContent) ?: 'Órgão não informado';
            $titulo = $this->limpo($a->getAttribute('title')) ?: $orgao;
            $uf = strtoupper($this->limpo($xp->query(".//div[{$classe('cc')}]", $el)->item(0)?->textContent ?? ''));
            $uf = isset(self::ESTADOS[$uf]) ? $uf : null;
            $prazo = $this->limpo($xp->query(".//div[{$classe('ce')}]", $el)->item(0)?->textContent ?? '');
            $logo = $xp->query(".//div[{$classe('cb')}]//img", $el)->item(0);

            // .cd = "2956 vagas até R$ 4.508,28<br><span>Cargos<br><span>Médio / Superior</span></span>"
            $salarioTexto = '';
            foreach ($detalhes->childNodes as $no) {
                if (! ($no instanceof DOMElement && $no->nodeName === 'span')) {
                    $salarioTexto .= ' '.$no->textContent;
                }
            }
            [$niveis, $cargos] = $this->niveisECargos(implode(' / ', $this->spansInternos($detalhes)));
            [$vagasTxt, $salario] = $this->salarioEVagas(ltrim($this->limpo($salarioTexto), '/• '));
            $vagasTxt ??= $this->salarioEVagas($titulo)[0];

            $cidade = $this->cidadeEfetiva($orgao, $titulo);
            $coord = $uf ? $this->coordenadas($uf, $cidade, $titulo, $orgao) : null;

            $itens[] = [
                'link' => $href,
                'orgao' => $orgao,
                'titulo' => $titulo,
                'uf' => $uf,
                'regiao' => $uf ? self::ESTADOS[$uf][1] : 'Nacional',
                'nacional' => $uf === null,
                'cidade' => $coord['nome'] ?? $cidade,
                'lat' => $coord['lat'] ?? null,
                'lon' => $coord['lon'] ?? null,
                'aproximado' => $coord['aproximado'] ?? true,
                'tipo' => preg_match('/processo\s+seletivo|sele[cç][aã]o\s+simplificada/iu', $titulo) ? 'processo_seletivo' : 'concurso',
                'vagas' => $vagasTxt,
                'vagas_num' => $this->vagasNumero($vagasTxt),
                'salario' => $salario,
                'salario_max' => $this->salarioMax($salario),
                'niveis' => $niveis,
                'cargos' => array_values(array_filter($cargos, fn ($c) => mb_strlen($c) <= 80)),
                'prazo' => $prazo ?: null,
                'prazo_fim' => $this->prazoFim($prazo),
                'logo' => $logo instanceof DOMElement ? ($logo->getAttribute('data-src') ?: null) : null,
            ];
        }

        return $itens;
    }

    /** Textos de todos os <span> de .cd, inclusive aninhados, sem repetir o texto do filho no pai. */
    private function spansInternos(DOMElement $detalhes): array
    {
        $out = [];
        foreach ($detalhes->getElementsByTagName('span') as $span) {
            $proprio = '';
            foreach ($span->childNodes as $no) {
                if (! ($no instanceof DOMElement && $no->nodeName === 'span')) {
                    $proprio .= ' '.$no->textContent;
                }
            }
            if ($t = $this->limpo($proprio)) {
                $out[] = $t;
            }
        }

        return $out;
    }

    private function limpo(?string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace("\u{A0}", ' ', (string) $s)));
    }

    /** @return array{0: list<string>, 1: list<string>} */
    private function niveisECargos(string $texto): array
    {
        $niveis = [];
        $cargos = [];
        foreach (array_unique(array_filter(array_map('trim', preg_split('/[\/,]/u', $texto)))) as $parte) {
            $ehNivel = false;
            foreach (self::NIVEIS as $n) {
                if (mb_stripos($parte, $n) !== false) {
                    $niveis[$n] = true;
                    $ehNivel = true;
                }
            }
            if (! $ehNivel && mb_stripos($parte, 'vários cargos') === false) {
                $cargos[] = $parte;
            }
        }

        return [array_values(array_filter(self::NIVEIS, fn ($n) => isset($niveis[$n]))), $cargos];
    }

    /** @return array{0: ?string, 1: ?string} [vagas, salário] */
    private function salarioEVagas(string $texto): array
    {
        if ($texto === '' || mb_stripos($texto, 'não informado') !== false) {
            return [null, null];
        }
        $vagas = [];
        $resto = preg_replace_callback('/\b(cr|cadastro de reserva)\b|([\d.]+)\s+vagas?/iu', function ($m) use (&$vagas) {
            $v = ! empty($m[1]) ? 'Cadastro reserva' : trim($m[0]);
            if (! in_array($v, $vagas, true)) {
                $vagas[] = $v;
            }

            return '';
        }, $texto);
        $sal = trim($resto, " /•,-\t");
        if ($sal === '' || preg_match('/^vagas?$/iu', $sal)) {
            $sal = null;
        } elseif (preg_match('/\ba combinar\b/iu', $sal)) {
            $sal = 'A combinar';
        } elseif (preg_match('/até\s+(.*)/iu', $sal, $m)) {
            $sal = 'Até '.trim($m[1]);
        } elseif (! str_contains(mb_strtoupper($sal), 'R$') && preg_match('/\d/', $sal)) {
            $sal = 'Até R$ '.$sal;
        }

        return [$vagas ? Str::ucfirst(implode(' + ', $vagas)) : null, $sal];
    }

    private function salarioMax(?string $texto): float
    {
        if (! $texto || ! preg_match_all('/\d[\d.]*(?:,\d+)?/', $texto, $m)) {
            return 0;
        }
        $hora = (bool) preg_match('/\b(h|hora|hora-aula|h\/a|por hora)\b/iu', $texto);
        $dia = ! $hora && preg_match('/\b(dia|diária|diaria)\b/iu', $texto);
        // Só o valor pequeno é por hora/dia ("R$ 1.621,00 ou R$ 25,65 por hora-aula"): converte para o mês.
        $nums = array_map(function ($n) use ($hora, $dia) {
            $v = (float) str_replace(',', '.', str_replace('.', '', $n));

            return match (true) {
                $hora && $v < 300 => $v * 176,
                $dia && $v < 1000 => $v * 22,
                default => $v,
            };
        }, $m[0]);

        return round(max($nums), 2);
    }

    private function vagasNumero(?string $texto): int
    {
        if (! $texto || ! preg_match_all('/([\d.]+)\s+vagas?/iu', $texto, $m)) {
            return 0;
        }

        return array_sum(array_map(fn ($n) => (int) str_replace('.', '', $n), $m[1]));
    }

    /** Última data citada no prazo ("04 a 13/12/2026", "01/02 a 02/03/2027", "09/12/2026"), em Y-m-d. */
    private function prazoFim(?string $texto): ?string
    {
        if (! $texto || ! preg_match_all('/(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?/', $texto, $m, PREG_SET_ORDER)) {
            return null;
        }
        $fim = null;
        foreach ($m as $d) {
            $ano = isset($d[3]) && $d[3] !== '' ? (int) $d[3] : (int) date('Y');
            $ano = $ano < 100 ? $ano + 2000 : $ano;
            if (checkdate((int) $d[2], (int) $d[1], $ano)) {
                $data = sprintf('%04d-%02d-%02d', $ano, $d[2], $d[1]);
                $fim = max($fim ?? $data, $data);
            }
        }

        return $fim;
    }

    /** Cidade do órgão a partir do nome/título ("Prefeitura de X", "Câmara Municipal de X", "... - X"). */
    private function cidadeEfetiva(string $orgao, string $titulo): ?string
    {
        $valida = function (?string $t): ?string {
            if (! $t) {
                return null;
            }
            $t = trim(preg_replace('/(\s*[-\/,(]\s*[A-Z]{2})\b.*$/u', '', trim($t)));
            $t = trim(preg_replace('/\s+(?:abre|divulga|anuncia|promove|realiza|publica|retifica|comunica|informa|tem|lança|prorroga|reabre)\b.*$/iu', '', $t), ' .,;');
            if (preg_match('/^(municipal|estadual|federal|do estado|gerais|vários cargos|diversos cargos|de|da|do|para|o|a|e|municipal de)$/iu', $t)) {
                return null;
            }
            if (mb_strlen($t) < 3 || count(explode(' ', $t)) > 5) {
                return null;
            }

            return $t;
        };
        foreach ([$titulo, $orgao] as $texto) {
            if (preg_match('/^(?:Prefeitura|Câmara|SAAE|Instituto de Previdência|Fundo Municipal)\s+(?:Municipal\s+)?(?:de|da|do|dos|das|da Estância Turística de)\s+([^-\/,(]+)/iu', $texto, $m) && ($c = $valida($m[1]))) {
                return $c;
            }
            if (preg_match('/-\s+([A-ZÀ-ÿ][A-Za-zÀ-ÿ\s\'-]+)$/u', $texto, $m) && ! preg_match('/^[A-Z]{2}$/', trim($m[1])) && ($c = $valida($m[1]))) {
                return $c;
            }
        }

        return null;
    }

    /** @return array{lat: float, lon: float, nome: string, aproximado: bool}|null */
    public function coordenadas(string $uf, ?string $cidade, string ...$textos): ?array
    {
        $tabela = $this->cidadesDe($uf);
        if ($cidade && ($c = $tabela[$this->normalizar($cidade)] ?? null)) {
            return ['lat' => $c[0], 'lon' => $c[1], 'nome' => $c[2], 'aproximado' => false];
        }
        // Sem "Prefeitura de X": procura uma cidade do estado citada no título/órgão ("Unesp ... em Botucatu").
        foreach ($textos as $texto) {
            if ($c = $this->cidadeCitada($tabela, $texto, $uf)) {
                return ['lat' => $c[0], 'lon' => $c[1], 'nome' => $c[2], 'aproximado' => false];
            }
        }
        $capital = $tabela[$this->normalizar(self::ESTADOS[$uf][2])] ?? null;

        return $capital ? ['lat' => $capital[0], 'lon' => $capital[1], 'nome' => $capital[2], 'aproximado' => true] : null;
    }

    /** Maior sequência de palavras do texto que é nome de cidade da UF (ignora "Estado de X" e nomes curtos soltos). */
    private function cidadeCitada(array $tabela, string $texto, string $uf): ?array
    {
        $norm = $this->normalizar(preg_replace('/\b(?:estado|governo)\s+(?:de|do|da)\s+'.preg_quote(self::ESTADOS[$uf][0], '/').'/iu', ' ', $texto));
        $palavras = array_values(array_filter(explode(' ', $norm)));
        $achado = null;
        for ($i = 0, $n = count($palavras); $i < $n; $i++) {
            for ($k = min(6, $n - $i); $k >= 1; $k--) {
                $nome = implode(' ', array_slice($palavras, $i, $k));
                if (isset($tabela[$nome]) && ($k > 1 || mb_strlen($nome) >= 5 || in_array($palavras[$i - 1] ?? '', ['em', 'de', 'do', 'da', 'no', 'na'], true) || ($palavras[$i + 1] ?? '') === strtolower($uf))) {
                    if (! $achado || $k > $achado[1]) {
                        $achado = [$tabela[$nome], $k];
                    }
                    break;
                }
            }
        }

        return $achado[0] ?? null;
    }

    private function cidadesDe(string $uf): array
    {
        if (! isset($this->cidades[$uf])) {
            $arq = resource_path("data/concursos/cidades/{$uf}.json");
            $lista = is_file($arq) ? (json_decode(file_get_contents($arq), true) ?: []) : [];
            $this->cidades[$uf] = [];
            foreach ($lista as $c) {
                $this->cidades[$uf][$this->normalizar($c['name'])] = [(float) $c['lat'], (float) $c['lon'], $c['name']];
            }
        }

        return $this->cidades[$uf];
    }

    private function normalizar(string $s): string
    {
        return trim(preg_replace('/[^a-z0-9 ]+/', '', preg_replace('/[\s\'-]+/', ' ', Str::lower(Str::ascii($s)))));
    }
}
