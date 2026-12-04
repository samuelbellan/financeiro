<?php

namespace App\Services\Concursos\Narracao;

/**
 * Prepara o texto de um resumo para ser narrado por uma voz sintética (TTS).
 *
 * Os modelos de voz leem número dígito a dígito e não conhecem a escrita jurídica:
 * "art. 173, I" sairia "art um sete três i". Aqui tudo vira por extenso, como se fala:
 * "artigo cento e setenta e três, inciso primeiro". Também expande siglas, tira o que
 * não faz sentido ouvir (linhas "Questões do TEC") e divide em pedaços para a API.
 */
class TextoFalado
{
    /** Siglas: como se fala. As que a voz já lê bem como palavra (PIS, Cofins) ficam de fora. */
    public const SIGLAS = [
        'CTN' => 'Código Tributário Nacional',
        'CF' => 'Constituição Federal',
        'CRFB' => 'Constituição Federal',
        'ADCT' => 'á dê cê tê',
        'STF' => 'ésse tê éfe',
        'STJ' => 'ésse tê jota',
        'TCU' => 'tê cê u',
        'CARF' => 'carf',
        'PGFN' => 'pê gê éfe ene',
        'RFB' => 'Receita Federal',
        'ICMS' => 'í cê éme ésse',
        'IPVA' => 'í pê vê á',
        'ITCMD' => 'í tê cê éme dê',
        'ITCD' => 'í tê cê dê',
        'ITBI' => 'í tê bê í',
        'IPTU' => 'í pê tê u',
        'ITR' => 'í tê érre',
        'ISS' => 'í ésse ésse',
        'ISSQN' => 'í ésse ésse',
        'IPI' => 'í pê í',
        'IOF' => 'í ó éfe',
        'IRPF' => 'imposto de renda da pessoa física',
        'IRPJ' => 'imposto de renda da pessoa jurídica',
        'IR' => 'imposto de renda',
        'IGF' => 'imposto sobre grandes fortunas',
        'IBS' => 'í bê ésse',
        'CBS' => 'cê bê ésse',
        'IS' => 'imposto seletivo',
        'CSLL' => 'cê ésse éle éle',
        'CIDE' => 'cide',
        'COSIP' => 'cosip',
        'LC' => 'Lei Complementar',
        'EC' => 'Emenda Constitucional',
        'MP' => 'medida provisória',
        'ME' => 'microempresa',
        'EPP' => 'empresa de pequeno porte',
        'MEI' => 'mei',
        'CNPJ' => 'cê ene pê jota',
        'CPF' => 'cê pê éfe',
        'CDA' => 'certidão de dívida ativa',
        'CND' => 'certidão negativa de débitos',
        'LEF' => 'Lei de Execução Fiscal',
        'DF' => 'Distrito Federal',
        'UF' => 'u éfe',
        'TEC' => 'tec',
        'RE' => 'recurso extraordinário',
        'REsp' => 'recurso especial',
        'ADI' => 'á dê í',
        'ADPF' => 'á dê pê éfe',
        'RS' => 'érre ésse',
    ];

    private const UNIDADES = ['zero', 'um', 'dois', 'três', 'quatro', 'cinco', 'seis', 'sete', 'oito', 'nove', 'dez',
        'onze', 'doze', 'treze', 'quatorze', 'quinze', 'dezesseis', 'dezessete', 'dezoito', 'dezenove'];
    private const DEZENAS = [2 => 'vinte', 'trinta', 'quarenta', 'cinquenta', 'sessenta', 'setenta', 'oitenta', 'noventa'];
    private const CENTENAS = [1 => 'cento', 'duzentos', 'trezentos', 'quatrocentos', 'quinhentos', 'seiscentos', 'setecentos', 'oitocentos', 'novecentos'];

    private const ORD_UNI = [1 => 'primeiro', 'segundo', 'terceiro', 'quarto', 'quinto', 'sexto', 'sétimo', 'oitavo', 'nono'];
    private const ORD_DEZ = [1 => 'décimo', 'vigésimo', 'trigésimo', 'quadragésimo', 'quinquagésimo', 'sexagésimo', 'septuagésimo', 'octogésimo', 'nonagésimo'];

