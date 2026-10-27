<?php

namespace App\Livewire\Dashboard\Facebook;

use App\Livewire\Concerns\FiltersDateRange;
use App\Models\DataSnapshot;
use App\Support\FacebookCampaignTable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Facebook Ads — Campañas. Dos pestañas (las maneja la vista con Alpine, sin viaje al servidor):
 *  - "Campañas": 4 KPIs de cabecera, alertas de campañas activas y una tabla compacta con una
 *    fila por campaña (estado, inversión, mensajes de WhatsApp, costo por mensaje, CTR,
 *    frecuencia e índice de eficiencia; el resto de columnas, detrás de "Más columnas").
 *  - "Detalle": una campaña (o el total) con subpestañas Rendimiento / Fatiga / Tráfico / Video.
 * Sirve a Acoficum y a Proderi con el mismo componente (ver `$source`).
 *
 * Solo usa lo que ya guarda `FacebookAdsService` en `por_campana` (una fila por día y campaña) y
 * `campanas_info` (estado, objetivo y presupuesto actuales); el filtrado y la agregación ocurren
 * en PHP sobre el snapshot, sin llamar de nuevo a la API.
 *
 * Igual que Detalle: el histórico crudo se lee desde métodos privados memoizados, nunca desde una
 * propiedad pública (límite de payload de Livewire).
 */
#[Layout('layouts.app')]
class Campanas extends Component
{
    use FiltersDateRange;

    private const ORDENABLES = [
        'campana', 'estado', 'inversion', 'alcance', 'impresiones', 'clics', 'ctr', 'cpc', 'cpm', 'frecuencia',
        'resultados', 'costo_por_resultado', 'mensajes', 'costo_por_mensaje', 'pct_inversion', 'pct_mensajes',
        'indice', 'presupuesto_diario', 'presupuesto_total',
    ];

    /** Días con datos por ventana al comparar fatiga (última semana vs. la anterior). */
    private const VENTANA_FATIGA_DIAS = 7;

    #[Locked]
    public string $source = 'facebook_ads';

    public ?DataSnapshot $snapshot = null;

    /** Campaña seleccionada para la pestaña Detalle; '' = total de todas. */
    public string $campana = '';

    /** Filtro de la tabla: 'activas' (por defecto) o 'todas'. */
    public string $filtro = 'activas';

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

    /** @return array<string, float|int> KPIs de cabecera: toda la cuenta dentro del rango. */
    #[Computed]
    public function totales(): array
    {
        return $this->kpis($this->filasEnRango());
    }

    /** Campañas activas AHORA en Meta (estado actual de la cuenta, no depende del rango). */
    #[Computed]
    public function campanasActivas(): int
    {
        return (int) ($this->snapshot?->payload['campanas_activas'] ?? 0);
    }

    /** @return Collection<int, string> Campañas con actividad en el rango, para el selector. */
    #[Computed]
    public function campanasDisponibles(): Collection
    {
        return $this->filasEnRango()->pluck('campana')->filter()->unique()->sort()->values();
    }

    /**
     * Estado, objetivo y presupuesto por NOMBRE de campaña (las filas diarias traen el
     * nombre; `campanas_info` del snapshot viene indexado por id). Los presupuestos llegan en
     * la unidad mínima de la moneda de la cuenta; el peso colombiano no tiene centavos, así que
     * ya vienen en pesos y se muestran tal cual.
     *
     * @return array<string, array<string, mixed>>
     */
    private function infoPorNombre(): array
    {
        return $this->infoPorNombreCache ??= collect($this->snapshot?->payload['campanas_info'] ?? [])
            ->mapWithKeys(fn (array $c) => [$c['nombre'] ?? '' => [
                'estado' => $c['estado'] ?? null,
                'objetivo' => $c['objetivo'] ?? null,
                'presupuesto_diario' => isset($c['presupuesto_diario']) ? (float) $c['presupuesto_diario'] : null,
                'presupuesto_total' => isset($c['presupuesto_total']) ? (float) $c['presupuesto_total'] : null,
            ]])
            ->all();
    }

