<?php

namespace App\Livewire\Concerns;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Agregaciones comunes de los reportes de Afiliación (Afiliados y Asociados):
 * series por mes/año, día de la semana, hora, rankings de texto libre.
 *
 * Cada elemento es un array con su fecha en la clave `fecha` (CarbonInterface
 * ya en hora de Colombia) o null si no tiene.
 */
trait AgregaReportes
{
    protected const ZONA = 'America/Bogota';

    private const DIAS = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

    private const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    protected function enColombia(?CarbonInterface $fecha): ?CarbonInterface
    {
        return $fecha?->copy()->setTimezone(self::ZONA);
    }

    /** Deja los elementos cuya fecha cae en [desde, hasta]; los sin fecha, solo con "Todo el período". */
    protected function enRango(Collection $items): Collection
    {
        return $items->filter(function (array $i) {
            if ($i['fecha'] === null) {
                return $this->preset === 'todo';
            }

            $dia = $i['fecha']->toDateString();

            return (! $this->desde || $dia >= $this->desde) && (! $this->hasta || $dia <= $this->hasta);
        })->values();
    }

    /**
     * Meses consecutivos con ceros donde no hubo nada. `$metricas` recibe el
     * grupo del mes y devuelve columnas extra (p. ej. ingresos).
     */
    protected function porMes(Collection $items, ?callable $metricas = null): array
    {
        $items = $items->whereNotNull('fecha');

        if ($items->isEmpty()) {
            return [];
        }

        $grupos = $items->groupBy(fn (array $i) => $i['fecha']->format('Y-m'));
        $mes = $items->min('fecha')->copy()->startOfMonth();
        $fin = $items->max('fecha')->copy()->startOfMonth();
        $filas = [];
        $anterior = null;

        while ($mes <= $fin) {
            $clave = $mes->format('Y-m');
            $grupo = $grupos->get($clave, collect());
            $n = $grupo->count();

            $filas[] = array_merge([
                'mes' => $clave,
                'etiqueta' => self::MESES[$mes->month - 1].' '.$mes->year,
                'valor' => $n,
                'variacion' => $anterior ? ($n - $anterior) / $anterior * 100 : null,
            ], $metricas ? $metricas($grupo) : []);

            $anterior = $n;
            $mes = $mes->addMonth();
        }

        return $filas;
    }

    protected function porAnio(Collection $items, ?callable $metricas = null): array
    {
        $filas = [];
        $anterior = null;

        foreach ($items->whereNotNull('fecha')->groupBy(fn (array $i) => $i['fecha']->year)->sortKeys() as $anio => $grupo) {
            $n = $grupo->count();
            $filas[] = array_merge([
                'etiqueta' => (string) $anio,
                'valor' => $n,
                'variacion' => $anterior ? ($n - $anterior) / $anterior * 100 : null,
            ], $metricas ? $metricas($grupo) : []);
            $anterior = $n;
        }

        return $filas;
    }

    protected function porDiaSemana(Collection $items): array
    {
        $conteo = $items->whereNotNull('fecha')->countBy(fn (array $i) => $i['fecha']->dayOfWeekIso);

        return collect(self::DIAS)->map(fn ($dia, $i) => ['etiqueta' => $dia, 'valor' => $conteo->get($i + 1, 0)])->all();
    }

    protected function porHora(Collection $items): array
    {
        $conteo = $items->whereNotNull('fecha')->countBy(fn (array $i) => $i['fecha']->hour);

        return collect(range(0, 23))->map(fn ($h) => ['etiqueta' => sprintf('%02d:00', $h), 'valor' => $conteo->get($h, 0)])->all();
    }

    /**
     * Top N de un campo de texto libre, agrupando variantes de escritura
     * ("BOGOTA", "Bogotá D.C.") bajo la forma más usada. El resto se suma en "Otros".
     */
    protected function ranking(Collection $items, string $campo, ?callable $clave = null, int $top = 10, bool $incluirSinDato = true, bool $textoLibre = true): array
    {
        $clave ??= fn ($v) => $this->clave($v);

        $filas = $items
            ->filter(fn (array $i) => $incluirSinDato || $this->texto($i[$campo]) !== null)
            ->groupBy(fn (array $i) => $this->texto($i[$campo]) === null ? '' : $clave($i[$campo]))
            ->map(fn (Collection $g, string $k) => [
                'etiqueta' => $k === '' ? 'Sin dato' : ($textoLibre ? $this->etiqueta($g->pluck($campo)) : (string) $g->first()[$campo]),
                'valor' => $g->count(),
            ])
            ->sortByDesc('valor')
            ->values();

        $resto = $filas->slice($top);
        $filas = $filas->take($top);

        if ($resto->isNotEmpty()) {
            $filas->push(['etiqueta' => 'Otros ('.$resto->count().')', 'valor' => $resto->sum('valor')]);
        }

        return $filas->all();
    }

    protected function texto(?string $valor): ?string
    {
        $valor = trim((string) $valor);

        return $valor === '' ? null : $valor;
    }

    protected function clave(?string $valor): string
    {
        return Str::of((string) $valor)->ascii()->lower()->replaceMatches('/[^a-z0-9 ]+/', ' ')->squish()->toString();
    }

    protected function claveCiudad(?string $valor): string
    {
        $c = Str::squish((string) preg_replace('/\b(d ?c|distrito capital|colombia)\b/', '', $this->clave($valor)));

        return str_starts_with($c, 'bogota') || $c === 'santafe de bogota' ? 'bogota' : $c;
    }

    /** La forma de escritura más frecuente del grupo; si viene toda en mayúsculas, en tipo título. */
    protected function etiqueta(Collection $variantes): string
    {
        $v = (string) $variantes->map(fn ($x) => trim((string) $x))->countBy()->sortDesc()->keys()->first();

        return $v === mb_strtoupper($v) ? mb_convert_case(mb_strtolower($v), MB_CASE_TITLE) : $v;
    }
}
