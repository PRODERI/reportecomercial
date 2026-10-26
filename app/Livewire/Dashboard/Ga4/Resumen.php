<?php

namespace App\Livewire\Dashboard\Ga4;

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
 * Google Analytics 4 — Resumen, con pestañas (las maneja la vista con Alpine, sin viaje al servidor):
 *  - General: 8 KPIs con comparación contra el periodo anterior, avisos y tendencia de sesiones.
 *  - Canales: calidad del tráfico por canal de adquisición.
 *  - Fuentes y campañas: fuente / medio y campañas (UTM).
 *  - Eventos clave: qué acciones importantes ocurren, por nombre.
 *  - Audiencia: dispositivo y usuarios nuevos vs. recurrentes.
 * Todo dentro del rango Desde/Hasta seleccionado.
 *
 * Notas de agregación (por qué no todo es una simple suma de filas
 * diarias, ver GoogleAnalyticsService::METRICS para el porqué de cada
 * métrica elegida):
 *  - Tasa de Engagement y Tasa de Conversión se recalculan como razones
 *    de totales (engagedSessions/sessions, keyEvents/sessions), no como
 *    promedio de las tasas diarias — promediar razones diarias sesga el
 *    resultado hacia los días con menos tráfico.
 *  - Duración Promedio usa un promedio ponderado por sesiones de cada día
 *    (`averageSessionDuration` no es aditiva entre días en la GA4 Data API).
 *
 * Los snapshots guardados antes de que existieran los reportes nuevos (`por_fuente`,
 * `por_evento_clave`, `por_dispositivo`, `por_tipo_usuario`, y las métricas ampliadas de
 * `por_canal`) no los traen: cada vista lo tolera (valores en 0 / pestaña con aviso) hasta el
 * siguiente refresh.
 *
 * IMPORTANTE — por qué el histórico crudo NO son propiedades públicas: con
 * varios años de datos diarios, estos reportes pueden tener miles de
 * filas. Livewire serializa TODAS las propiedades públicas en cada
 * request, así que guardarlos como `public array` revienta el límite de
 * payload de Livewire (1MB) apenas hay histórico real
 * (`PayloadTooLargeException` — ver Ga4/TopPaginas.php, donde se detectó
 * primero). En cambio, `historico()` relee `$this->snapshot->payload` (memoizado en una
 * propiedad privada) — y `$this->snapshot` (un Eloquent Model) sí es liviano de sincronizar
 * porque Livewire solo viaja su clave primaria y lo re-consulta a la base de datos.
 */
#[Layout('layouts.app')]
class Resumen extends Component
{
    use FiltersDateRange;

    /** Una caída igual o mayor a este % (última semana vs. la anterior) dispara el aviso. */
    private const CAIDA_ALERTA_PCT = 30;

    /** Volumen mínimo de la semana previa para avisar (evita falsas alarmas con poco tráfico). */
    private const MIN_SESIONES_ALERTA = 50;

    private const MIN_EVENTOS_ALERTA = 5;

    /** Valores de `sessionCampaignName` que significan "sin campaña" (no son campañas con UTM). */
    private const SIN_CAMPANA = ['', '(not set)', '(direct)', '(organic)', '(referral)', '(data deleted)'];

    /**
     * Fuente que alimenta la vista (Acoficum o Proderi): el mismo componente
     * sirve a las dos empresas y se distinguen por el default de la ruta.
     * #[Locked] impide que el cliente la cambie desde el navegador.
     */
    #[Locked]
    public string $source = 'ga4';

    public ?DataSnapshot $snapshot = null;

    /** Memoización dentro del mismo request; nunca se sincroniza por Livewire (no es pública). */
    private array $historicoCache = [];

    public function mount(string $source = 'ga4'): void
    {
        abort_unless(in_array($source, ['ga4', 'ga4_proderi'], true), 404);

        $this->source = $source;

        $this->snapshot = DataSnapshot::latestForSource($this->source)->first();

        $fechas = collect($this->porDiaCompleto())->pluck('fecha')->filter();
        $this->initDateRange($fechas->min(), $fechas->max());
    }