    /** Texto do capítulo (plano ou HTML) → texto pronto para a voz. */
    public function preparar(string $texto): string
    {
        $t = $this->textoPlano($texto);
        $linhas = [];
        foreach (preg_split('/\R/u', $t) as $linha) {
            $linha = trim($linha);
            if ($linha === '' || preg_match('/^(Questões do TEC|Questões:|Fonte:)/iu', $linha)) {
                continue;
            }
            $linha = $this->falarLinha($linha);
            // Título (linha curta sem pontuação final): ponto para a voz respirar antes do texto.
            if (!preg_match('/[.!?:;]$/u', $linha)) {
                $linha .= '.';
            }
            $linhas[] = $linha;
        }

        return implode("\n", $linhas);
    }

    /**
     * Divide em pedaços de até $max caracteres, quebrando em fim de linha e, se preciso, em fim de frase.
     *
     * @return list<string>
     */
    public function pedacos(string $texto, int $max = 3500): array
    {
        $saida = [];
        $atual = '';
        foreach (preg_split('/\n/u', $texto) as $linha) {
            foreach ($this->quebrarLonga($linha, $max) as $parte) {
                if ($atual !== '' && mb_strlen($atual) + 1 + mb_strlen($parte) > $max) {
                    $saida[] = $atual;
                    $atual = $parte;
                } else {
                    $atual = $atual === '' ? $parte : $atual . "\n" . $parte;
                }
            }
        }
        if ($atual !== '') {
            $saida[] = $atual;
        }

        return $saida;
    }

    /** @return list<string> */
    private function quebrarLonga(string $linha, int $max): array
    {
        if (mb_strlen($linha) <= $max) {
            return [$linha];
        }
        $frases = preg_split('/(?<=[.!?;])\s+/u', $linha);
        $out = [];
        $buf = '';
        foreach ($frases as $f) {
            if ($buf !== '' && mb_strlen($buf) + 1 + mb_strlen($f) > $max) {
                $out[] = $buf;
                $buf = '';
            }
            $buf = $buf === '' ? $f : "$buf $f";
            while (mb_strlen($buf) > $max) { // frase gigante: corta em vírgula/espaço
                $corte = mb_strrpos(mb_substr($buf, 0, $max), ' ') ?: $max;
                $out[] = mb_substr($buf, 0, $corte);
                $buf = ltrim(mb_substr($buf, $corte));
            }
        }
        if ($buf !== '') {
            $out[] = $buf;
        }

        return $out;
    }

