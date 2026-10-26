<?php

namespace App\Livewire\Dashboard\Facebook;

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
 * Facebook Ads — Campañas: ranking de todas las campañas con sus métricas
 * dentro del rango Desde/Hasta, y un selector para ver una campaña de forma
 * individual (KPIs + evolución diaria de inversión y resultados). Sirve a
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

    private const ORDENABLES = ['campana', 'inversion', 'alcance', 'impresiones', 'clics', 'ctr', 'cpc', 'cpm', 'frecuencia', 'resultados', 'costo_por_resultado'];

    #[Locked]
    public string $source = 'facebook_ads';

    public ?DataSnapshot $snapshot = null;

    /** Campaña seleccionada para la vista individual; '' = total de todas. */
    public string $campana = '';

    public string $orden = 'inversion';

    public string $direccion = 'desc';

    private ?array $porCampanaCompletoCache = null;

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
        $resultados = (float) $filas->sum('conversiones');

        return [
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
     * Serie diaria de la selección: inversión y resultados por día.
     *
     * @return Collection<int, array{fecha: string, gasto: float, resultados: float}>
     */
    #[Computed]
    public function serieDiaria(): Collection
    {
        return $this->filasSeleccion()
            ->filter(fn (array $f) => filled($f['fecha'] ?? null))
            ->groupBy('fecha')
            ->map(fn (Collection $g, string $fecha) => [
                'fecha' => $fecha,
                'gasto' => (float) $g->sum('gasto'),
                'resultados' => (float) $g->sum('conversiones'),
            ])
            ->sortKeys()
            ->values();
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