    /**
     * ¿Está activa la campaña? Por estado de Meta; si el snapshot no trae `campanas_info`
     * (refresh anterior a esa función o llamada fallida), se aproxima por actividad en los
     * últimos 7 días del dataset.
     *
     * @param  Collection<int, array<string, mixed>>  $filas  Filas de esa campaña.
     */
    private function esActiva(string $nombre, Collection $filas): bool
    {
        $info = $this->infoPorNombre();

        if ($info !== []) {
            return ($info[$nombre]['estado'] ?? null) === 'ACTIVE';
        }

        $ultimaGlobal = collect($this->porCampanaCompleto())->max('fecha');

        return $ultimaGlobal !== null
            && (string) $filas->max('fecha') >= Carbon::parse($ultimaGlobal)->subDays(self::VENTANA_FATIGA_DIAS)->toDateString();
    }

    /**
     * Tabla de campañas: una fila por campaña con sus KPIs en el rango, su estado/objetivo/
     * presupuesto actuales y su eficiencia (% de la inversión vs. % de los mensajes; índice
     * = % mensajes ÷ % inversión, null si en el rango no hubo mensajes). Los porcentajes se
     * calculan sobre TODAS las campañas del rango, antes de aplicar el filtro de la tabla.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function ranking(): Collection
    {
        $porCampana = $this->filasEnRango()->groupBy('campana');
        $gastoTotal = (float) $this->filasEnRango()->sum('gasto');
        $mensajesTotal = (float) $this->filasEnRango()->sum('mensajes');

        $filas = $porCampana->map(function (Collection $grupo, string $nombre) use ($gastoTotal, $mensajesTotal) {
            $k = $this->kpis($grupo);
            $info = $this->infoPorNombre()[$nombre] ?? [];
            $pctInversion = $gastoTotal > 0 ? round(($k['inversion'] / $gastoTotal) * 100, 1) : 0.0;
            $pctMensajes = $mensajesTotal > 0 ? round(($k['mensajes'] / $mensajesTotal) * 100, 1) : 0.0;

            return ['campana' => $nombre] + $k + [
                'activa' => $this->esActiva($nombre, $grupo),
                'estado' => $info['estado'] ?? null,
                'objetivo' => $info['objetivo'] ?? null,
                'presupuesto_diario' => $info['presupuesto_diario'] ?? null,
                'presupuesto_total' => $info['presupuesto_total'] ?? null,
                'pct_inversion' => $pctInversion,
                'pct_mensajes' => $pctMensajes,
                'indice' => $mensajesTotal > 0 && $pctInversion > 0 ? round($pctMensajes / $pctInversion, 2) : null,
            ];
        })->values();

        if ($this->filtro !== 'todas') {
            $filas = $filas->filter(fn (array $f) => $f['activa'])->values();
        }

        $orden = in_array($this->orden, self::ORDENABLES, true) ? $this->orden : 'inversion';
        $clave = fn (array $f) => $f[$orden] ?? -1;

        return $this->direccion === 'asc'
            ? $filas->sortBy($clave, SORT_NATURAL | SORT_FLAG_CASE)->values()
            : $filas->sortByDesc($clave, SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * Tabla estilo Administrador de anuncios para la pestaña Campañas: respeta el filtro
     * Activas/Todas de la tabla compacta.
     *
     * @return array<string, mixed>
     */
    #[Computed]
    public function tablaAds(): array
    {
        $filas = $this->filasEnRango();

        if ($this->filtro !== 'todas') {
            $filas = $filas->groupBy('campana')
                ->filter(fn (Collection $g, string $nombre) => $this->esActiva($nombre, $g))
                ->flatten(1);
        }

        return FacebookCampaignTable::build($filas, $this->snapshot?->payload ?? []);
    }

