<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FinancasDispositivo extends Model
{
    protected $table = 'financas_dispositivos';

    protected $fillable = ['user_id', 'nome', 'token_hash', 'ultimo_uso_em'];

    protected $casts = ['ultimo_uso_em' => 'datetime'];

    protected $hidden = ['token_hash'];

    public static function porToken(?string $token): ?self
    {
        if (!$token || !str_starts_with($token, 'fin_')) {
            return null;
        }

        return self::where('token_hash', hash('sha256', $token))->first();
    }
}
