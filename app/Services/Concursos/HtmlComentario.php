<?php

namespace App\Services\Concursos;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Limpa o HTML do comentário editado no navegador: só formatação simples, links http(s) e imagens
 * enviadas como anexo do material (/concursos/material/anexos/N). Todo o resto vira texto.
 */
class HtmlComentario
{
    private const TAGS = ['p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'ul', 'ol', 'li', 'h3', 'h4', 'blockquote', 'mark', 'a', 'img', 'pre', 'code', 'div', 'span'];

    /** Só com $extras (texto colado na folha de "Minhas anotações"): tabelas, títulos maiores e afins. */
    private const EXTRAS = ['h2', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'hr', 'sub', 'sup'];

    private static bool $comExtras = false;

    private const SOLTAR = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript', 'head', 'title', 'meta', 'link'];

    public static function limpar(?string $html, bool $extras = false): string
    {
        self::$comExtras = $extras;
        try {
            return self::limparHtml($html);
        } finally {
            self::$comExtras = false;
        }
    }

    private static function limparHtml(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $anterior = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"?><div id="raiz">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);

        $raiz = $doc->getElementById('raiz');
        if (!$raiz) {
            return e(strip_tags($html));
        }
        self::filhos($raiz);

        $out = '';
        foreach (iterator_to_array($raiz->childNodes) as $n) {
            $out .= $doc->saveHTML($n);
        }
        $semConteudo = trim(strip_tags($out, '<img><hr>')) === '';

        return $semConteudo ? '' : trim($out);
    }

    /** Texto puro (como o do caderno) em parágrafos HTML. */
    public static function deTexto(?string $texto): string
    {
        $blocos = preg_split('/\n\s*\n/u', trim((string) $texto)) ?: [];

        return implode('', array_map(fn ($b) => '<p>' . nl2br(e(trim($b)), false) . '</p>', array_filter($blocos, fn ($b) => trim($b) !== '')));
    }

    /** HTML (já limpo) → texto puro: parágrafos viram linha em branco, <br> vira quebra, imagem vira "[imagem]". */
    public static function texto(?string $html): string
    {
        $t = preg_replace('#<img\b[^>]*>#i', ' [imagem] ', (string) $html);
        $t = preg_replace('#<br\s*/?>#i', "\n", $t);
        $t = preg_replace('#</(p|div|h3|h4|blockquote|pre|ul|ol)>#i', "\n\n", $t);
        $t = preg_replace('#</li>#i', "\n", $t);
        $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace("/[ \t\x{00A0}]+/u", ' ', $t);
        $t = preg_replace("/ *\n */", "\n", $t);

        return trim(preg_replace("/\n{3,}/", "\n\n", $t));
    }

    private static function filhos(DOMNode $pai): void
    {
        foreach (iterator_to_array($pai->childNodes) as $n) {
            if ($n instanceof DOMElement) {
                self::elemento($n);
            } elseif ($n->nodeType === XML_COMMENT_NODE || $n->nodeType === XML_PI_NODE) {
                $pai->removeChild($n);
            }
        }
    }

    private static function elemento(DOMElement $el): void
    {
        $tag = strtolower($el->tagName);
        if (in_array($tag, self::SOLTAR, true)) {
            $el->parentNode->removeChild($el);

            return;
        }
        self::filhos($el);
        if ($tag === 'span' && preg_match('/background/i', $el->getAttribute('style'))) {
            // Marca-texto do navegador (execCommand hiliteColor) vira <mark>.
            $m = $el->ownerDocument->createElement('mark');
            while ($el->firstChild) {
                $m->appendChild($el->firstChild);
            }
            $el->parentNode->replaceChild($m, $el);

            return;
        }
        if (!in_array($tag, self::TAGS, true) && !(self::$comExtras && in_array($tag, self::EXTRAS, true))) {
            // Tag desconhecida: fica só o conteúdo.
            while ($el->firstChild) {
                $el->parentNode->insertBefore($el->firstChild, $el);
            }
            $el->parentNode->removeChild($el);

            return;
        }

        $attrs = [];
        if ($tag === 'a') {
            $href = trim($el->getAttribute('href'));
            if (preg_match('#^https?://#i', $href)) {
                $attrs = ['href' => $href, 'target' => '_blank', 'rel' => 'noopener noreferrer'];
            }
        } elseif ($tag === 'img') {
            $src = trim($el->getAttribute('src'));
            $src = preg_replace('#^https?://[^/]+#i', '', $src);
            if (!preg_match('#^/concursos/material/anexos/\d+$#', $src)) {
                $el->parentNode->removeChild($el);

                return;
            }
            $attrs = ['src' => $src, 'alt' => mb_substr($el->getAttribute('alt'), 0, 200)];
            // Largura escolhida ao redimensionar no editor (só número de pixels).
            $largura = (int) $el->getAttribute('width');
            if ($largura > 0) {
                $attrs['width'] = (string) max(40, min(2000, $largura));
            }
        } elseif ($tag === 'mark' && preg_match('/^[a-z0-9-]{1,40}$/', $el->getAttribute('data-nota'))) {
            // Trecho com nota (tela de refazer): a nota fica em material_questoes.notas por este id.
            $attrs = ['data-nota' => $el->getAttribute('data-nota')];
        }
        foreach (iterator_to_array($el->attributes) as $a) {
            $el->removeAttribute($a->nodeName);
        }
        foreach ($attrs as $k => $v) {
            $el->setAttribute($k, $v);
        }
    }
}
