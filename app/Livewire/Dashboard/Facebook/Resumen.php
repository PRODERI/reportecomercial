<?php

namespace App\Livewire\Dashboard\Facebook;

use App\Livewire\Concerns\FiltersDateRange;
use App\Models\DataSnapshot;
use App\Support\FacebookCampaignTable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Resumen de campañas pagadas de Facebook Ads (Marketing API): 8 KPIs,
 * tendencia mensual de inversión (histórico completo, sin filtrar) y
 * comparativa por campaña (filtrada por el rango Desde/Hasta seleccionado).
 * Especificación visual exacta acordada con el usuario sobre un mockup real
 * de ACOFICUM. Posible porque `FacebookAdsService::getCampaignInsights`
 * trae granularidad diaria por campaña (`time_increment=1`); todo se agrupa
 * aquí, después de filtrar por fecha cuando corresponde.
 *
 * IMPORTANTE — por qué el histórico crudo NO es una propiedad pública: con
 * varios años de datos diarios por campaña, `por_campana` puede tener
 * miles de filas. Livewire serializa TODAS las propiedades públicas en
 * cada request, así que guardarlo como `public array` revienta el límite
 * de payload de Livewire (1MB) apenas hay histórico real
 * (`PayloadTooLargeException` — ver Ga4/TopPaginas.php, donde se detectó
 * primero). En cambio, `porCampanaCompleto()` es un método que relee
 * `$this->snapshot->payload` en cada request — y `$this->snapshot` (un
 * Eloquent Model) sí es liviano de sincronizar porque Livewire solo viaja
 * su clave primaria y lo re-consulta a la base de datos.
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
    public string $source = 'facebook_ads';

    public ?DataSnapshot $snapshot = null;

    /** Memoización dentro del mismo request; nunca se sincroniza por Livewire (no es pública). */
    private ?array $porCampanaCompletoCache = null;

    public function mount(string $source = 'facebook_ads'): void
    {
        abort_unless(in_array($source, ['facebook_ads', 'facebook_proderi'], true), 404);

        $this->source = $source;

        $this->snapshot = DataSnapshot::latestForSource($this->source)->first();

        $fechas = collect($this->porCampanaCompleto())->pluck('fecha')->filter();
        $this->initDateRange($fechas->min(), $fechas->max());
    }

    /** @return array<int, array<string, mixed>> Histórico completo, sin filtrar. */
    private function porCampanaCompleto(): array
    {
        if ($this->porCampanaCompletoCache !== null) {
            return $this->porCampanaCompletoCache;
        }

        /** @var array<int, array<string, mixed>> $porCampana */
        $porCampana = $this->snapshot?->payload['por_campana'] ?? [];

        return $this->porCampanaCompletoCache = $porCampana;
    }

    /**
     * Comparativa por campaña dentro del rango seleccionado. CTR y CPC se
     * derivan de los totales agrupados (clics/impresiones, gasto/clics) en
     * vez de promediar los CTR/CPC diarios que devuelve Facebook — es la
     * forma correcta de agregar esas razones.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function porCampanaAgrupado(): Collection
    {
        return $this->filterByDate(collect($this->porCampanaCompleto()), 'fecha')
            ->groupBy('campana')
            ->map(function (Collection $filas, string $campana) {
                $gasto = (float) $filas->sum('gasto');
                $impresiones = (int) $filas->sum('impresiones');
                $clics = (int) $filas->sum('clics');
                $resultados = (float) $filas->sum('conversiones');

                return [
                    'campana' => $campana,
                    'gasto' => $gasto,
                    'impresiones' => $impresiones,
                    'clics' => $clics,
                    'ctr' => $impresiones > 0 ? round(($clics / $impresiones) * 100, 2) : 0.0,
                    'alcance' => (int) $filas->sum('alcance'),
                    'resultados' => $resultados,
                    'costo_por_resultado' => $resultados > 0 ? round($gasto / $resultados, 0) : 0.0,
                ];
            })
            ->sortByDesc('gasto')
            ->values();
    }

    /** Tabla estilo Administrador de anuncios de Meta (ver FacebookCampaignTable). @return array<string, mixed> */
    #[Computed]
    public function tablaAds(): array
    {
        return FacebookCampaignTable::build(
            $this->filterByDate(collect($this->porCampanaCompleto()), 'fecha'),
            $this->snapshot?->payload ?? [],
        );
    }

    /** Los 8 KPIs del encabezado, agregados sobre la comparativa ya filtrada. @return array<string, float|int> */
    #[Computed]
    public function resumen(): array
    {
        $filas = $this->porCampanaAgrupado();
        $gasto = (float) $filas->sum('gasto');
        $impresiones = (int) $filas->sum('impresiones');
        $clics = (int) $filas->sum('clics');
        $resultados = (float) $filas->sum('resultados');

        return [
            'inversion' => $gasto,
            'impresiones' => $impresiones,
            'clics' => $clics,
            'ctr' => $impresiones > 0 ? round(($clics / $impresiones) * 100, 2) : 0.0,
            'cpc' => $clics > 0 ? round($gasto / $clics, 0) : 0.0,
            'alcance' => (int) $filas->sum('alcance'),
            'resultados' => $resultados,
            'costo_por_resultado' => $resultados > 0 ? round($gasto / $resultados, 0) : 0.0,
        ];
    }

    /**
     * Tendencia de inversión mensual: histórico completo, NO se filtra por
     * Desde/Hasta (así lo especifica el mockup aprobado — mismo patrón que
     * "Tendencia de ingresos mensuales" en Ventas/RendimientoComercial).
     *
     * @return Collection<int, array{mes: string, gasto: float}>
     */
    #[Computed]
    public function tendenciaMensual(): Collection
    {
        return collect($this->porCampanaCompleto())
            ->filter(fn (array $d) => filled($d['fecha'] ?? null))
            ->groupBy(fn (array $d) => substr($d['fecha'], 0, 7))
            ->map(fn (Collection $filas, string $mes) => ['mes' => $mes, 'gasto' => (float) $filas->sum('gasto')])
            ->sortKeys()
            ->values();
    }

    public function verTodoElPeriodoFacebook(): void
    {
        $fechas = collect($this->porCampanaCompleto())->pluck('fecha')->filter();
        $this->verTodoElPeriodo($fechas->min(), $fechas->max());
        $this->pushChartData();
    }

    /** Preset del "Ver:" — 'todo' depende del dataset (min/max real), el resto son fórmulas de calendario fijas. */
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
        $this->pushChartData();
    }

    public function updatedHasta(): void
    {
        $this->pushChartData();
    }

    /** Recarga desde el snapshot más reciente y avisa al gráfico (ver Pagina.php para el porqué del dispatch). */
    #[On('data-refreshed')]
    public function refrescarDesdeSnapshot(): void
    {
        $this->porCampanaCompletoCache = null;
        $this->snapshot = DataSnapshot::latestForSource($this->source)->first();
        $this->pushChartData();
    }

    protected function pushChartData(): void
    {
        $this->dispatch('fb-resumen-chart-update', tendenciaMensual: $this->tendenciaMensual()->values()->all());
    }

    public function render(): View
    {
        return view('livewire.dashboard.facebook.resumen');
    }
}
