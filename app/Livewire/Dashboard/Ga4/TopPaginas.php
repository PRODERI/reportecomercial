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
 * Ranking de páginas más vistas del sitio dentro del rango Desde/Hasta
 * seleccionado (dimensiones `date` + `pagePath` de GA4, ver
 * GoogleAnalyticsService::extract — se agrupa por página después de
 * filtrar por fecha). Gráfico: top 20. Tabla "Detalle por página": todas
 * las páginas del rango, paginada (ver $paginaTabla).
 *
 * IMPORTANTE — por qué el histórico crudo NO es una propiedad pública:
 * con 3 años de datos diarios por página, `por_pagina` puede tener miles
 * de filas. Livewire serializa TODAS las propiedades públicas en cada
 * request (incluso solo para tipear en un input), así que guardarlo como
 * `public array` reventó el límite de payload de Livewire (1MB) apenas el
 * sitio acumuló histórico real (`PayloadTooLargeException`). En cambio,
 * `porPaginaCompleto()` es un método que relee `$this->snapshot->payload`
 * en cada request — y `$this->snapshot` (un Eloquent Model) sí es liviano
 * de sincronizar porque Livewire solo viaja su clave primaria y lo
 * re-consulta a la base de datos, no lo serializa completo.
 */
#[Layout('layouts.app')]
class TopPaginas extends Component
{
    use FiltersDateRange;

    private const POR_PAGINA_TABLA = 20;

    /** Páginas con menos vistas que esto no entran en "Calidad por página" (promedios sin significado). */
    private const MIN_VISTAS_CALIDAD = 20;

    /** Opciones de la métrica del mapa => campo de paises(). */
    private const METRICAS_MAPA = [
        'usuarios' => 'activeUsers',
        'sesiones' => 'sessions',
        'eventos' => 'keyEvents',
    ];

    /** Opciones de orden de "Calidad por página" => campo del agrupado. */
    private const ORDENES_CALIDAD = [
        'tiempo' => 'tiempoUsuario',
        'eventos' => 'keyEvents',
        'entradas' => 'entrances',
        'vistas' => 'screenPageViews',
    ];

    /**
     * Fuente que alimenta la vista (Acoficum o Proderi): el mismo componente
     * sirve a las dos empresas y se distinguen por el default de la ruta.
     * #[Locked] impide que el cliente la cambie desde el navegador.
     */
    #[Locked]
    public string $source = 'ga4';

    public ?DataSnapshot $snapshot = null;

    public int $paginaTabla = 1;

    /** Métrica que colorea el mapa de "Ubicación": usuarios | sesiones | eventos. */
    public string $metricaMapa = 'usuarios';

    /** Orden de "Calidad por página": tiempo | eventos | entradas | vistas. */
    public string $ordenCalidad = 'tiempo';

    /** Memoización dentro del mismo request; nunca se sincroniza por Livewire (no es pública). */
    private ?array $porPaginaCompletoCache = null;

    private ?array $porEntradaCompletoCache = null;

    private ?array $porPaisCompletoCache = null;

    public function mount(string $source = 'ga4'): void
    {
        abort_unless(in_array($source, ['ga4', 'ga4_proderi'], true), 404);

        $this->source = $source;

        $this->snapshot = DataSnapshot::latestForSource($this->source)->first();

        $fechas = collect($this->porPaginaCompleto())->pluck('fecha')->filter();
        $this->initDateRange($fechas->min(), $fechas->max());
    }

