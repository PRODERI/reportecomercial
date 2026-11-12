<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pago del Portal de Pagos Acoficum (una fila por pago, cualquier estado),
 * sincronizado de forma incremental por `PagosAcoficumSync`. Los montos están
 * en la moneda de `currency`: nunca se suman entre monedas.
 */
class PagosVenta extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'amount' => 'float',
        'paid_at' => 'datetime',
        'refunded_at' => 'datetime',
        'api_created_at' => 'datetime',
        'api_updated_at' => 'datetime',
        'synced_at' => 'datetime',
    ];

    public function scopePagadas($query)
    {
        return $query->where('status', 'paid');
    }
}
