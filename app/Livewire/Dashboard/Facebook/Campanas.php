<?php

namespace App\Livewire\Dashboard\Facebook;

use App\Livewire\Concerns\FiltersDateRange;
use App\Models\DataSnapshot;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Facebook Ads — Campañas: ranking de todas las campañas con sus métricas
 * dentro del rango Desde/Hasta, y un selector para ver una campaña de forma
 * individual (KPIs + evolución diaria de inversión, resultados y mensajes de WhatsApp). Sirve a
 * Acoficum y a Proderi con el mismo componente (ver `$source`).
 *
 * Solo usa lo que ya guarda `FacebookAdsService` en `por_campana` (una fila
 * por día y campaña); el filtrado y la agregación ocurren en PHP sobre el
 * snapshot, sin llamar de nuevo a la API.
 *
 * Igual que Detalle: el histórico crudo se lee desde un método privado
 * memoizado, nunca desde una propiedad pública (límite de payload de Livewire).
 */
#[Layout('layouts.app')]
class Campanas extends Component
{
    use FiltersDateRange;

    private const ORDENABLES = ['campana', 'inversion', 'alcance', 'impresiones', 'clics', 'ctr', 'cpc', 'cpm', 'frecuencia', 'resultados', 'costo_por_resultado', 'mensajes', 'costo_por_mensaje'];

    #[Locked]
    public string $source = 'facebook_ads';

    public ?DataSnapshot $snapshot = null;

    /** Campaña seleccionada para la vista individual; '' = total de todas. */
    public string $campana = '';

    public string $orden = 'inversion';

    public string $direccion = 'desc';

    private ?array $porCampanaCompletoCache = null;

    private ?array $infoPorNombreCache = null;

    public function mount(string $source = 'facebook_ads'): void
    {
        abort_unless(in_array($source, ['facebook_ads', 'facebook_proderi'], true), 404);

        $this->source = $source;
        $this->snapshot = DataSnapshot::latestForSource($this->source)->first();

        $fechas = collect($this->porCampanaCompleto())->pluck('fecha')->filter();
        $this->initDateRange($fechas->min(), $fechas->max());
    }

    /** @return array<int, array<string, mixed>> */
    private function porCampanaCompleto(): array
    {
        return $this->porCampanaCompletoCache ??= $this->snapshot?->payload['por_campana'] ?? [];
    }

