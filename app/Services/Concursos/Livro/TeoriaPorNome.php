<?php

namespace App\Services\Concursos\Livro;

use App\Models\Concursos\MaterialCapitulo;
use Illuminate\Support\Str;

/**
 * Acha o capítulo de teoria (resumo) que trata do mesmo assunto de um capítulo de questões, pelo nome.
 *
 * Os cadernos do TEC às vezes trazem um assunto que não está na árvore (ex.: "Instrumentos Financeiros"),
 * e o ConversorLivro cria um capítulo solto para as questões. Sem ligar esse capítulo à teoria
 * ("CPC 48 - Instrumentos Financeiros"), o "Revisar o resumo" escrevia a teoria nele e o resumo ficava
 * com dois capítulos do mesmo assunto. Os nomes são comparados sem o código da norma no começo
 * ("CPC 48 - ", "NBC TG 16 – ", "7. "), sem acento e sem diferença de maiúscula.
 */
class TeoriaPorNome
{
    public function __construct(private readonly Documento $documento)
    {
    }

    public static function normalizar(string $titulo): string
    {
        $t = trim($titulo);
        $t = preg_replace('/^\d+(\.\d+)*\.?\s+/u', '', $t); // "7. " / "3.2 "
        // Código de norma/lei no começo, seguido de travessão ou dois-pontos: "CPC 48 - ", "NBC TG 16 (R3) – ".
        $t = preg_replace('/^(cpc|nbc(\s+t[a-z]*)?|ntg|ifrs|ias|ipsas|mcasp|lei(\s+complementar)?|lc|in|ec|decreto)(?=[\s\d])\s*[\w.\/()]*\d[\w.\/()]*(\s*\(r\d+\))?\s*[-–—:]\s*/iu', '', (string) $t);

        return Str::slug((string) $t);
    }

    /** Capítulo de teoria do mesmo material com o mesmo nome (normalizado), ou null. */
    public function achar(MaterialCapitulo $cap): ?MaterialCapitulo
    {
        $alvo = self::normalizar((string) $cap->titulo);
        if ($alvo === '') {
            return null;
        }

        return MaterialCapitulo::where('material_id', $cap->material_id)->where('id', '!=', $cap->id)->whereNull('teoria_id')
            ->orderBy('ordem')->orderBy('id')
            ->get(['id', 'material_id', 'chave', 'titulo', 'conteudo', 'pdf_anexo_id', 'ordem'])
            ->filter(fn ($c) => self::normalizar((string) $c->titulo) === $alvo
                && ($c->pdf_anexo_id || $this->documento->temTeoria($c->conteudo)))
            ->sortBy(fn ($c) => str_starts_with((string) $c->chave, 'b-') ? 0 : 1) // o da base teórica primeiro
            ->first();
    }

    /** Liga o capítulo de questões à teoria de mesmo nome (se ele ainda não tem teoria nem é teoria). */
    public function vincular(MaterialCapitulo $cap): ?int
    {
        if ($cap->teoria_id) {
            return (int) $cap->teoria_id;
        }
        if ($cap->pdf_anexo_id || $this->documento->temTeoria($cap->conteudo)) {
            return null;
        }
        $teoria = $this->achar($cap);
        if ($teoria) {
            $cap->update(['teoria_id' => $teoria->id]);
        }

        return $teoria?->id;
    }

    /** O material tem algum capítulo de teoria? (livro só de questões, como Auditoria, não tem) */
    public function materialTemTeoria(int $materialId): bool
    {
        return MaterialCapitulo::where('material_id', $materialId)->get(['conteudo', 'pdf_anexo_id'])
            ->contains(fn ($c) => $c->pdf_anexo_id || $this->documento->temTeoria($c->conteudo));
    }
}
