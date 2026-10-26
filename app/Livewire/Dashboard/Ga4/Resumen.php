<?php

namespace App\Livewire\Dashboard\Ga4;

use App\Livewire\Concerns\FiltersDateRange;
use App\Models\DataSnapshot;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Resumen de Google Analytics 4: 8 KPIs, tendencia diaria de sesiones y
 * comparativa por canal de adquisición, todo dentro del rango Desde/Hasta
 * seleccionado. Especificación visual exacta acordada con el usuario sobre
 * un mockup real de ACOFICUM.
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
 * IMPORTANTE — por qué el histórico crudo NO son propiedades públicas: con
 * varios años de datos diarios, `por_dia`/`por_canal` pueden tener miles de
 * filas. Livewire serializa TODAS las propiedades públicas en cada
 * request, así que guardarlos como `public array` revienta el límite de
 * payload de Livewire (1MB) apenas hay histórico real
 * (`PayloadTooLargeException` — ver Ga4/TopPaginas.php, donde se detectó
 * primero). En cambio, `porDiaCompleto()`/`porCanalCompleto()` son métodos
 * que releen `$this->snapshot->payload` en cada request — y `$this->snapshot`
 * (un Eloquent Model) sí es liviano de sincronizar porque Livewire solo
 * viaja su clave primaria y lo re-consulta a la base de datos.
 */
#[Layout('layouts.app')]
class Resumen extends Component
{
    use FiltersDateRange;

    /**
     * Fuente que alimenta la vista (Acoficum o Proderi): el mismo componente
     * sirve a las dos empresas y se distinguen por el default de la ruta.
     * #[Locked] impide que el cliente la cambie desde el navegador.
     */
    #[Locked]
    public string $source = 'ga4';

    public ?DataSnapshot $snapshot = null;

    /** Memoización dentro del mismo request; nunca se sincroniza por Livewire (no es pública). */
    private ?array $porDiaCompletoCache = null;

    private ?array $porCanalCompletoCache = null;

    public function mount(string $source = 'ga4'): void
    {
        abort_unless(in_array($source, ['ga4', 'ga4_proderi'], true), 404);

        $this->source = $source;

        $this->snapshot = DataSnapshot::latestForSource($this->source)->first();

        $fechas = collect($this->porDiaCompleto())->pluck('fecha')->filter();
        $this->initDateRange($fechas->min(), $fechas->max());
    }

    /** @return array<int, array<string, mixed>> Histórico completo, sin filtrar. */
    private function porDiaCompleto(): array
    {
        if ($this->porDiaCompletoCache !== null) {
            return $this->porDiaCompletoCache;
        }

        return $this->porDiaCompletoCache = collect($this->snapshot?->payload['por_dia'] ?? [])
            ->map(fn (array $d) => array_merge($d, ['fecha' => $this->formatGa4Date($d['date'] ?? '')]))
            ->sortBy('fecha')
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> Histórico completo (día + canal), sin filtrar. */
    private function porCanalCompleto(): array
    {
        if ($this->porCanalCompletoCache !== null) {
            return $this->porCanalCompletoCache;
        }

        return $this->porCanalCompletoCache = collect($this->snapshot?->payload['por_canal'] ?? [])
            ->map(fn (array $d) => array_merge($d, ['fecha' => $this->formatGa4Date($d['date'] ?? '')]))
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

    /** @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function porDiaFiltrado(): Collection
    {
        return $this->filterByDate(collect($this->porDiaCompleto()), 'fecha');
    }

    /** Los 8 KPIs del encabezado. @return array<string, float|int> */
    #[Computed]
    public function resumen(): array
    {
        $filas = $this->porDiaFiltrado();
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

    /** Comparativa por canal de adquisición. @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function porCanalAgrupado(): Collection
    {
        return $this->filterByDate(collect($this->porCanalCompleto()), 'fecha')
            ->groupBy('sessionDefaultChannelGroup')
            ->map(function (Collection $filas, string $canal) {
                $sesiones = (float) $filas->sum('sessions');
                $eventos = (float) $filas->sum('keyEvents');

                return [
                    'canal' => $canal,
                    'sessions' => $sesiones,
                    'keyEvents' => $eventos,
                    'conversionRate' => $sesiones > 0 ? round(($eventos / $sesiones) * 100, 1) : 0.0,
                ];
            })
            ->sortByDesc('sessions')
            ->values();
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
        $this->porDiaCompletoCache = null;
        $this->porCanalCompletoCache = null;
        $this->snapshot = DataSnapshot::latestForSource($this->source)->first();
        $this->pushChartData();
    }

    protected function pushChartData(): void
    {
        $this->dispatch('ga4-resumen-chart-update', porDia: $this->porDiaFiltrado()->values()->all());
    }

    public function render(): View
    {
        return view('livewire.dashboard.ga4.resumen');
    }
}
