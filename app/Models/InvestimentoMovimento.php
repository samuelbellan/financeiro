<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvestimentoMovimento extends Model
{
    protected $table = 'investimento_movimentos';

    protected $fillable = [
        'investimento_id', 'user_id', 'tipo', 'valor', 'data',
        'transacao_id', 'transacao_criada', 'ajustou_valor_atual', 'observacao',
    ];

    protected $casts = [
        'valor'            => 'decimal:2',
        'data'             => 'date',
        'transacao_criada' => 'boolean',
        'ajustou_valor_atual' => 'boolean',
    ];

    public function investimento(): BelongsTo
    {
        return $this->belongsTo(Investimento::class);
    }

    public function transacao(): BelongsTo
    {
        return $this->belongsTo(Transacao::class);
    }

    /** Desfaz no valor atual do investimento o que este movimento somou/subtraiu. */
    public function desfazerNoValorAtual(): void
    {
        if (!$this->ajustou_valor_atual || !$this->investimento) {
            return;
        }
        $delta = $this->tipo === 'aporte' ? -(float) $this->valor : (float) $this->valor;
        $this->investimento->valor_atual = max(0, round((float) $this->investimento->valor_atual + $delta, 2));
        $this->investimento->save();
    }
}
