<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Suma las metas mensuales que caen dentro de [desde, hasta], prorrateando
 * por día los meses cubiertos solo en parte. Compartido por la meta global
 * (`RendimientoComercial`) y las metas por vendedor (`Vendedores`) para que
 * ambas calculen el "meta del rango" exactamente igual.
 */
class GoalProrator
{
    /**
     * @param  array<string, float|int|string>  $montosPorMes  'YYYY-MM' => monto de la meta de ese mes
     */
    public static function forRange(array $montosPorMes, string $desde, string $hasta): float
    {
        if ($desde === '' || $hasta === '') {
            return 0.0;
        }

        $inicio = Carbon::parse($desde);
        $fin = Carbon::parse($hasta);
        $total = 0.0;
        $cursor = $inicio->copy()->startOfMonth();

        while ($cursor->lte($fin)) {
            $objetivo = (float) ($montosPorMes[$cursor->format('Y-m')] ?? 0);

            $inicioTramo = $cursor->copy()->max($inicio);
            // startOfDay: `endOfMonth()` cae a las 23:59:59 y Carbon 3 devuelve la
            // diferencia fraccionaria, lo que contaba casi un día de más en cada mes completo de un rango largo.
            $finTramo = $cursor->copy()->endOfMonth()->startOfDay()->min($fin);
            $diasCubiertos = (int) $inicioTramo->diffInDays($finTramo) + 1;

            $total += $objetivo * ($diasCubiertos / $cursor->daysInMonth);
            $cursor->addMonthNoOverflow()->startOfMonth();
        }

        return $total;
    }
}