    /** @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function filasEnRango(): Collection
    {
        return $this->filterByDate(collect($this->porCampanaCompleto()), 'fecha');
    }

    /**
     * Calcula los KPIs derivados desde totales (nunca promediando valores
     * diarios), igual que Facebook/Detalle.
     *
     * @param  Collection<int, array<string, mixed>>  $filas
     * @return array<string, float|int>
     */
    private function kpis(Collection $filas): array
    {
        $gasto = (float) $filas->sum('gasto');
        $impresiones = (int) $filas->sum('impresiones');
        $clics = (int) $filas->sum('clics');
        $alcance = (int) $filas->sum('alcance');
        // Resultados = todas las acciones de Meta (incluye reproducciones, reacciones...); se conserva
        // como referencia general junto a los mensajes.
        $resultados = (float) $filas->sum('conversiones');
        // Mensajes de WhatsApp/Messenger iniciados (ver FacebookAdsService::ACTION_MENSAJES);
        // las filas guardadas antes de agregar este campo cuentan 0 hasta el siguiente refresh.
        $mensajes = (float) $filas->sum('mensajes');
        // Calidad del tráfico y video: como `mensajes`, valen 0 en filas guardadas antes de existir.
        $clicsEnlace = (int) $filas->sum('clics_enlace');
        $visitas = (float) $filas->sum('visitas_pagina');
        $video3s = (float) $filas->sum('video_3s');
        $thruplay = (float) $filas->sum('thruplay');
        $pct = fn (float $parte, float $total): float => $total > 0 ? round(($parte / $total) * 100, 1) : 0.0;

        return [
            'clics_enlace' => $clicsEnlace,
            'ctr_enlace' => $impresiones > 0 ? round(($clicsEnlace / $impresiones) * 100, 2) : 0.0,
            'visitas_pagina' => $visitas,
            'tasa_visita' => $pct($visitas, (float) $clicsEnlace),
            'costo_por_visita' => $visitas > 0 ? round($gasto / $visitas, 0) : 0.0,
            'video_3s' => $video3s,
            'thruplay' => $thruplay,
            'ret_25' => $pct((float) $filas->sum('video_p25'), $video3s),
            'ret_50' => $pct((float) $filas->sum('video_p50'), $video3s),
            'ret_75' => $pct((float) $filas->sum('video_p75'), $video3s),
            'ret_100' => $pct((float) $filas->sum('video_p100'), $video3s),
            'costo_por_video_3s' => $video3s > 0 ? round($gasto / $video3s, 1) : 0.0,
            'costo_por_thruplay' => $thruplay > 0 ? round($gasto / $thruplay, 0) : 0.0,
            'inversion' => $gasto,
            'alcance' => $alcance,
            'impresiones' => $impresiones,
            'clics' => $clics,
            'ctr' => $impresiones > 0 ? round(($clics / $impresiones) * 100, 2) : 0.0,
            'cpc' => $clics > 0 ? round($gasto / $clics, 0) : 0.0,
            'cpm' => $impresiones > 0 ? round(($gasto / $impresiones) * 1000, 0) : 0.0,
            'frecuencia' => $alcance > 0 ? round($impresiones / $alcance, 2) : 0.0,
            'resultados' => $resultados,
            'costo_por_resultado' => $resultados > 0 ? round($gasto / $resultados, 0) : 0.0,
            'mensajes' => $mensajes,
            'costo_por_mensaje' => $mensajes > 0 ? round($gasto / $mensajes, 0) : 0.0,
        ];
    }

    /** @return Collection<int, string> Campañas con actividad en el rango, para el selector. */
    #[Computed]
    public function campanasDisponibles(): Collection
    {
        return $this->filasEnRango()->pluck('campana')->filter()->unique()->sort()->values();
    }

    /**
     * Ranking: una fila por campaña con sus KPIs en el rango, ordenado
     * según `$orden`/`$direccion`.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function ranking(): Collection
    {
        $filas = $this->filasEnRango()
            ->groupBy('campana')
            ->map(fn (Collection $grupo, string $nombre) => ['campana' => $nombre] + $this->kpis($grupo))
            ->values();

        $orden = in_array($this->orden, self::ORDENABLES, true) ? $this->orden : 'inversion';

        return $this->direccion === 'asc'
            ? $filas->sortBy($orden, SORT_NATURAL | SORT_FLAG_CASE)->values()
            : $filas->sortByDesc($orden, SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** @return array<string, float|int> KPIs de la selección (una campaña o el total). */
    #[Computed]
    public function seleccion(): array
    {
        return $this->kpis($this->filasSeleccion());
    }

    /** @return Collection<int, array<string, mixed>> */
    private function filasSeleccion(): Collection
    {
        $filas = $this->filasEnRango();

        return $this->campana === ''
            ? $filas
            : $filas->where('campana', $this->campana);
    }

    /**
     * Serie diaria de la selección: inversión, resultados, mensajes, CTR y CPM por día
     * (los dos últimos alimentan el gráfico de señales de fatiga).
     *
     * @return Collection<int, array{fecha: string, gasto: float, resultados: float, mensajes: float, ctr: float, cpm: float}>
     */
    #[Computed]
    public function serieDiaria(): Collection
    {
        return $this->filasSeleccion()
            ->filter(fn (array $f) => filled($f['fecha'] ?? null))
            ->groupBy('fecha')
            ->map(function (Collection $g, string $fecha) {
                $gasto = (float) $g->sum('gasto');
                $impresiones = (int) $g->sum('impresiones');

                return [
                    'fecha' => $fecha,
                    'gasto' => $gasto,
                    'resultados' => (float) $g->sum('conversiones'),
                    'mensajes' => (float) $g->sum('mensajes'),
                    'ctr' => $impresiones > 0 ? round(((int) $g->sum('clics') / $impresiones) * 100, 2) : 0.0,
                    'cpm' => $impresiones > 0 ? round(($gasto / $impresiones) * 1000, 0) : 0.0,
                ];
            })
            ->sortKeys()
            ->values();
    }

