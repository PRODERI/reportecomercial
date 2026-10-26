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
 * Facebook Ads — Eventos: seguimiento de los eventos del Pixel / conjuntos de datos de Meta
 * (PageView, Lead, clics de botones...), sumados por día. Selector de conjunto de datos, KPIs,
 * gráfico por día, tabla por evento con tendencia y avisos de eventos que dejaron de llegar.
 * Sirve a Acoficum y a Proderi con el mismo componente (ver `$source`).
 *
 * Lee `eventos_pixel` del snapshot de Facebook (ver FacebookAdsService::getPixelEvents), que
 * solo cubre los últimos ~30 días: Meta no conserva más historia de estos conteos.
 *
 * Igual que las demás vistas de Facebook: el histórico crudo se lee desde métodos privados
 * memoizados, nunca desde una propiedad pública (límite de payload de Livewire).
 */
#[Layout('layouts.app')]
class Eventos extends Component
{
    use FiltersDateRange;

    /** Un evento "dejó de llegar" si promediaba al menos esto por día y lleva 2 días en cero. */
    private const MIN_PROMEDIO_ALERTA = 3;

    #[Locked]
    public string $source = 'facebook_ads';

    public ?DataSnapshot $snapshot = null;

    /** Id del conjunto de datos elegido. */
    public string $pixel = '';

    private ?array $pixelsCache = null;

    public function mount(string $source = 'facebook_ads'): void
    {
        abort_unless(in_array($source, ['facebook_ads', 'facebook_proderi'], true), 404);

        $this->source = $source;
        $this->snapshot = DataSnapshot::latestForSource($this->source)->first();

        // Por defecto, el conjunto de datos con más eventos.
        if ($this->pixel === '' || ! collect($this->pixels())->contains('id', $this->pixel)) {
            $this->pixel = (string) (collect($this->pixels())
                ->sortByDesc(fn (array $p) => collect($p['eventos'])->sum('cantidad'))
                ->first()['id'] ?? '');
        }

        $fechas = $this->filasPixel()->pluck('fecha');
        $this->initDateRange($fechas->min(), $fechas->max());
    }

    /** @return list<array<string, mixed>> */
    private function pixels(): array
    {
        return $this->pixelsCache ??= $this->snapshot?->payload['eventos_pixel'] ?? [];
    }

    /** @return Collection<int, array{fecha: string, evento: string, cantidad: int}> Todo el histórico del conjunto elegido. */
    private function filasPixel(): Collection
    {
        $elegido = collect($this->pixels())->firstWhere('id', $this->pixel);

        return collect($elegido['eventos'] ?? []);
    }

    /** @return Collection<int, array{id: string, nombre: string}> */
    #[Computed]
    public function pixelsDisponibles(): Collection
    {
        return collect($this->pixels())->map(fn (array $p) => ['id' => $p['id'], 'nombre' => $p['nombre'] ?: $p['id']])->values();
    }

    /** @return Collection<int, array{fecha: string, evento: string, cantidad: int}> */
    #[Computed]
    public function filasEnRango(): Collection
    {
        return $this->filterByDate($this->filasPixel(), 'fecha');
    }

    /**
     * Resumen por evento dentro del rango: total, % del total, promedio diario y variación de
     * los últimos 7 días del rango frente a los 7 anteriores (null si no hay base de comparación).
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function resumenEventos(): Collection
    {
        $filas = $this->filasEnRango();
        $total = (int) $filas->sum('cantidad');
        $dias = max(1, $filas->pluck('fecha')->unique()->count());
        $ultima = $filas->max('fecha');
        $corte1 = $ultima ? Carbon::parse($ultima)->subDays(7)->toDateString() : null;
        $corte2 = $ultima ? Carbon::parse($ultima)->subDays(14)->toDateString() : null;

        return $filas->groupBy('evento')
            ->map(function (Collection $g, string $evento) use ($total, $dias, $corte1, $corte2) {
                $suma = (int) $g->sum('cantidad');
                $reciente = (int) $g->filter(fn (array $f) => $f['fecha'] > $corte1)->sum('cantidad');
                $previa = (int) $g->filter(fn (array $f) => $f['fecha'] <= $corte1 && $f['fecha'] > $corte2)->sum('cantidad');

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

    /** @return array{total: int, tasa_lead: float|null} KPIs de cabecera; la tasa solo existe si hay PageView y Lead. */
    #[Computed]
    public function resumen(): array
    {
        $porEvento = $this->resumenEventos()->pluck('total', 'evento');
        $visitas = (int) ($porEvento['PageView'] ?? 0);
        $leads = (int) ($porEvento['Lead'] ?? 0);

        return [
            'total' => (int) $porEvento->sum(),
            'tasa_lead' => $visitas > 0 && isset($porEvento['Lead']) ? round(($leads / $visitas) * 100, 2) : null,
        ];
    }

