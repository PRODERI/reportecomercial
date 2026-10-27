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
 * Facebook Ads — Detalle: desglose de KPIs en 3 grupos (Inversión y
 * Alcance, Interacción, Resultados y Costo) + tendencia mensual de
 * inversión, dentro del rango Desde/Hasta seleccionado. Especificación
 * visual exacta acordada con el usuario sobre un mockup real de ACOFICUM.
 * "Campañas Activas" es la única excepción: es estado actual de la cuenta,
 * no depende del rango (ver FacebookAdsService::getActiveCampaignsCount).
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
class Detalle extends Component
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

    public int $campanasActivas = 0;

    /** Memoización dentro del mismo request; nunca se sincroniza por Livewire (no es pública). */
    private ?array $porCampanaCompletoCache = null;

    public function mount(string $source = 'facebook_ads'): void
    {
        abort_unless(in_array($source, ['facebook_ads', 'facebook_proderi'], true), 404);

        $this->source = $source;

        $this->snapshot = DataSnapshot::latestForSource($this->source)->first();
        $this->campanasActivas = $this->snapshot?->payload['campanas_activas'] ?? 0;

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

    /** @return Collection<int, array<string, mixed>> Filas diarias dentro del rango seleccionado, sin agrupar por campaña. */
    #[Computed]
    public function filasEnRango(): Collection
    {
        return $this->filterByDate(collect($this->porCampanaCompleto()), 'fecha');
    }

    /** Tabla estilo Administrador de anuncios de Meta (ver FacebookCampaignTable). @return array<string, mixed> */
    #[Computed]
    public function tablaAds(): array
    {
        return FacebookCampaignTable::build($this->filasEnRango(), $this->snapshot?->payload ?? []);
    }

    /**
     * Los 8 KPIs de las 3 secciones, agregados sobre el rango filtrado.
     * CTR/CPC/CPM/costo por resultado se derivan de los totales (nunca
     * promediando valores diarios) — mismo criterio que Facebook/Resumen.
     *
     * @return array<string, float|int>
     */
    #[Computed]
    public function resumen(): array
    {
        $filas = $this->filasEnRango();
        $gasto = (float) $filas->sum('gasto');
        $impresiones = (int) $filas->sum('impresiones');
        $clics = (int) $filas->sum('clics');
        $resultados = (float) $filas->sum('conversiones');

        return [
            'inversion' => $gasto,
            'alcance' => (int) $filas->sum('alcance'),
            'impresiones' => $impresiones,
            'clics' => $clics,
            'ctr' => $impresiones > 0 ? round(($clics / $impresiones) * 100, 2) : 0.0,
            'cpc' => $clics > 0 ? round($gasto / $clics, 0) : 0.0,
            'cpm' => $impresiones > 0 ? round(($gasto / $impresiones) * 1000, 0) : 0.0,
            'resultados' => $resultados,
            'costo_por_resultado' => $resultados > 0 ? round($gasto / $resultados, 0) : 0.0,
        ];
    }

    /**
     * Inversión mensual: histórico completo, NO se filtra por Desde/Hasta
     * (mismo patrón que Facebook/Resumen y Ventas/RendimientoComercial).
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

    #[On('data-refreshed')]
    public function refrescarDesdeSnapshot(): void
    {
        $this->mount();
        $this->pushChartData();
    }

    protected function pushChartData(): void
    {
        $this->dispatch('fb-detalle-chart-update', tendenciaMensual: $this->tendenciaMensual()->values()->all());
    }

    public function render(): View
    {
        return view('livewire.dashboard.facebook.detalle');
    }
}
