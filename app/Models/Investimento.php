<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Investimento extends Model
{
    protected $table = 'investimentos';

    public const TIPOS = ['CDB', 'LCI', 'LCA', 'Tesouro Direto', 'Poupança', 'Fundo', 'Outro'];

    protected $fillable = [
        'user_id', 'nome', 'tipo', 'instituicao', 'rentabilidade', 'liquidez',
        'vencimento', 'valor_atual', 'valor_atual_em', 'ativo',
    ];

    protected $casts = [
        'valor_atual'    => 'decimal:2',
        'vencimento'     => 'date',
        'valor_atual_em' => 'date',
        'ativo'          => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function movimentos(): HasMany
    {
        return $this->hasMany(InvestimentoMovimento::class)->orderByDesc('data')->orderByDesc('id');
    }

    /** Aportes - resgates (quanto saiu do bolso, líquido). */
    public function totalAplicadoLiquido(): float
    {
        $aportes = (float) $this->movimentos->where('tipo', 'aporte')->sum('valor');
        $resgates = (float) $this->movimentos->where('tipo', 'resgate')->sum('valor');

        return round($aportes - $resgates, 2);
    }
}