    /**
     * Eventos que solían llegar y llevan 2 días en cero (mira todo el histórico del conjunto,
     * no el rango elegido: es una señal de salud del seguimiento, p. ej. un pixel desinstalado).
     *
     * @return Collection<int, array{evento: string, promedio: float}>
     */
    #[Computed]
    public function inactivos(): Collection
    {
        $todo = $this->filasPixel();
        $ultima = $todo->max('fecha');

        if ($ultima === null) {
            return collect();
        }

        $corte = Carbon::parse($ultima)->subDay()->toDateString(); // los 2 últimos días: corte y última

        return $todo->groupBy('evento')
            ->map(function (Collection $g, string $evento) use ($corte) {
                $antes = $g->filter(fn (array $f) => $f['fecha'] < $corte);
                $dias = max(1, $antes->pluck('fecha')->unique()->count());

                return [
                    'evento' => $evento,
                    'promedio' => round($antes->sum('cantidad') / $dias, 1),
                    'reciente' => (int) $g->filter(fn (array $f) => $f['fecha'] >= $corte)->sum('cantidad'),
                ];
            })
            ->filter(fn (array $e) => $e['reciente'] === 0 && $e['promedio'] >= self::MIN_PROMEDIO_ALERTA)
            ->map(fn (array $e) => ['evento' => $e['evento'], 'promedio' => $e['promedio']])
            ->values();
    }

    /**
     * Series para el gráfico: el evento más frecuente (barras, eje izquierdo) y los demás
     * (líneas, eje derecho; hasta 5) por día del rango.
     *
     * @return array{labels: list<string>, datasets: list<array{evento: string, principal: bool, datos: list<int>}>}
     */
    #[Computed]
    public function serie(): array
    {
        $filas = $this->filasEnRango();
        $labels = $filas->pluck('fecha')->unique()->sort()->values();
        $eventos = $this->resumenEventos()->pluck('evento')->take(6)->values();

        return [
            'labels' => $labels->all(),
            'datasets' => $eventos->map(fn (string $evento, int $i) => [
                'evento' => $evento,
                'principal' => $i === 0,
                'datos' => $labels->map(fn (string $f) => (int) $filas->where('fecha', $f)->where('evento', $evento)->sum('cantidad'))->all(),
            ])->all(),
        ];
    }

    public function verTodoElPeriodoEventos(): void
    {
        $fechas = $this->filasPixel()->pluck('fecha');
        $this->verTodoElPeriodo($fechas->min(), $fechas->max());
        $this->pushChartData();
    }

    public function updatedPreset(): void
    {
        if ($this->preset === 'todo') {
            $this->verTodoElPeriodoEventos();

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

    public function updatedPixel(): void
    {
        $this->verTodoElPeriodoEventos();
    }

    #[On('data-refreshed')]
    public function refrescarDesdeSnapshot(): void
    {
        $this->mount($this->source);
        $this->pushChartData();
    }

    protected function pushChartData(): void
    {
        unset($this->filasEnRango, $this->resumenEventos, $this->serie);

        $this->dispatch('fb-eventos-chart-update', serie: $this->serie());
    }

    public function render(): View
    {
        return view('livewire.dashboard.facebook.eventos');
    }
}
