<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Métricas de rendimiento por vendedor a partir del snapshot de `crm_acoficum`
 * (`leads` = embudo completo, `negociaciones_ganadas` = ventas con fecha_venta).
 *
 * Los vendedores y las etapas salen de los propios datos: un vendedor o una
 * etapa nuevos en el CRM aparecen sin tocar este código. Las reglas (orden de
 * etapas, códigos de cierre, días para considerar dormido un lead) viven en
 * `config/embudo.php`.
 *
 * Definiciones — cohorte vs. foto actual:
 *  - Embudo y conversión: cohorte de leads CREADOS dentro del rango, vistos en
 *    la etapa en que están hoy. Conversión = de esos leads, cuántos ya son ganados.
 *  - Cartera (abiertos, sin gestionar, pipeline, antigüedad, dormidos): foto de
 *    hoy, sin importar el rango — un lead abierto es trabajo pendiente ahora.
 *  - Ingreso, ticket y tiempo de cierre: ventas con `fecha_venta` en el rango,
 *    igual que `RendimientoComercial`.
 */
class SellerPerformance
{
    /** Clave usada para los leads sin propietario asignado. */
    public const SIN_ASIGNAR = '';

    /**
     * Etapas presentes en los datos, en el orden de `config('embudo.orden')`
     * y con las desconocidas al final.
     *
     * @param  array<int, array<string, mixed>>  $leads
     * @return array<string, string> codigo => nombre
     */
    public function etapas(array $leads): array
    {
        $presentes = collect($leads)
            ->filter(fn (array $l) => filled($l['etapa_codigo'] ?? null))
            ->mapWithKeys(fn (array $l) => [$l['etapa_codigo'] => $l['etapa'] ?: $l['etapa_codigo']]);

        $orden = config('embudo.orden', []);

        // Las etapas configuradas se muestran siempre, aunque aún no tengan leads
        // (p. ej. Perdido en 0): así se ven desde el primer perdido.
        foreach ($orden as $codigo) {
            if (! $presentes->has($codigo)) {
                $presentes->put($codigo, config("embudo.etiquetas.{$codigo}", $codigo));
            }
        }

        return $presentes
            ->sortBy(function (string $nombre, string $codigo) use ($orden) {
                $pos = array_search($codigo, $orden, true);

                return $pos === false ? count($orden) : $pos;
            })
            ->all();
    }

    /**
     * Una fila por vendedor (incluida "sin asignar" si existen leads sin dueño).
     *
     * @param  array<int, array<string, mixed>>  $leads
     * @param  array<int, array<string, mixed>>  $ganadas
     * @return Collection<string, array<string, mixed>> indexada por id de vendedor
     */
    public function porVendedor(array $leads, array $ganadas, string $desde, string $hasta): Collection
    {
        $ids = collect($leads)->pluck('vendedor_id')
            ->merge(collect($ganadas)->pluck('vendedor_id'))
            ->map(fn ($id) => (string) ($id ?? self::SIN_ASIGNAR))
            ->unique()
            ->values();

        return $ids->mapWithKeys(fn (string $id) => [$id => $this->fila($id, $leads, $ganadas, $desde, $hasta)]);
    }

    /**
     * Totales de todo el equipo, con la misma forma que una fila por vendedor.
     *
     * @param  array<int, array<string, mixed>>  $leads
     * @param  array<int, array<string, mixed>>  $ganadas
     * @return array<string, mixed>
     */
    public function equipo(array $leads, array $ganadas, string $desde, string $hasta): array
    {
        return $this->fila(null, $leads, $ganadas, $desde, $hasta);
    }

