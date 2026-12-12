<?php

namespace App\Models\Concursos;

use App\Services\Concursos\Livro\Documento;
use App\Services\Concursos\Livro\TeoriaPorNome;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** "Faltou no resumo": questão cujo assunto não está no capítulo de teoria (capitulo_id). */
class MaterialLacuna extends ConcursosModel
{
    protected $table = 'material_lacunas';

    protected $casts = ['resolvida_em' => 'datetime'];

    public function questao(): BelongsTo
    {
        return $this->belongsTo(MaterialQuestao::class, 'questao_id');
    }

    public function capitulo(): BelongsTo
    {
        return $this->belongsTo(MaterialCapitulo::class, 'capitulo_id');
    }

    /**
     * Teoria onde a questão deve entrar: a ligada ao capítulo dela; senão a teoria de mesmo nome (que
     * fica ligada); senão o próprio capítulo só se ele já é teoria ou se o material não tem teoria
     * nenhuma. Capítulo só de questões num material com resumo dá null ("sem resumo vinculado"), para
     * a teoria não nascer duplicada dentro do capítulo de questões.
     */
    public static function teoriaDa(MaterialQuestao $q): ?int
    {
        $cap = $q->capitulo;
        if (! $cap) {
            return null;
        }
        if ($cap->teoria_id) {
            return (int) $cap->teoria_id;
        }
        $porNome = app(TeoriaPorNome::class);
        if ($id = $porNome->vincular($cap)) {
            return $id;
        }
        $ehTeoria = $cap->pdf_anexo_id || app(Documento::class)->temTeoria($cap->conteudo);

        return $ehTeoria || ! $porNome->materialTemTeoria((int) $cap->material_id) ? (int) $cap->id : null;
    }
}