    /** @return array<int, array<string, mixed>> Histórico completo (día + página), sin filtrar. */
    private function porPaginaCompleto(): array
    {
        if ($this->porPaginaCompletoCache !== null) {
            return $this->porPaginaCompletoCache;
        }

        return $this->porPaginaCompletoCache = collect($this->snapshot?->payload['por_pagina'] ?? [])
            ->map(fn (array $d) => array_merge($d, ['fecha' => $this->formatGa4Date($d['date'] ?? '')]))
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> Usuarios por día y país, sin filtrar. */
    private function porPaisCompleto(): array
    {
        return $this->porPaisCompletoCache ??= collect($this->snapshot?->payload['por_pais'] ?? [])
            ->map(fn (array $d) => array_merge($d, ['fecha' => $this->formatGa4Date($d['date'] ?? '')]))
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> Entradas (día + página de destino), sin filtrar. */
    private function porEntradaCompleto(): array
    {
        return $this->porEntradaCompletoCache ??= collect($this->snapshot?->payload['por_entrada'] ?? [])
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

    /**
     * Todas las páginas del rango, agrupadas y con el % sobre el total de
     * vistas del rango. La tabla pagina esto; el gráfico solo toma el top 20.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function porPaginaAgrupado(): Collection
    {
        // Entradas por página: sesiones cuya primera página fue esa (reporte por `landingPage`).
        $entradas = $this->filterByDate(collect($this->porEntradaCompleto()), 'fecha')
            ->groupBy('landingPage')
            ->map(fn (Collection $f) => (float) $f->sum('sessions'));

        $agrupado = $this->filterByDate(collect($this->porPaginaCompleto()), 'fecha')
            ->groupBy('pagePath')
            ->map(function (Collection $filas, string $pagePath) use ($entradas) {
                $usuarios = (float) $filas->sum('totalUsers');
                $duracion = (float) $filas->sum('userEngagementDuration');

                return [
                    'pagePath' => $pagePath,
                    'screenPageViews' => (float) $filas->sum('screenPageViews'),
                    'totalUsers' => $usuarios,
                    // Calidad por página (0 en snapshots anteriores a esas métricas, ver hayCalidad()).
                    'tiempoUsuario' => $usuarios > 0 ? round($duracion / $usuarios) : 0.0,
                    'keyEvents' => (float) $filas->sum('keyEvents'),
                    'entrances' => (float) ($entradas[$pagePath] ?? 0),
                ];
            })
            ->sortByDesc('screenPageViews')
            ->values();

        $totalVistas = $agrupado->sum('screenPageViews');

        return $agrupado->map(fn (array $p) => array_merge($p, [
            'porcentaje' => $totalVistas > 0 ? round(($p['screenPageViews'] / $totalVistas) * 100, 1) : 0.0,
        ]));
    }

    #[Computed]
    public function topPaginasGrafico(): Collection
    {
        return $this->porPaginaAgrupado()->take(20);
    }

    /**
     * ¿Trae el snapshot las métricas de calidad por página? Los refresh anteriores a esa
     * ampliación solo tenían vistas y usuarios.
     */
    #[Computed]
    public function hayCalidad(): bool
    {
        return $this->porPaginaAgrupado()->sum('entrances') > 0 || $this->porPaginaAgrupado()->sum('tiempoUsuario') > 0;
    }

    /**
     * Usuarios, sesiones y eventos clave por país dentro del rango, de más a menos usuarios. Los
     * usuarios son la suma de los usuarios activos de cada día (igual que el KPI del Resumen):
     * una misma persona que vuelve otro día se cuenta otra vez.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function paises(): Collection
    {
        $filas = $this->filterByDate(collect($this->porPaisCompleto()), 'fecha');
        $totalUsuarios = (float) $filas->sum('activeUsers');

        return $filas->groupBy(fn (array $f) => (string) ($f['countryId'] ?? ''))
            ->map(function (Collection $g, string $id) use ($totalUsuarios) {
                $sesiones = (float) $g->sum('sessions');
                $usuarios = (float) $g->sum('activeUsers');
                $eventos = (float) $g->sum('keyEvents');

                return [
                    'id' => $id,
                    'pais' => (string) ($g->first()['country'] ?? $id),
                    'activeUsers' => $usuarios,
                    'sessions' => $sesiones,
                    'participacion' => $totalUsuarios > 0 ? round(($usuarios / $totalUsuarios) * 100, 1) : 0.0,
                    'engagementRate' => $sesiones > 0 ? round(((float) $g->sum('engagedSessions') / $sesiones) * 100, 1) : 0.0,
                    'keyEvents' => $eventos,
                ];
            })
            // `countryId` vacío o "(not set)" no se puede ubicar en el mapa, pero sí cuenta en el total.
            ->sortByDesc('activeUsers')
            ->values();
    }

    /**
     * Países para pintar el mapa según la métrica elegida (`$metricaMapa`): solo los que se
     * pueden ubicar (código ISO válido de 2 letras).
     *
     * @return list<array{id: string, pais: string, valor: float}>
     */
    #[Computed]
    public function datosMapa(): array
    {
        $campo = self::METRICAS_MAPA[$this->metricaMapa] ?? 'activeUsers';

        return $this->paises()
            ->filter(fn (array $p) => preg_match('/^[A-Z]{2}$/', $p['id']) === 1 && $p[$campo] > 0)
            ->map(fn (array $p) => ['id' => $p['id'], 'pais' => $p['pais'], 'valor' => $p[$campo]])
            ->values()
            ->all();
    }

    /** @return array{pais: string, pct: float}|null País con más usuarios y su participación (para el titular). */
    #[Computed]
    public function paisPrincipal(): ?array
    {
        $p = $this->paises()->first();

        return $p ? ['pais' => $p['pais'], 'pct' => $p['participacion']] : null;
    }

    /** Texto de la métrica del mapa, para la leyenda y el tooltip. */
    public function etiquetaMapa(): string
    {
        return ['usuarios' => 'Usuarios', 'sesiones' => 'Sesiones', 'eventos' => 'Eventos clave'][$this->metricaMapa] ?? 'Usuarios';
    }

    public function updatedMetricaMapa(): void
    {
        if (! array_key_exists($this->metricaMapa, self::METRICAS_MAPA)) {
            $this->metricaMapa = 'usuarios';
        }

        $this->pushChartData();
    }

    /**
     * Motivo guardado por el conector si Google rechazó métricas ampliadas de páginas (ver
     * GoogleAnalyticsService, `avisos`). null si no hubo rechazo o el snapshot es anterior.
     */
    #[Computed]
    public function avisoCalidad(): ?string
    {
        return $this->snapshot?->payload['avisos']['por_pagina'] ?? null;
    }

    /**
     * "Calidad por página": las 20 mejores según `$ordenCalidad`, ignorando páginas con pocas
     * vistas (un tiempo promedio sobre 3 visitas no significa nada).
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function calidadPaginas(): Collection
    {
        $campo = self::ORDENES_CALIDAD[$this->ordenCalidad] ?? 'tiempoUsuario';

        return $this->porPaginaAgrupado()
            ->filter(fn (array $p) => $p['screenPageViews'] >= self::MIN_VISTAS_CALIDAD)
            ->sortByDesc($campo)
            ->take(20)
            ->values();
    }

    /** @return Collection<int, array<string, mixed>> Página actual de la tabla "Detalle por página". */
    #[Computed]
    public function paginaTablaItems(): Collection
    {
        return $this->porPaginaAgrupado()
            ->forPage($this->paginaTabla, self::POR_PAGINA_TABLA)
            ->values();
    }

    #[Computed]
    public function totalPaginasTabla(): int
    {
        return (int) max(1, ceil($this->porPaginaAgrupado()->count() / self::POR_PAGINA_TABLA));
    }

    public function updatedOrdenCalidad(): void
    {
        if (! array_key_exists($this->ordenCalidad, self::ORDENES_CALIDAD)) {
            $this->ordenCalidad = 'tiempo';
        }
    }

    public function paginaTablaAnterior(): void
    {
        $this->paginaTabla = max(1, $this->paginaTabla - 1);
    }

    public function paginaTablaSiguiente(): void
    {
        $this->paginaTabla = min($this->totalPaginasTabla(), $this->paginaTabla + 1);
    }

    public function verTodoElPeriodoGa4(): void
    {
        $fechas = collect($this->porPaginaCompleto())->pluck('fecha')->filter();
        $this->verTodoElPeriodo($fechas->min(), $fechas->max());
        $this->paginaTabla = 1;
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
        $this->paginaTabla = 1;
        $this->pushChartData();
    }

    public function updatedDesde(): void
    {
        $this->paginaTabla = 1;
        $this->pushChartData();
    }

    public function updatedHasta(): void
    {
        $this->paginaTabla = 1;
        $this->pushChartData();
    }

    #[On('data-refreshed')]
    public function refrescarDesdeSnapshot(): void
    {
        $this->porPaginaCompletoCache = null;
        $this->porEntradaCompletoCache = null;
        $this->porPaisCompletoCache = null;
        $this->snapshot = DataSnapshot::latestForSource($this->source)->first();
        $this->paginaTabla = 1;
        $this->pushChartData();
    }

    protected function pushChartData(): void
    {
        unset($this->porPaginaAgrupado, $this->topPaginasGrafico, $this->paises, $this->datosMapa);

        $this->dispatch('ga4-top-paginas-chart-update', porPagina: $this->topPaginasGrafico()->values()->all());
        $this->dispatch('ga4-mapa-update', datos: $this->datosMapa(), etiqueta: $this->etiquetaMapa());
    }

    public function render(): View
    {
        return view('livewire.dashboard.ga4.top-paginas');
    }
}