    /**
     * @param  string|null  $vendedorId  null = todo el equipo
     * @return array<string, mixed>
     */
    private function fila(?string $vendedorId, array $leads, array $ganadas, string $desde, string $hasta): array
    {
        $propios = $vendedorId === null
            ? collect($leads)
            : collect($leads)->filter(fn (array $l) => (string) ($l['vendedor_id'] ?? self::SIN_ASIGNAR) === $vendedorId);

        $ventas = $vendedorId === null
            ? collect($ganadas)
            : collect($ganadas)->filter(fn (array $d) => (string) ($d['vendedor_id'] ?? self::SIN_ASIGNAR) === $vendedorId);

        $ventas = $ventas->filter(fn (array $d) => $this->enRango($d['fecha_venta'] ?? $d['fecha_cierre'] ?? null, $desde, $hasta));

        $cohorte = $propios->filter(fn (array $l) => $this->enRango($l['fecha_creacion'] ?? null, $desde, $hasta));
        $creados = $cohorte->count();
        $ganadosCohorte = $cohorte->where('etapa_codigo', config('embudo.ganada'))->count();
        $perdidos = $cohorte->where('etapa_codigo', config('embudo.perdida'))->count();
        $cerrados = $ganadosCohorte + $perdidos;

        $abiertos = $propios->reject(fn (array $l) => in_array($l['etapa_codigo'] ?? null, [config('embudo.ganada'), config('embudo.perdida')], true));
        $sinGestionar = $abiertos->where('etapa_codigo', config('embudo.sin_gestionar'))->count();

        $hoy = Carbon::today();
        $limite = $hoy->copy()->subDays((int) config('embudo.dias_dormido'))->toDateString();

        $antiguedades = $abiertos
            ->filter(fn (array $l) => filled($l['fecha_creacion'] ?? null))
            ->map(fn (array $l) => Carbon::parse($l['fecha_creacion'])->diffInDays($hoy));

        $duraciones = $ventas
            ->filter(fn (array $d) => filled($d['fecha_creacion'] ?? null) && filled($d['fecha_cierre'] ?? null))
            ->map(fn (array $d) => Carbon::parse($d['fecha_creacion'])->diffInDays(Carbon::parse($d['fecha_cierre'])));

        $ingreso = (float) $ventas->sum('valor');
        $nVentas = $ventas->count();

        return [
            'id' => $vendedorId,
            'creados' => $creados,
            'por_etapa' => $cohorte->countBy('etapa_codigo')->all(),
            'ganados_cohorte' => $ganadosCohorte,
            'conversion' => $creados > 0 ? round($ganadosCohorte / $creados * 100, 1) : null,
            'perdidos' => $perdidos,
            // Perdidos sobre leads ya cerrados (ganados + perdidos); null si aún no hay cierres.
            'tasa_perdida' => $cerrados > 0 ? round($perdidos / $cerrados * 100, 1) : null,
            'abiertos' => $abiertos->count(),
            'sin_gestionar' => $sinGestionar,
            'pct_sin_gestionar' => $abiertos->count() > 0 ? round($sinGestionar / $abiertos->count() * 100, 1) : null,
            'pipeline_valor' => (float) $abiertos->sum('valor'),
            'antiguedad_prom' => $antiguedades->isEmpty() ? null : round($antiguedades->avg(), 1),
            'dormidos' => $abiertos->filter(fn (array $l) => filled($l['fecha_actualizacion'] ?? null) && $l['fecha_actualizacion'] < $limite)->count(),
            'ingreso' => $ingreso,
            'ventas' => $nVentas,
            'ticket' => $nVentas > 0 ? $ingreso / $nVentas : 0.0,
            'tiempo_cierre' => $duraciones->isEmpty() ? null : round($duraciones->avg(), 1),
            'por_origen' => $this->porOrigen($cohorte),
        ];
    }

    /**
     * Leads creados y ganados por origen dentro de la cohorte, para ver qué
     * fuentes le convierten mejor a cada vendedor.
     *
     * @return array<int, array{origen: string, creados: int, ganados: int, conversion: float|null}>
     */
    private function porOrigen(Collection $cohorte): array
    {
        return $cohorte
            ->groupBy(fn (array $l) => $l['origen_id'] ?: 'Sin origen')
            ->map(function (Collection $grupo, string $origen) {
                $ganados = $grupo->where('etapa_codigo', config('embudo.ganada'))->count();

                return [
                    'origen' => $origen,
                    'creados' => $grupo->count(),
                    'ganados' => $ganados,
                    'conversion' => round($ganados / $grupo->count() * 100, 1),
                ];
            })
            ->sortByDesc('creados')
            ->values()
            ->all();
    }

    private function enRango(?string $fecha, string $desde, string $hasta): bool
    {
        $fecha = substr((string) $fecha, 0, 10);

        if ($fecha === '') {
            return false;
        }

        return ($desde === '' || $fecha >= $desde) && ($hasta === '' || $fecha <= $hasta);
    }
}