    private function textoPlano(string $texto): string
    {
        if ($texto !== strip_tags($texto)) {
            $texto = preg_replace('#<(br|/p|/li|/h[1-6]|/div|/tr|/blockquote)\b[^>]*>#i', "\n", $texto);
            $texto = preg_replace('#<li\b[^>]*>#i', "\n", $texto);
            $texto = html_entity_decode(strip_tags($texto), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        $texto = str_replace(["\u{00A0}", "\u{2009}", "\u{202F}"], ' ', $texto);
        // Marcação de markdown que a voz leria como símbolo.
        $texto = preg_replace('/^\s{0,3}(#{1,6}|>|[-*•]|\d+\.)\s+/mu', '', $texto);

        return str_replace(['**', '__', '`'], '', $texto);
    }

    private function falarLinha(string $l): string
    {
        // Item de lista no meio do parágrafo: "2) Revisar..." → "Segundo: revisar..."
        $l = preg_replace_callback('/(^|[.;:]\s+)(\d{1,2})\)\s+/u', fn ($m) => $m[1] . mb_convert_case($this->ordinal((int) $m[2]), MB_CASE_TITLE) . ': ', $l);

        // Leis: "LC nº 123/2006", "EC 132/2023", "Lei 5.172/66", "Decreto-Lei nº 406/1968"
        $l = preg_replace_callback('/\b(Lei Complementar|Lei|Decreto-Lei|Decreto|LC|EC|MP|Emenda Constitucional)\s*(?:n[º°o.]\s*)?(\d{1,3}(?:\.\d{3})*)\s*\/\s*(\d{2,4})\b/u', function ($m) {
            $nome = self::SIGLAS[$m[1]] ?? $m[1];
            return $nome . ' número ' . $this->extenso((int) str_replace('.', '', $m[2])) . ', de ' . $this->ano($m[3]);
        }, $l);
        $l = preg_replace_callback('/\b(CF|CRFB)\s*\/\s*(\d{2,4})\b/u', fn ($m) => 'Constituição Federal de ' . $this->ano($m[2]), $l);

        // Artigos: "art. 155-A", "arts. 142 a 150", "Art. 144, §1º, II"
        $l = preg_replace_callback('/\b([Aa]rts?)\.?\s*(\d{1,4})(º|°|o\b)?(-[A-Z])?/u', function ($m) {
            $plural = strtolower($m[1]) === 'arts';
            return ($plural ? 'artigos ' : 'artigo ') . $this->numeroDeArtigo((int) $m[2]) . (isset($m[4]) && $m[4] !== '' ? ' ' . substr($m[4], 1) : '');
        }, $l);
        // "a 150" depois de "artigos X": também por extenso (feito pela regra geral de números abaixo).

        // Parágrafos: "§ 1º", "§§ 2º e 3º", "parágrafo único"
        $l = preg_replace('/§§\s*/u', 'parágrafos ', $l);
        $l = preg_replace_callback('/§\s*(\d{1,3})\s*(º|°|o\b)?/u', fn ($m) => 'parágrafo ' . $this->numeroDeArtigo((int) $m[1]), $l);
        $l = preg_replace('/§\s*único/iu', 'parágrafo único', $l);
        $l = preg_replace_callback('/(parágrafos [a-zéíóúâêô ]+?) e (\d{1,3})\s*(º|°)?/u', fn ($m) => $m[1] . ' e ' . $this->numeroDeArtigo((int) $m[2]), $l);

        // Incisos em romano: "inciso III", "inc. II", e depois de artigo/parágrafo: "artigo cento..., I"
        $l = preg_replace_callback('/\b(?:incisos?|inc\.)\s+([IVXL]{1,6})\b/u', fn ($m) => 'inciso ' . $this->ordinalOuCardinal($this->romano($m[1])), $l);
        $l = preg_replace_callback('/((?:artigo|parágrafo) [\p{L} ]+?),\s*([IVXL]{1,6})\b/u', fn ($m) => $m[1] . ', inciso ' . $this->ordinalOuCardinal($this->romano($m[2])), $l);
        // Alíneas: ", a)" ou "alínea 'a'"
        $l = preg_replace('/\balínea\s+["\'“]?([a-z])["\'”]?/u', 'alínea $1', $l);

        // Siglas conhecidas (palavra inteira, maiúsculas).
        $l = preg_replace_callback('/\b(' . implode('|', array_map('preg_quote', array_keys(self::SIGLAS))) . ')\b/u', fn ($m) => self::SIGLAS[$m[1]], $l);

        // Símbolos.
        $l = preg_replace('/\s*=\s*/u', ' igual a ', $l);
        $l = preg_replace('/\s*(→|->|⇒)\s*/u', ', então ', $l);
        $l = preg_replace('/\s+\+\s+/u', ' mais ', $l);
        $l = str_replace(['≠', '≥', '≤', ' x ', ' vs. ', ' vs '], [' diferente de ', ' maior ou igual a ', ' menor ou igual a ', ' versus ', ' versus ', ' versus '], $l);
        $l = preg_replace('/\be\/ou\b/u', 'e ou', $l);

        // Dinheiro e porcentagem.
        $l = preg_replace_callback('/R\$\s*(\d{1,3}(?:\.\d{3})*|\d+)(?:,(\d{2}))?/u', function ($m) {
            $reais = (int) str_replace('.', '', $m[1]);
            $cent = isset($m[2]) ? (int) $m[2] : 0;
            $s = $this->extenso($reais) . ($reais === 1 ? ' real' : ' reais');
            return $cent ? "$s e " . $this->extenso($cent) . ' centavos' : $s;
        }, $l);
        $l = preg_replace_callback('/(\d+(?:,\d+)?)\s*%/u', fn ($m) => $this->decimal($m[1]) . ' por cento', $l);

        // Ordinais soltos: "1º", "2ª"
        $l = preg_replace_callback('/\b(\d{1,3})\s*([ºª°])/u', fn ($m) => $this->ordinal((int) $m[1], $m[2] === 'ª'), $l);

        // Datas: 01/01/2024
        $l = preg_replace_callback('/\b(\d{1,2})\/(\d{1,2})\/(\d{2,4})\b/u', fn ($m) => ($m[1] === '1' || $m[1] === '01' ? 'primeiro' : $this->extenso((int) $m[1])) . ' do ' . $this->extenso((int) $m[2]) . ' de ' . $this->ano($m[3]), $l);

        // Demais números: milhar com ponto, decimal com vírgula.
        $l = preg_replace_callback('/\b\d{1,3}(?:\.\d{3})+(?:,\d+)?\b|\b\d+(?:,\d+)?\b/u', fn ($m) => $this->decimal(str_replace('.', '', $m[0])), $l);

        return preg_replace('/\s{2,}/u', ' ', $l);
    }

    /** Artigo e parágrafo: ordinal até nove ("artigo nono"), cardinal a partir de dez ("artigo dez"). */
    private function numeroDeArtigo(int $n): string
    {
        return $n <= 9 ? $this->ordinal($n) : $this->extenso($n);
    }

    private function ordinalOuCardinal(int $n): string
    {
        return $n <= 10 ? $this->ordinal($n) : $this->extenso($n);
    }

    public function ordinal(int $n, bool $feminino = false): string
    {
        if ($n <= 0 || $n >= 100) {
            return $this->extenso($n);
        }
        $p = [];
        if (intdiv($n, 10)) {
            $p[] = self::ORD_DEZ[intdiv($n, 10)];
        }
        if ($n % 10) {
            $p[] = self::ORD_UNI[$n % 10];
        }
        $s = implode(' ', $p);

        return $feminino ? preg_replace('/o\b/u', 'a', $s) : $s;
    }

    private function romano(string $r): int
    {
        $v = ['I' => 1, 'V' => 5, 'X' => 10, 'L' => 50];
        $total = 0;
        for ($i = 0, $n = strlen($r); $i < $n; $i++) {
            $a = $v[$r[$i]];
            $b = $i + 1 < $n ? $v[$r[$i + 1]] : 0;
            $total += $a < $b ? -$a : $a;
        }

        return $total;
    }

    private function ano(string $a): string
    {
        $n = (int) $a;
        if (strlen($a) === 2) {
            $n += $n <= 30 ? 2000 : 1900;
        }

        return $this->extenso($n);
    }

    private function decimal(string $s): string
    {
        if (str_contains($s, ',')) {
            [$i, $d] = explode(',', $s, 2);
            $dec = ltrim($d, '0') === '' ? 'zero' : str_repeat('zero ', strlen($d) - strlen(ltrim($d, '0'))) . $this->extenso((int) $d);

            return $this->extenso((int) $i) . ' vírgula ' . $dec;
        }
        // Números longos sem sentido de quantidade (códigos, nº de questão): dígito a dígito.
        if (strlen($s) > 9) {
            return implode(' ', array_map(fn ($c) => self::UNIDADES[(int) $c], str_split($s)));
        }

        return $this->extenso((int) $s);
    }

    /** Número inteiro por extenso em português do Brasil. */
    public function extenso(int $n): string
    {
        if ($n < 0) {
            return 'menos ' . $this->extenso(-$n);
        }
        if ($n < 20) {
            return self::UNIDADES[$n];
        }
        $grupos = [[1_000_000_000, 'bilhão', 'bilhões'], [1_000_000, 'milhão', 'milhões'], [1000, 'mil', 'mil']];
        $partes = [];
        $resto = $n;
        foreach ($grupos as [$valor, $sing, $plur]) {
            $q = intdiv($resto, $valor);
            if ($q) {
                $partes[] = $valor === 1000 && $q === 1 ? 'mil' : $this->ate999($q) . ' ' . ($q === 1 ? $sing : $plur);
                $resto %= $valor;
            }
        }
        if ($resto) {
            $partes[] = $this->ate999($resto);
        }
        // "e" antes do último grupo quando ele é < 100 ou centena redonda: "mil e vinte", "mil e trezentos".
        if (count($partes) > 1 && ($resto < 100 || $resto % 100 === 0) && $resto) {
            $ultimo = array_pop($partes);

            return implode(' ', $partes) . ' e ' . $ultimo;
        }

        return implode(' ', $partes);
    }

    private function ate999(int $n): string
    {
        if ($n === 100) {
            return 'cem';
        }
        $p = [];
        if ($c = intdiv($n, 100)) {
            $p[] = self::CENTENAS[$c];
        }
        $r = $n % 100;
        if ($r >= 20) {
            $p[] = self::DEZENAS[intdiv($r, 10)] . ($r % 10 ? ' e ' . self::UNIDADES[$r % 10] : '');
        } elseif ($r > 0) {
            $p[] = self::UNIDADES[$r];
        }

        return implode(' e ', $p);
    }
}
