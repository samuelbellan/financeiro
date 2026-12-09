<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Transacao extends Model
{
    /** @use HasFactory<\Database\Factories\TransacaoFactory> */
    use HasFactory;

    protected $table = 'transacoes';

    protected $fillable = [
        'user_id',
        'conta_id',
        'descricao',
        'valor',
        'tipo',
        'categoria',
        'subcategoria',
        'categoria_id',
        'subcategoria_id',
        'data',
        'data_hora',
        'fitid',
        'numero_documento',
        'tipo_transacao_ofx',
        'memo',
        'valor_original_ofx',
    ];

    protected $casts = [
        'valor'              => 'decimal:2',
        'valor_original_ofx' => 'decimal:2',
        'data'               => 'date',
        'data_hora'          => 'datetime',
    ];

    protected static function booted(): void
    {
        // Apagar um aporte/resgate da conta corrente também desfaz o efeito no investimento.
        static::deleting(function (Transacao $transacao) {
            $transacao->investimentoMovimento?->desfazerNoValorAtual();
        });

        // Editar valor/data do lançamento na conta mantém o movimento do investimento igual.
        static::updated(function (Transacao $transacao) {
            if (!$transacao->wasChanged(['valor', 'data', 'tipo'])) {
                return;
            }
            $mov = $transacao->investimentoMovimento;
            if (!$mov) {
                return;
            }
            $mov->desfazerNoValorAtual();
            $mov->valor = $transacao->valor;
            $mov->data = $transacao->data;
            $mov->tipo = $transacao->tipo === 'despesa' ? 'aporte' : 'resgate';
            $mov->save();
            if ($mov->ajustou_valor_atual && $mov->investimento) {
                $delta = $mov->tipo === 'aporte' ? (float) $mov->valor : -(float) $mov->valor;
                $mov->investimento->valor_atual = max(0, round((float) $mov->investimento->valor_atual + $delta, 2));
                $mov->investimento->save();
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function conta()
    {
        return $this->belongsTo(Conta::class, 'conta_id');
    }

    /** Movimento de investimento (aporte/resgate) ligado a este lançamento da conta corrente. */
    public function investimentoMovimento()
    {
        return $this->hasOne(InvestimentoMovimento::class, 'transacao_id');
    }

    /** Lançamentos que não são aporte/resgate de investimento (não contam como receita/despesa do mês). */
    public function scopeSemInvestimento($query)
    {
        return $query->whereDoesntHave('investimentoMovimento');
    }
}
