<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Arma la tabla "estilo Administrador de anuncios de Meta" que comparten
 * Facebook/Resumen y Facebook/Detalle: una fila por campaña con atribución,
 * resultados, presupuesto, gasto, alcance, finalización, puja, visitas,
 * clics de enlace, clientes potenciales y una pareja de columnas por cada
 * conversión personalizada de la cuenta, más una fila de totales.
 *
 * Trabaja solo sobre el snapshot ya guardado (filas diarias de `por_campana`,
 * `campanas_info`, `adsets_info` y `conversiones_personalizadas`); nunca llama
 * a la API. Los ratios (costos, CTR) se derivan de los totales, no de promedios.
 */
class FacebookCampaignTable
{
    /** Cómo se llama en Meta cada estrategia de puja. */
    public const PUJAS = [
        'LOWEST_COST_WITHOUT_CAP' => 'Volumen más alto',
        'LOWEST_COST_WITH_BID_CAP' => 'Límite de puja',
        'COST_CAP' => 'Límite de costo',
        'LOWEST_COST_WITH_MIN_ROAS' => 'ROAS mínimo',
    ];

    /**
     * @param  Collection<int, array<string, mixed>>  $filas  Filas diarias ya filtradas por el rango.
     * @param  array<string, mixed>  $payload  Payload completo del snapshot.
     * @return array{filas: list<array<string, mixed>>, totales: array<string, mixed>, personalizadas: array<string, string>}
     */
    public static function build(Collection $filas, array $payload): array
    {
        $info = $payload['campanas_info'] ?? [];
        $adsets = $payload['adsets_info'] ?? [];
        $nombres = $payload['conversiones_personalizadas'] ?? [];

        // Solo se muestran las conversiones personalizadas que sumaron algo en el rango.
        $usadas = [];
        foreach ($filas as $f) {
            foreach (array_keys($f['personalizadas'] ?? []) as $id) {
                $usadas[(string) $id] = $nombres[$id] ?? 'Conversión '.$id;
            }
        }

        $porCampana = $filas->groupBy(fn (array $f) => ($f['campana_id'] ?? '') !== '' ? $f['campana_id'] : $f['campana']);

        $resultado = $porCampana->map(function (Collection $g, string $clave) use ($info, $adsets, $usadas) {
            $meta = $info[$clave] ?? [];
            $ads = $adsets[$clave] ?? [];
            $fila = self::kpis($g, array_keys($usadas), $meta['objetivo'] ?? null);

            return $fila + [
                'campana' => (string) ($g->first()['campana'] ?? ''),
                'estado' => $meta['estado'] ?? null,
                'objetivo' => $meta['objetivo'] ?? null,
                'atribucion' => $ads['atribucion'] ?? null,
                'presupuesto_diario' => $meta['presupuesto_diario'] ?? null,
                'presupuesto_total' => $meta['presupuesto_total'] ?? null,
                'fin' => $meta['fin'] ?? null,
                'puja' => self::PUJAS[$meta['puja'] ?? ($ads['puja'] ?? '')] ?? ($meta['puja'] ?? $ads['puja'] ?? null),
            ];
        })->sortByDesc('gasto')->values()->all();

        $totales = self::kpis($filas, array_keys($usadas), null);
        // El total mezcla objetivos: sus resultados son la suma de los de cada campaña.
        $totales['resultados'] = (float) collect($resultado)->sum('resultados');
        $totales['costo_por_resultado'] = $totales['resultados'] > 0 ? round($totales['gasto'] / $totales['resultados'], 0) : null;

        return [
            'filas' => $resultado,
            'totales' => $totales,
            'personalizadas' => $usadas,
        ];
    }

    /**
     * Una fila por anuncio con las mismas métricas de la tabla de campañas. El objetivo (y por
     * tanto qué cuenta como "resultado") se toma de la campaña a la que pertenece el anuncio.
     *
     * @param  Collection<int, array<string, mixed>>  $filas  Filas diarias de `por_anuncio` ya filtradas.
     * @param  array<string, mixed>  $payload
     * @return array{filas: list<array<string, mixed>>, totales: array<string, mixed>}
     */
    public static function buildAnuncios(Collection $filas, array $payload): array
    {
        $info = $payload['campanas_info'] ?? [];
        $estados = $payload['anuncios_estado'] ?? [];

        $resultado = $filas->groupBy('anuncio_id')->map(function (Collection $g, string $id) use ($info, $estados) {
            $primera = $g->first();

            return self::kpis($g, [], $info[$primera['campana_id'] ?? '']['objetivo'] ?? null) + [
                'anuncio' => (string) ($primera['anuncio'] ?? ''),
                'conjunto' => (string) ($primera['conjunto'] ?? ''),
                'campana' => (string) ($primera['campana'] ?? ''),
                'estado' => $estados[$id] ?? null,
                'mensajes' => (float) $g->sum('mensajes'),
            ];
        })->sortByDesc('gasto')->values()->all();

        $totales = self::kpis($filas, [], null);
        $totales['resultados'] = (float) collect($resultado)->sum('resultados');
        $totales['costo_por_resultado'] = $totales['resultados'] > 0 ? round($totales['gasto'] / $totales['resultados'], 0) : null;
        $totales['mensajes'] = (float) $filas->sum('mensajes');

        return ['filas' => $resultado, 'totales' => $totales];
    }

    /**
     * Métricas de un grupo de filas diarias. "Resultados" sigue la lógica de Meta: depende del
     * objetivo de la campaña (tráfico → visitas a la página, clientes potenciales → leads,
     * resto → conversaciones de mensajes); el total lo recalcula build() sumando las campañas.
     *
     * @param  Collection<int, array<string, mixed>>  $g
     * @param  list<string|int>  $personalizadas
     * @return array<string, mixed>
     */
    private static function kpis(Collection $g, array $personalizadas, ?string $objetivo): array
    {
        $gasto = (float) $g->sum('gasto');
        $impresiones = (int) $g->sum('impresiones');
        $clicsEnlace = (int) $g->sum('clics_enlace');
        $visitas = (float) $g->sum('visitas_pagina');
        $leads = (float) $g->sum('leads');
        $mensajes = (float) $g->sum('mensajes');
        $div = fn (float $a, float $b): ?float => $b > 0 ? round($a / $b, 0) : null;

        // Sin objetivo conocido (snapshot sin `campanas_info`) se usa lo que la campaña sí registró.
        $resultados = match ($objetivo) {
            'OUTCOME_TRAFFIC' => $visitas,
            'OUTCOME_LEADS' => $leads,
            null => $visitas > 0 ? $visitas : ($leads > 0 ? $leads : $mensajes),
            default => $mensajes,
        };

        $fila = [
            'gasto' => $gasto,
            'impresiones' => $impresiones,
            'alcance' => (int) $g->sum('alcance'),
            'resultados' => $resultados,
            'costo_por_resultado' => $div($gasto, $resultados),
            'visitas_pagina' => $visitas,
            'costo_por_visita' => $div($gasto, $visitas),
            'clics_enlace' => $clicsEnlace,
            'ctr_enlace' => $impresiones > 0 ? round(($clicsEnlace / $impresiones) * 100, 2) : null,
            'leads' => $leads,
            'costo_por_lead' => $div($gasto, $leads),
            'personalizadas' => [],
        ];

        foreach ($personalizadas as $id) {
            $total = (float) $g->sum(fn (array $f) => $f['personalizadas'][$id] ?? 0);
            $fila['personalizadas'][$id] = ['cantidad' => $total, 'costo' => $div($gasto, $total)];
        }

        return $fila;
    }
}
