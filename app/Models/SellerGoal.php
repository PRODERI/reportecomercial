<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Meta mensual de ingreso por vendedor, configurable desde la pestaña de cada
 * vendedor en Ventas — Rendimiento por Vendedor. Una fila por vendedor y mes
 * por CRM (`unique(source, vendedor_id, year, month)`); `vendedor_id` es el id
 * del propietario en ese CRM y `source` la fuente (`crm_acoficum`, `crm_proderi`). Independiente de `SalesGoal` (meta global de la empresa).
 */
class SellerGoal extends Model
{
    protected $fillable = ['source', 'vendedor_id', 'month', 'year', 'target_amount', 'updated_by'];

    protected $casts = [
        'target_amount' => 'decimal:2',
    ];
}