    /** Tabla estilo Administrador de anuncios de la selección del Detalle (una campaña o el total). @return array<string, mixed> */
    #[Computed]
    public function tablaAdsSeleccion(): array
    {
        return FacebookCampaignTable::build($this->filasSeleccion(), $this->snapshot?->payload ?? []);
    }

    /**
     * Anuncios de la campaña elegida (o de todas) con actividad en el rango. `por_anuncio` solo
     * guarda los últimos días (ver FacebookAdsService::ANUNCIOS_DIAS), así que rangos más largos
     * quedan recortados; `anunciosDesde` informa desde cuándo hay datos.
     *
     * @return array{filas: list<array<string, mixed>>, totales: array<string, mixed>}
     */
    #[Computed]
    public function anuncios(): array
    {
        $filas = $this->filterByDate(collect($this->snapshot?->payload['por_anuncio'] ?? []), 'fecha');

        if ($this->campana !== '') {
            $filas = $filas->where('campana', $this->campana);
        }

        return FacebookCampaignTable::buildAnuncios($filas, $this->snapshot?->payload ?? []);
    }

    /** Primer día con datos a nivel de anuncio (null si el snapshot no los trae). */
    #[Computed]
    public function anunciosDesde(): ?string
    {
        return collect($this->snapshot?->payload['por_anuncio'] ?? [])->min('fecha');
    }

