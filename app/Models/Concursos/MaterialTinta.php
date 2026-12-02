<?php

namespace App\Models\Concursos;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rabiscos da caneta por cima de uma questão numa das vezes em que foi feita: na rodada (rodada_id)
 * ou, fora de rodada, no dia (dia). tinta = {tracos: [...], extra: espaço acrescentado embaixo}.
 */
class MaterialTinta extends ConcursosModel
{
    protected $table = 'material_tintas';

    protected $casts = ['tinta' => 'array', 'dia' => 'date'];

    public function questao(): BelongsTo
    {
        return $this->belongsTo(MaterialQuestao::class, 'questao_id');
    }

    public function rodada(): BelongsTo
    {
        return $this->belongsTo(MaterialRodada::class, 'rodada_id');
    }

    /** Onde gravar a tinta desta vez: a da rodada, ou a avulsa de hoje. */
    public static function daVez(int $questaoId, ?int $rodadaId): self
    {
        $hoje = now()->toDateString();

        return self::where('questao_id', $questaoId)
            ->when($rodadaId, fn ($q) => $q->where('rodada_id', $rodadaId), fn ($q) => $q->whereNull('rodada_id')->whereDate('dia', $hoje))
            ->latest('id')->first()
            ?? new self(['questao_id' => $questaoId, 'rodada_id' => $rodadaId, 'dia' => $hoje]);
    }

    public function daVezDe(?int $rodadaId): bool
    {
        return $rodadaId ? $this->rodada_id === $rodadaId : $this->rodada_id === null && $this->dia->isToday();
    }

    /** "Rodada · 02/12 · todas do caderno" ou "Revisão avulsa · 02/12". */
    public function rotulo(): string
    {
        return $this->rodada
            ? 'Rodada de ' . $this->rodada->created_at->format('d/m') . ' · ' . $this->rodada->rotuloTipo()
            : 'Revisão avulsa de ' . $this->dia->format('d/m');
    }
}
