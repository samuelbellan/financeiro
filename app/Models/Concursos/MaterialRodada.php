<?php

namespace App\Models\Concursos;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Uma rodada de um caderno do TEC: as questões (em geral as erradas) refeitas como uma atividade.
 * Vale a primeira resposta de cada questão dentro da rodada.
 */
class MaterialRodada extends ConcursosModel
{
    protected $table = 'material_rodadas';

    protected $casts = ['questoes' => 'array', 'terminada_em' => 'datetime'];

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function tentativas(): HasMany
    {
        return $this->hasMany(MaterialTentativa::class, 'rodada_id');
    }

    /** @return Collection<int, MaterialTentativa> id da questão → primeira resposta dela nesta rodada */
    public function respostas(): Collection
    {
        $ids = array_map('intval', $this->questoes);

        return $this->tentativas()->orderBy('id')->get()
            ->filter(fn ($t) => in_array($t->questao_id, $ids, true))
            ->unique('questao_id')->keyBy('questao_id');
    }

    public function tem(int $questaoId): bool
    {
        return in_array($questaoId, array_map('intval', $this->questoes), true);
    }

    /** Fecha a rodada quando todas as questões já têm resposta. */
    public function fecharSeCompleta(): void
    {
        if ($this->terminada_em === null && $this->respostas()->count() >= count($this->questoes)) {
            $this->forceFill(['terminada_em' => now()])->save();
        }
    }
}
