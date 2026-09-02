<?php

namespace App\Livewire\Dashboard\Facebook;

use App\Livewire\Concerns\FiltersDateRange;
use App\Models\DataSnapshot;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Facebook — Página (orgánico): seguidores, vistas de contenido e
 * interacciones sin pauta (Page Insights API, ver
 * FacebookAdsService::getPageOrganicMetrics). Replica el mockup aprobado:
 * "Seguidores Actuales" y el "Detalle mensual" son históricos completos y
 * NO cambian con el filtro Desde/Hasta; el resto de tarjetas y gráficos sí.
 */
#[Layout('layouts.app')]
class Pagina extends Component
{
    use FiltersDateRange;

    public ?DataSnapshot $snapshot = null;

    /** @var array<int, array{fecha: string, seguidores: int, vistas: int, interacciones: int}> */
    public array $porDiaCompleto = [];

    public int $seguidoresActuales = 0;

    public function mount(): void
    {
        $this->snapshot = DataSnapshot::latestForSource('facebook_ads')->first();

        $paginaOrganica = $this->snapshot?->payload['pagina_organica'] ?? [];
        $this->seguidoresActuales = $paginaOrganica['seguidores_actuales'] ?? 0;
        $this->porDiaCompleto = collect($paginaOrganica['por_dia'] ?? [])->sortBy('fecha')->values()->all();

        $fechas = collect($this->porDiaCompleto)->pluck('fecha');
        $this->initDateRange($fechas->first(), $fechas->last());
    }

    #[Computed]
    public function serieFiltrada(): Collection
    {
        return $this->filterByDate(collect($this->porDiaCompleto), 'fecha');
    }

    #[Computed]
    public function crecimientoPct(): ?float
    {
        $serie = $this->serieFiltrada;
        $inicio = $serie->first()['seguidores'] ?? null;
        $fin = $serie->last()['seguidores'] ?? null;

        if (! $inicio) {
            return null;
        }

        return round((($fin - $inicio) / $inicio) * 100, 2);
    }

    /** Detalle mensual: histórico completo, no se filtra por Desde/Hasta (ver mockup). */
    #[Computed]
    public function detalleMensual(): Collection
    {
        return collect($this->porDiaCompleto)
            ->groupBy(fn (array $dia) => substr($dia['fecha'], 0, 7))
            ->map(fn (Collection $dias, string $mes) => [
                'mes' => $mes,
                'vistas' => $dias->sum('vistas'),
                'interacciones' => $dias->sum('interacciones'),
            ])
            ->sortKeys()
            ->values();
    }

    public function verTodoElPeriodoPagina(): void
    {
        $fechas = collect($this->porDiaCompleto)->pluck('fecha');
        $this->verTodoElPeriodo($fechas->first(), $fechas->last());
    }

    public function render()
    {
        return view('livewire.dashboard.facebook.pagina');
    }
}
