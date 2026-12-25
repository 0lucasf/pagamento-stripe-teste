<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pedido extends Model
{
    public const STATUS_PENDENTE = 'pendente';

    public const STATUS_PAGO = 'pago';

    public const STATUS_CANCELADO = 'cancelado';

    public const STATUS_EXPIRADO = 'expirado';

    protected $fillable = [
        'produto_slug',
        'produto_nome',
        'valor_centavos',
        'moeda',
        'status',
        'stripe_session_id',
    ];

    protected function casts(): array
    {
        return [
            'valor_centavos' => 'integer',
        ];
    }
}
