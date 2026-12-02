<?php

namespace App\Models\Concursos;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Uma rodada: questões de um caderno do TEC (erradas, certas ou todas) ou de uma revisão montada,
 * feitas como uma atividade. Vale a primeira resposta de cada questão dentro da rodada.
 *
 * Modo "estudo" corrige questão a questão. Modo "teste" guarda as respostas em `respostas` sem
 * corrigir, com cronômetro (e limite opcional); na entrega viram tentativas e a rodada termina.
 */
class MaterialRodada extends ConcursosModel
{
    protected $table = 'material_rodadas';

    protected $casts = ['questoes' => 'array', 'respostas' => 'array', 'terminada_em' => 'datetime', 'limite_min' => 'integer', 'tempo_seg' => 'integer'];

    public const TIPOS = [
        'erradas_tec' => 'erradas no TEC',
        'certas_tec' => 'certas no TEC',
        'todas' => 'todas do caderno',
        'refazer_erradas' => 'as que errei na rodada anterior',
        'refazer_todas' => 'de novo, todas da rodada anterior',
        'montada' => 'revisão montada',
    ];

    public function emTeste(): bool
    {
        return $this->modo === 'teste' && $this->terminada_em === null;
    }

    /** Teste com limite que já passou (o cronômetro só anda com a página aberta; 1 min de folga para o envio chegar). */
    public function esgotado(): bool
    {
        return $this->limite_min !== null && $this->tempo_seg > $this->limite_min * 60 + 60;
    }

    public function rotuloTipo(): string
    {
        return self::TIPOS[$this->tipo ?? ''] ?? 'erradas do caderno';
    }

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
