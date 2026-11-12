<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Producto del Portal de Pagos Acoficum (dimensión, sincronizada de forma incremental). */
class PagosProducto extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['active' => 'boolean', 'deleted_at' => 'datetime', 'synced_at' => 'datetime'];
}