    /**
     * Señal de fatiga de la selección: compara los últimos 7 días con datos contra los 7
     * anteriores. Fatiga = el CTR cae mientras el CPM (o el costo por mensaje) sube: el
     * público ya vio el anuncio y cada impresión rinde menos. null si no hay dos ventanas.
     *
     * @return array{ctr: float, cpm: float, costo_mensaje: float|null, nivel: string, motivos: list<string>}|null
     *         Los tres primeros son variación % reciente vs. anterior.
     */
    #[Computed]
    public function fatiga(): ?array
    {
        $filas = $this->filasSeleccion()->filter(fn (array $f) => filled($f['fecha'] ?? null));
        $ultima = $filas->max('fecha');

        if ($ultima === null) {
            return null;
        }

        $corte1 = Carbon::parse($ultima)->subDays(7)->toDateString();
        $corte2 = Carbon::parse($ultima)->subDays(14)->toDateString();
        $reciente = $this->kpis($filas->filter(fn (array $f) => $f['fecha'] > $corte1));
        $previa = $this->kpis($filas->filter(fn (array $f) => $f['fecha'] <= $corte1 && $f['fecha'] > $corte2));

        if ($previa['impresiones'] === 0 || $reciente['impresiones'] === 0) {
            return null;
        }

        $var = fn (float $ahora, float $antes): ?float => $antes > 0 ? round((($ahora - $antes) / $antes) * 100, 1) : null;
        $ctr = $var($reciente['ctr'], $previa['ctr']) ?? 0.0;
        $cpm = $var($reciente['cpm'], $previa['cpm']) ?? 0.0;
        $costoMensaje = $var($reciente['costo_por_mensaje'], $previa['costo_por_mensaje']);

        $motivos = [];
        if ($ctr <= -20) {
            $motivos[] = "El CTR cayó {$ctr}% frente a la semana anterior.";
        }
        if ($cpm >= 15) {
            $motivos[] = "El CPM subió {$cpm}%: cada 1.000 impresiones cuesta más.";
        }
        if ($costoMensaje !== null && $costoMensaje >= 20) {
            $motivos[] = "El costo por mensaje subió {$costoMensaje}%.";
        }
        if ($this->seleccion()['frecuencia'] >= 3) {
            $motivos[] = 'La frecuencia ya supera 3: cada persona vio el anuncio 3 o más veces.';
        }

        return [
            'ctr' => $ctr,
            'cpm' => $cpm,
            'costo_mensaje' => $costoMensaje,
            'nivel' => count($motivos) >= 2 ? 'alerta' : (count($motivos) === 1 ? 'atencion' : 'ok'),
            'motivos' => $motivos,
        ];
    }

    /**
     * Estado, objetivo y presupuesto por NOMBRE de campaña (las filas diarias traen el
     * nombre; `campanas_info` del snapshot viene indexado por id). Presupuesto en pesos:
     * Meta lo entrega en la unidad mínima de la moneda de la cuenta (centavos), de ahí `/ 100`.
     *
     * @return array<string, array<string, mixed>>
     */
    private function infoPorNombre(): array
    {
        return $this->infoPorNombreCache ??= collect($this->snapshot?->payload['campanas_info'] ?? [])
            ->mapWithKeys(fn (array $c) => [$c['nombre'] ?? '' => [
                'estado' => $c['estado'] ?? null,
                'objetivo' => $c['objetivo'] ?? null,
                'presupuesto_diario' => isset($c['presupuesto_diario']) ? (float) $c['presupuesto_diario'] / 100 : null,
                'presupuesto_total' => isset($c['presupuesto_total']) ? (float) $c['presupuesto_total'] / 100 : null,
            ]])
            ->all();
    }

