<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FinancasNotificacao extends Model
{
    protected $table = 'financas_notificacoes';

    protected $fillable = [
        'user_id', 'dispositivo_id', 'app_pacote', 'app_nome', 'titulo', 'texto', 'recebida_em',
        'hash', 'status', 'rascunho', 'lancamento_tipo', 'lancamento_id',
    ];

    protected $casts = [
        'rascunho'    => 'array',
        'recebida_em' => 'datetime',
    ];
}
