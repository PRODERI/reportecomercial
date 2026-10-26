<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Meta comercial mensual configurable desde la UI de Rendimiento Comercial
 * (ver CLAUDE.md sección 6.1). Una fila por mes calendario (`unique(year,
 * month)`); el componente Livewire suma las metas mensuales que caen dentro
 * del rango seleccionado para calcular el % de cumplimiento.
 */
class SalesGoal extends Model
{
    protected $fillable = ['source', 'month', 'year', 'target_amount', 'updated_by'];

    protected $casts = [
        'target_amount' => 'decimal:2',
    ];

    public function scopeForPeriod(Builder $query, int $year, int $month): Builder
    {
        return $query->where('year', $year)->where('month', $month);
    }
}