    /** @return array<string, mixed>|null Metadatos de la campaña seleccionada. */
    #[Computed]
    public function infoSeleccion(): ?array
    {
        return $this->campana === '' ? null : ($this->infoPorNombre()[$this->campana] ?? null);
    }

    /**
     * Eficiencia de la inversión: % de la inversión total que se lleva cada campaña frente al
     * % de los mensajes que trae. Índice > 1 = rinde más de lo que cuesta; < 1 = se lleva más
     * inversión que mensajes. Sin mensajes en el rango, el índice no aplica (null).
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function eficiencia(): Collection
    {
        $filas = $this->ranking();
        $gastoTotal = (float) $filas->sum('inversion');
        $mensajesTotal = (float) $filas->sum('mensajes');

        return $filas->map(function (array $f) use ($gastoTotal, $mensajesTotal) {
            $pctInversion = $gastoTotal > 0 ? round(($f['inversion'] / $gastoTotal) * 100, 1) : 0.0;
            $pctMensajes = $mensajesTotal > 0 ? round(($f['mensajes'] / $mensajesTotal) * 100, 1) : 0.0;
            $info = $this->infoPorNombre()[$f['campana']] ?? [];

            return [
                'campana' => $f['campana'],
                'pct_inversion' => $pctInversion,
                'pct_mensajes' => $pctMensajes,
                'indice' => $mensajesTotal > 0 && $pctInversion > 0 ? round($pctMensajes / $pctInversion, 2) : null,
                'frecuencia' => $f['frecuencia'],
                'estado' => $info['estado'] ?? null,
                'objetivo' => $info['objetivo'] ?? null,
                'presupuesto_diario' => $info['presupuesto_diario'] ?? null,
                'presupuesto_total' => $info['presupuesto_total'] ?? null,
            ];
        })->sortByDesc('pct_inversion')->values();
    }

    /** Clic en el encabezado de columna: alterna dirección o cambia de columna. */
    public function ordenarPor(string $columna): void
    {
        if (! in_array($columna, self::ORDENABLES, true)) {
            return;
        }

        if ($this->orden === $columna) {
            $this->direccion = $this->direccion === 'desc' ? 'asc' : 'desc';

            return;
        }

        $this->orden = $columna;
        $this->direccion = $columna === 'campana' ? 'asc' : 'desc';
    }

    public function verCampana(string $nombre): void
    {
        $this->campana = $nombre;
        $this->pushChartData();
    }

    public function updatedCampana(): void
    {
        $this->pushChartData();
    }

    public function verTodoElPeriodoFacebook(): void
    {
        $fechas = collect($this->porCampanaCompleto())->pluck('fecha')->filter();
        $this->verTodoElPeriodo($fechas->min(), $fechas->max());
        $this->pushChartData();
    }

    public function updatedPreset(): void
    {
        if ($this->preset === 'todo') {
            $this->verTodoElPeriodoFacebook();

            return;
        }

        $this->aplicarPresetCalendario($this->preset);
        $this->pushChartData();
    }

    public function updatedDesde(): void
    {
        $this->resetCampanaSiSaleDelRango();
        $this->pushChartData();
    }

    public function updatedHasta(): void
    {
        $this->resetCampanaSiSaleDelRango();
        $this->pushChartData();
    }

    /** Si la campaña elegida ya no tiene actividad en el nuevo rango, vuelve al total. */
    private function resetCampanaSiSaleDelRango(): void
    {
        unset($this->filasEnRango, $this->campanasDisponibles);

        if ($this->campana !== '' && ! $this->campanasDisponibles()->contains($this->campana)) {
            $this->campana = '';
        }
    }

    #[On('data-refreshed')]
    public function refrescarDesdeSnapshot(): void
    {
        $this->mount($this->source);
        $this->pushChartData();
    }

    protected function pushChartData(): void
    {
        unset($this->filasEnRango, $this->serieDiaria);

        $this->dispatch('fb-campanas-chart-update', serie: $this->serieDiaria()->values()->all());
    }

    public function render(): View
    {
        return view('livewire.dashboard.facebook.campanas');
    }
}