    /** @return int Campañas del rango que quedan fuera del filtro actual (para el aviso "ver todas"). */
    #[Computed]
    public function ocultasPorFiltro(): int
    {
        return $this->filtro === 'todas'
            ? 0
            : $this->filasEnRango()->pluck('campana')->unique()->count() - $this->ranking()->count();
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

    /** Agrupación de los gráficos según el largo del rango: día (≤ 60 días), semana (≤ ~13 meses) o mes. */
    #[Computed]
    public function granularidad(): string
    {
        $dias = $this->diasEnRango();

        return $dias <= 60 ? 'dia' : ($dias <= 400 ? 'semana' : 'mes');
    }

    /**
     * Serie para los gráficos de la selección, agrupada por `granularidad` (la clave `fecha` es el
     * día, el lunes de la semana o el mes `YYYY-MM`). CTR y CPM se recalculan desde los totales
     * de cada periodo.
     *
     * @return Collection<int, array{fecha: string, gasto: float, resultados: float, mensajes: float, ctr: float, cpm: float}>
     */
    #[Computed]
    public function serie(): Collection
    {
        $granularidad = $this->granularidad();

        return $this->filasSeleccion()
            ->filter(fn (array $f) => filled($f['fecha'] ?? null))
            ->groupBy(fn (array $f) => match ($granularidad) {
                'semana' => Carbon::parse($f['fecha'])->startOfWeek()->toDateString(),
                'mes' => substr($f['fecha'], 0, 7),
                default => $f['fecha'],
            })
            ->map(function (Collection $g, string $periodo) {
                $gasto = (float) $g->sum('gasto');
                $impresiones = (int) $g->sum('impresiones');

                return [
                    'fecha' => $periodo,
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
     * Señal de fatiga de un conjunto de filas (una campaña): compara los últimos 7 días con datos
     * contra los 7 anteriores. Fatiga = el CTR cae mientras el CPM (o el costo por mensaje) sube:
     * el público ya vio el anuncio y cada impresión rinde menos. La frecuencia alta cuenta aunque
     * no haya dos semanas que comparar. null si no hay filas con fecha.
     *
     * @param  Collection<int, array<string, mixed>>  $filas
     * @return array{comparable: bool, ctr: float|null, cpm: float|null, costo_mensaje: float|null, nivel: string, motivos: list<string>}|null
     *         `ctr`/`cpm`/`costo_mensaje` son la variación % de la última semana vs. la anterior.
     */
    private function calcularFatiga(Collection $filas): ?array
    {
        $filas = $filas->filter(fn (array $f) => filled($f['fecha'] ?? null));
        $ultima = $filas->max('fecha');

        if ($ultima === null) {
            return null;
        }

        $corte1 = Carbon::parse($ultima)->subDays(self::VENTANA_FATIGA_DIAS)->toDateString();
        $corte2 = Carbon::parse($ultima)->subDays(self::VENTANA_FATIGA_DIAS * 2)->toDateString();
        $reciente = $this->kpis($filas->filter(fn (array $f) => $f['fecha'] > $corte1));
        $previa = $this->kpis($filas->filter(fn (array $f) => $f['fecha'] <= $corte1 && $f['fecha'] > $corte2));
        $comparable = $previa['impresiones'] > 0 && $reciente['impresiones'] > 0;

        $var = fn (float $ahora, float $antes): ?float => $antes > 0 ? round((($ahora - $antes) / $antes) * 100, 1) : null;
        $ctr = $comparable ? $var($reciente['ctr'], $previa['ctr']) : null;
        $cpm = $comparable ? $var($reciente['cpm'], $previa['cpm']) : null;
        $costoMensaje = $comparable ? $var($reciente['costo_por_mensaje'], $previa['costo_por_mensaje']) : null;

        $motivos = [];
        if ($ctr !== null && $ctr <= -20) {
            $motivos[] = "El CTR cayó {$ctr}% frente a la semana anterior.";
        }
        if ($cpm !== null && $cpm >= 15) {
            $motivos[] = "El CPM subió {$cpm}%: cada 1.000 impresiones cuesta más.";
        }
        if ($costoMensaje !== null && $costoMensaje >= 20) {
            $motivos[] = "El costo por mensaje subió {$costoMensaje}%.";
        }
        if ($this->kpis($filas)['frecuencia'] >= 3) {
            $motivos[] = 'La frecuencia ya supera 3: cada persona vio el anuncio 3 o más veces.';
        }

        return [
            'comparable' => $comparable,
            'ctr' => $ctr,
            'cpm' => $cpm,
            'costo_mensaje' => $costoMensaje,
            'nivel' => count($motivos) >= 2 ? 'alerta' : (count($motivos) === 1 ? 'atencion' : 'ok'),
            'motivos' => $motivos,
        ];
    }

    /** @return array<string, mixed>|null Fatiga de la campaña elegida (null con "Todas": solo se evalúa por campaña). */
    #[Computed]
    public function fatiga(): ?array
    {
        return $this->campana === '' ? null : $this->calcularFatiga($this->filasSeleccion());
    }

    /**
     * Campañas activas con alguna señal de fatiga o frecuencia alta, para el aviso de cabecera.
     *
     * @return Collection<int, array{campana: string, nivel: string, motivos: list<string>}>
     */
    #[Computed]
    public function alertas(): Collection
    {
        return $this->filasEnRango()
            ->groupBy('campana')
            ->filter(fn (Collection $g, string $nombre) => $nombre !== '' && $this->esActiva($nombre, $g))
            ->map(fn (Collection $g, string $nombre) => ['campana' => $nombre] + ($this->calcularFatiga($g) ?? ['nivel' => 'ok', 'motivos' => []]))
            ->filter(fn (array $a) => $a['nivel'] !== 'ok')
            ->sortByDesc(fn (array $a) => count($a['motivos']))
            ->values();
    }

    /** @return array<string, mixed>|null Metadatos de la campaña seleccionada. */
    #[Computed]
    public function infoSeleccion(): ?array
    {
        return $this->campana === '' ? null : ($this->infoPorNombre()[$this->campana] ?? null);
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
        $this->direccion = in_array($columna, ['campana', 'estado'], true) ? 'asc' : 'desc';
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

    public function updatedFiltro(): void
    {
        if (! in_array($this->filtro, ['activas', 'todas'], true)) {
            $this->filtro = 'activas';
        }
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
        unset($this->filasEnRango, $this->granularidad, $this->serie);

        $this->dispatch('fb-campanas-chart-update', serie: $this->serie()->values()->all());
    }

    public function render(): View
    {
        return view('livewire.dashboard.facebook.campanas');
    }
}
