<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Cliente del Portal de Pagos Acoficum (dimensión). Sin datos personales:
 * la API los excluye salvo que el token tenga la ability `analytics:pii`.
 */
class PagosCliente extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['synced_at' => 'datetime'];
}
