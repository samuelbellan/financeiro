<?php

namespace App\Models\Concursos;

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

    /** Teoria onde a questão deve entrar: a ligada ao capítulo dela, ou o próprio capítulo. */
    public static function teoriaDa(MaterialQuestao $q): ?int
    {
        $cap = $q->capitulo;

        return $cap ? ($cap->teoria_id ?: $cap->id) : null;
    }
}
