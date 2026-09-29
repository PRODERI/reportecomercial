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
 * Facebook — Página (orgánico): seguidores, vistas de contenido e
 * interacciones sin pauta (Page Insights API, ver
 * FacebookAdsService::getPageOrganicMetrics). Replica el mockup aprobado:
 * "Seguidores Actuales" y el "Detalle mensual" son históricos completos y
 * NO cambian con el filtro Desde/Hasta; el resto de tarjetas y gráficos sí.
 *
 * La "Tendencia de seguidores" NO sale del payload de un solo snapshot:
 * Meta deprecó la métrica `page_fans` (histórico diario de seguidores) en
 * la Graph API — confirmado en vivo contra la cuenta real. En su lugar, se
 * reconstruye a partir de los propios `DataSnapshot` guardados en cada
 * refresh (uno por día, típicamente): cada snapshot ok captura el
 * `seguidores_actuales` de ese momento, así que el histórico de refreshes
 * ES el histórico de seguidores. Esta serie crece con el tiempo a medida
 * que se acumulan refreshes.
 *
 * IMPORTANTE — por qué ninguno de los históricos es una propiedad pública:
 * con suficiente histórico acumulado (`por_dia` con años de datos diarios,
 * `tendenciaSeguidoresCompleta` creciendo un punto por cada refresh),
 * Livewire serializa TODAS las propiedades públicas en cada request, y eso
 * revienta el límite de payload de Livewire (1MB) — ver Ga4/TopPaginas.php,
 * donde se detectó primero (`PayloadTooLargeException`). En cambio, los
 * métodos privados relejen `$this->snapshot->payload` o vuelven a
 * consultar `DataSnapshot` en cada request — y `$this->snapshot` (un
 * Eloquent Model) sí es liviano de sincronizar porque Livewire solo viaja
 * su clave primaria y lo re-consulta a la base de datos.
 */
#[Layout('layouts.app')]
class Pagina extends Component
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

    public int $seguidoresActuales = 0;

    /** Memoización dentro del mismo request; nunca se sincroniza por Livewire (no son públicas). */
    private ?array $porDiaCompletoCache = null;

    private ?array $tendenciaSeguidoresCompletaCache = null;

    public function mount(string $source = 'facebook_ads'): void
    {
        abort_unless(in_array($source, ['facebook_ads', 'facebook_proderi'], true), 404);

        $this->source = $source;

        $this->snapshot = DataSnapshot::latestForSource($this->source)->first();
        $this->seguidoresActuales = $this->snapshot?->payload['pagina_organica']['seguidores_actuales'] ?? 0;

        $fechas = collect($this->porDiaCompleto())->pluck('fecha');
        $this->initDateRange($fechas->first(), $fechas->last());
    }

    /** @return array<int, array<string, mixed>> Vistas/interacciones diarias del último snapshot, sin filtrar. */
    private function porDiaCompleto(): array
    {
        if ($this->porDiaCompletoCache !== null) {
            return $this->porDiaCompletoCache;
        }

        $paginaOrganica = $this->snapshot?->payload['pagina_organica'] ?? [];

        return $this->porDiaCompletoCache = collect($paginaOrganica['por_dia'] ?? [])
            ->sortBy('fecha')
            ->values()
            ->all();
    }

    /** @return array<int, array{fecha: string, seguidores: int}> Un punto por refresh histórico (ver docblock de clase). */
    private function tendenciaSeguidoresCompleta(): array
    {
        if ($this->tendenciaSeguidoresCompletaCache !== null) {
            return $this->tendenciaSeguidoresCompletaCache;
        }

        return $this->tendenciaSeguidoresCompletaCache = DataSnapshot::query()
            ->where('source', $this->source)
            ->where('status', 'ok')
            ->orderBy('extracted_at')
            ->get(['extracted_at', 'payload'])
            ->map(fn (DataSnapshot $s) => [
                'fecha' => $s->extracted_at->toDateString(),
                'seguidores' => $s->payload['pagina_organica']['seguidores_actuales'] ?? null,
            ])
            ->filter(fn (array $d) => $d['seguidores'] !== null)
            ->groupBy('fecha')
            // Si hubo varios refreshes el mismo día, se queda con el más reciente.
            ->map(fn (Collection $porFecha) => $porFecha->last())
            ->values()
            ->all();
    }

    /** @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function serieFiltrada(): Collection
    {
        return $this->filterByDate(collect($this->porDiaCompleto()), 'fecha');
    }

    /** @return Collection<int, array{fecha: string, seguidores: int}> */
    #[Computed]
    public function tendenciaSeguidoresFiltrada(): Collection
    {
        return $this->filterByDate(collect($this->tendenciaSeguidoresCompleta()), 'fecha');
    }

    #[Computed]
    public function crecimientoPct(): ?float
    {
        $serie = $this->tendenciaSeguidoresFiltrada();
        $inicio = $serie->first()['seguidores'] ?? null;
        $fin = $serie->last()['seguidores'] ?? null;

        if (! $inicio) {
            return null;
        }

        return round((($fin - $inicio) / $inicio) * 100, 2);
    }

    /**
     * Detalle mensual: histórico completo, no se filtra por Desde/Hasta (ver mockup).
     *
     * @return Collection<int, array{mes: string, vistas: int|float, interacciones: int|float}>
     */
    #[Computed]
    public function detalleMensual(): Collection
    {
        return collect($this->porDiaCompleto())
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
        $fechas = collect($this->porDiaCompleto())->pluck('fecha');
        $this->verTodoElPeriodo($fechas->first(), $fechas->last());
        $this->pushChartData();
    }

    /**
     * Los canvas de los gráficos viven en `wire:ignore` (para que Livewire
     * no le gane la partida a Chart.js redibujando el DOM), así que no se
     * actualizan solos cuando cambian $desde/$hasta. En vez de eso,
     * despachamos un evento de navegador con la serie ya filtrada; el
     * bloque @script del Blade la recibe vía `$wire.on()` y reconstruye
     * los gráficos manualmente (patrón oficial de Livewire para librerías
     * de terceros que manejan su propio DOM).
     */
    /** Preset del "Ver:" — 'todo' depende del dataset (min/max real), el resto son fórmulas de calendario fijas. */
    public function updatedPreset(): void
    {
        if ($this->preset === 'todo') {
            $this->verTodoElPeriodoPagina();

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
        $this->tendenciaSeguidoresCompletaCache = null;
        $this->mount();
        $this->pushChartData();
    }

    protected function pushChartData(): void
    {
        $this->dispatch(
            'fb-pagina-chart-update',
            serie: $this->serieFiltrada()->values()->all(),
            tendenciaSeguidores: $this->tendenciaSeguidoresFiltrada()->values()->all(),
        );
    }

    public function render(): View
    {
        return view('livewire.dashboard.facebook.pagina');
    }
}