    /**
     * Filas de un reporte del snapshot con la fecha ya formateada (`fecha`), sin filtrar.
     *
     * @return array<int, array<string, mixed>>
     */
    private function historico(string $clave): array
    {
        return $this->historicoCache[$clave] ??= collect($this->snapshot?->payload[$clave] ?? [])
            ->map(fn (array $d) => array_merge($d, ['fecha' => $this->formatGa4Date($d['date'] ?? '')]))
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> Histórico completo por día, ordenado. */
    private function porDiaCompleto(): array
    {
        return $this->historicoCache['__por_dia_ordenado'] ??= collect($this->historico('por_dia'))
            ->sortBy('fecha')
            ->values()
            ->all();
    }

    /** GA4 devuelve la dimensión "date" como "YYYYMMDD" sin separadores. */
    private function formatGa4Date(string $raw): string
    {
        if (strlen($raw) !== 8) {
            return $raw;
        }

        return substr($raw, 0, 4).'-'.substr($raw, 4, 2).'-'.substr($raw, 6, 2);
    }

    /** @return Collection<int, array<string, mixed>> Filas de un reporte dentro del rango seleccionado. */
    private function enRango(string $clave): Collection
    {
        return $this->filterByDate(collect($this->historico($clave)), 'fecha');
    }

    /** @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function porDiaFiltrado(): Collection
    {
        return $this->filterByDate(collect($this->porDiaCompleto()), 'fecha');
    }

    /**
     * Los 8 KPIs sobre un conjunto de filas diarias.
     *
     * @param  Collection<int, array<string, mixed>>  $filas
     * @return array<string, float|int>
     */
    private function kpis(Collection $filas): array
    {
        $sesiones = (float) $filas->sum('sessions');

        $duracionPonderada = $sesiones > 0
            ? $filas->sum(fn (array $d) => ($d['averageSessionDuration'] ?? 0) * ($d['sessions'] ?? 0)) / $sesiones
            : 0.0;

        return [
            'sessions' => $sesiones,
            'activeUsers' => (float) $filas->sum('activeUsers'),
            'newUsers' => (float) $filas->sum('newUsers'),
            'engagementRate' => $sesiones > 0 ? round(($filas->sum('engagedSessions') / $sesiones) * 100, 1) : 0.0,
            'averageSessionDuration' => $duracionPonderada,
            'screenPageViews' => (float) $filas->sum('screenPageViews'),
            'keyEvents' => (float) $filas->sum('keyEvents'),
            'conversionRate' => $sesiones > 0 ? round(($filas->sum('keyEvents') / $sesiones) * 100, 1) : 0.0,
        ];
    }

    /** Los 8 KPIs del encabezado. @return array<string, float|int> */
    #[Computed]
    public function resumen(): array
    {
        return $this->kpis($this->porDiaFiltrado());
    }

    /**
     * Periodo inmediatamente anterior, del mismo largo que el rango elegido. null si el rango
     * está vacío o el periodo anterior empezaría antes del primer dato (p. ej. "Todo el
     * período"): comparar contra un periodo incompleto daría una variación engañosa.
     *
     * @return array{0: string, 1: string}|null [desde, hasta]
     */
    private function rangoAnterior(): ?array
    {
        $dias = $this->diasEnRango();
        $primera = collect($this->porDiaCompleto())->min('fecha');

        if ($dias === 0 || $primera === null) {
            return null;
        }

        $hasta = Carbon::parse($this->desde)->subDay();
        $desde = $hasta->copy()->subDays($dias - 1);

        return $desde->toDateString() >= $primera ? [$desde->toDateString(), $hasta->toDateString()] : null;
    }

    /**
     * Variación de cada KPI frente al periodo anterior. Las tasas (engagement y conversión) se
     * comparan en puntos porcentuales; el resto, en %. null en cada KPI sin base de comparación.
     *
     * @return array<string, array{variacion: float|null, unidad: string}>|null null si no hay periodo anterior.
     */
    #[Computed]
    public function comparativa(): ?array
    {
        $rango = $this->rangoAnterior();

        if ($rango === null) {
            return null;
        }

        $antes = $this->kpis(collect($this->porDiaCompleto())->filter(
            fn (array $d) => $d['fecha'] >= $rango[0] && $d['fecha'] <= $rango[1]
        ));
        $ahora = $this->resumen();

        return collect($ahora)->map(function ($valor, string $kpi) use ($antes) {
            $esTasa = in_array($kpi, ['engagementRate', 'conversionRate'], true);

            if ($esTasa) {
                return ['variacion' => $antes['sessions'] > 0 ? round($valor - $antes[$kpi], 1) : null, 'unidad' => 'pts'];
            }

            return ['variacion' => $antes[$kpi] > 0 ? round((($valor - $antes[$kpi]) / $antes[$kpi]) * 100, 1) : null, 'unidad' => '%'];
        })->all();
    }

    /**
     * Avisos de salud del sitio: caída fuerte de sesiones o de eventos clave en la última semana
     * con datos frente a la anterior. Mira todo el histórico (no el rango elegido): es una señal
     * de lo que pasa AHORA (sitio caído, seguimiento roto).
     *
     * @return Collection<int, string>
     */
    #[Computed]
    public function alertas(): Collection
    {
        $dias = collect($this->porDiaCompleto());
        $ultima = $dias->max('fecha');

        if ($ultima === null) {
            return collect();
        }

        $corte1 = Carbon::parse($ultima)->subDays(7)->toDateString();
        $corte2 = Carbon::parse($ultima)->subDays(14)->toDateString();
        $reciente = $dias->filter(fn (array $d) => $d['fecha'] > $corte1);
        $previa = $dias->filter(fn (array $d) => $d['fecha'] <= $corte1 && $d['fecha'] > $corte2);

        $avisos = collect();
        $revisar = [
            ['sessions', 'Las sesiones', self::MIN_SESIONES_ALERTA],
            ['keyEvents', 'Los eventos clave', self::MIN_EVENTOS_ALERTA],
        ];

        foreach ($revisar as [$campo, $nombre, $minimo]) {
            $antes = (float) $previa->sum($campo);
            $ahora = (float) $reciente->sum($campo);

            if ($antes >= $minimo && (($antes - $ahora) / $antes) * 100 >= self::CAIDA_ALERTA_PCT) {
                $pct = round((($antes - $ahora) / $antes) * 100);
                $avisos->push("{$nombre} cayeron {$pct}% en la última semana (".number_format($ahora, 0, ',', '.').' frente a '.number_format($antes, 0, ',', '.').' la semana anterior). Puede ser una baja real de tráfico o un problema de seguimiento o del sitio.');
            }
        }

        return $avisos;
    }

    /**
     * Agrupa filas de sesiones por una dimensión y calcula participación, engagement y conversión
     * desde los totales.
     *
     * @param  Collection<int, array<string, mixed>>  $filas
     * @return Collection<int, array<string, mixed>>
     */
    private function agruparSesiones(Collection $filas, string $dimension, string $alias): Collection
    {
        $total = (float) $filas->sum('sessions');

        return $filas->groupBy(fn (array $f) => (string) ($f[$dimension] ?? '(not set)'))
            ->map(function (Collection $g, string $valor) use ($total, $alias) {
                $sesiones = (float) $g->sum('sessions');
                $eventos = (float) $g->sum('keyEvents');
                $duracion = (float) $g->sum('userEngagementDuration');

                return [
                    $alias => $valor,
                    'sessions' => $sesiones,
                    'participacion' => $total > 0 ? round(($sesiones / $total) * 100, 1) : 0.0,
                    'activeUsers' => (float) $g->sum('activeUsers'),
                    'engagementRate' => $sesiones > 0 ? round(((float) $g->sum('engagedSessions') / $sesiones) * 100, 1) : 0.0,
                    'tiempoSesion' => $sesiones > 0 ? round($duracion / $sesiones) : 0.0,
                    'keyEvents' => $eventos,
                    'conversionRate' => $sesiones > 0 ? round(($eventos / $sesiones) * 100, 1) : 0.0,
                ];
            })
            ->sortByDesc('sessions')
            ->values();
    }

    /** Comparativa por canal de adquisición. @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function porCanalAgrupado(): Collection
    {
        return $this->agruparSesiones($this->enRango('por_canal'), 'sessionDefaultChannelGroup', 'canal');
    }

    /** ¿Trae el snapshot las métricas de calidad por canal (engagement, tiempo)? Los anteriores al cambio, no. */
    #[Computed]
    public function hayCalidadCanal(): bool
    {
        return $this->enRango('por_canal')->sum('engagedSessions') > 0;
    }

    /**
     * Motivos guardados por el conector cuando un reporte falló o fue rechazado, por nombre de
     * reporte (ver GoogleAnalyticsService, `avisos`). Vacío si no hubo ninguno.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function avisos(): array
    {
        return (array) ($this->snapshot?->payload['avisos'] ?? []);
    }

    /** Fuente / medio. @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function porFuenteAgrupado(): Collection
    {
        return $this->agruparSesiones($this->enRango('por_fuente'), 'sessionSourceMedium', 'fuente');
    }

    /** Campañas con UTM (se excluyen las sesiones sin campaña). @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function porCampanaAgrupado(): Collection
    {
        return $this->agruparSesiones(
            $this->enRango('por_fuente')->reject(fn (array $f) => in_array(strtolower((string) ($f['sessionCampaignName'] ?? '')), self::SIN_CAMPANA, true)),
            'sessionCampaignName',
            'campana',
        );
    }

    /**
     * Sesiones de tráfico de pago (medio cpc / paid) que llegan SIN campaña: son anuncios cuyo
     * enlace no lleva UTM, así que GA4 no puede atribuirlos a una campaña concreta.
     *
     * @return array{pago: float, sinCampana: float, pct: float}
     */
    #[Computed]
    public function pagoSinUtm(): array
    {
        $pago = $this->enRango('por_fuente')->filter(function (array $f) {
            $medio = strtolower((string) ($f['sessionSourceMedium'] ?? ''));

            return str_contains($medio, '/ cpc') || str_contains($medio, 'paid') || str_contains($medio, '/ ppc');
        });
        $sin = (float) $pago->filter(fn (array $f) => in_array(strtolower((string) ($f['sessionCampaignName'] ?? '')), self::SIN_CAMPANA, true))->sum('sessions');
        $total = (float) $pago->sum('sessions');

        return ['pago' => $total, 'sinCampana' => $sin, 'pct' => $total > 0 ? round(($sin / $total) * 100, 1) : 0.0];
    }

    /**
     * Eventos clave por nombre: total, % del total, promedio diario y variación de los últimos
     * 7 días del rango frente a los 7 anteriores (null si no hay base de comparación).
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function eventosClave(): Collection
    {
        $filas = $this->enRango('por_evento_clave');
        $total = (float) $filas->sum('keyEvents');
        $dias = max(1, $filas->pluck('fecha')->unique()->count());
        $ultima = $filas->max('fecha');
        $corte1 = $ultima ? Carbon::parse($ultima)->subDays(7)->toDateString() : null;
        $corte2 = $ultima ? Carbon::parse($ultima)->subDays(14)->toDateString() : null;

        return $filas->groupBy('eventName')
            ->map(function (Collection $g, string $evento) use ($total, $dias, $corte1, $corte2) {
                $suma = (float) $g->sum('keyEvents');
                $reciente = (float) $g->filter(fn (array $f) => $f['fecha'] > $corte1)->sum('keyEvents');
                $previa = (float) $g->filter(fn (array $f) => $f['fecha'] <= $corte1 && $f['fecha'] > $corte2)->sum('keyEvents');

                return [
                    'evento' => $evento,
                    'total' => $suma,
                    'pct' => $total > 0 ? round(($suma / $total) * 100, 1) : 0.0,
                    'promedio_diario' => round($suma / $dias, 1),
                    'variacion' => $previa > 0 ? round((($reciente - $previa) / $previa) * 100, 1) : null,
                ];
            })
            ->sortByDesc('total')
            ->values();
    }

    /**
     * Serie diaria de los 5 eventos clave más frecuentes, para el gráfico.
     *
     * @return array{labels: list<string>, datasets: list<array{evento: string, datos: list<float>}>}
     */
    #[Computed]
    public function serieEventos(): array
    {
        $filas = $this->enRango('por_evento_clave');
        $labels = $filas->pluck('fecha')->unique()->sort()->values();

        return [
            'labels' => $labels->all(),
            'datasets' => $this->eventosClave()->take(5)->map(fn (array $e) => [
                'evento' => $e['evento'],
                'datos' => $labels->map(fn (string $f) => (float) $filas->where('fecha', $f)->where('eventName', $e['evento'])->sum('keyEvents'))->all(),
            ])->values()->all(),
        ];
    }

    /** Dispositivo (escritorio / móvil / tablet). @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function dispositivos(): Collection
    {
        return $this->agruparSesiones($this->enRango('por_dispositivo'), 'deviceCategory', 'dispositivo');
    }

    /** Usuarios nuevos vs. recurrentes. @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function tipoUsuario(): Collection
    {
        $nombres = ['new' => 'Nuevos', 'returning' => 'Recurrentes', '(not set)' => 'Sin clasificar'];

        return $this->agruparSesiones($this->enRango('por_tipo_usuario'), 'newVsReturning', 'tipo')
            ->map(fn (array $t) => array_merge($t, ['tipo' => $nombres[$t['tipo']] ?? $t['tipo']]));
    }

    public function verTodoElPeriodoGa4(): void
    {
        $fechas = collect($this->porDiaCompleto())->pluck('fecha')->filter();
        $this->verTodoElPeriodo($fechas->min(), $fechas->max());
        $this->pushChartData();
    }

    /** Preset del "Ver:" — 'todo' depende del dataset (min/max real), el resto son fórmulas de calendario fijas. */
    public function updatedPreset(): void
    {
        if ($this->preset === 'todo') {
            $this->verTodoElPeriodoGa4();

            return;
        }

        $this->aplicarPresetCalendario($this->preset);
        $this->pushChartData();
    }

    public function updatedDesde(): void
    {
        $this->pushChartData();
    }

    public function updatedHasta(): void
    {
        $this->pushChartData();
    }

    #[On('data-refreshed')]
    public function refrescarDesdeSnapshot(): void
    {
        $this->historicoCache = [];
        $this->snapshot = DataSnapshot::latestForSource($this->source)->first();
        $this->pushChartData();
    }

    protected function pushChartData(): void
    {
        unset($this->porDiaFiltrado, $this->eventosClave, $this->serieEventos);

        $this->dispatch(
            'ga4-resumen-chart-update',
            porDia: $this->porDiaFiltrado()->values()->all(),
            eventos: $this->serieEventos(),
        );
    }

    public function render(): View
    {
        return view('livewire.dashboard.ga4.resumen');
    }
}
