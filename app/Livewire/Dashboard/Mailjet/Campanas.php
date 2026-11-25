<?php

namespace App\Livewire\Dashboard\Mailjet;

use App\Livewire\Concerns\FiltersDateRange;
use App\Models\DataSnapshot;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Mailjet — Campañas de correo (Acoficum): KPIs del rango, tendencia
 * mensual, tabla de campañas ordenable, rendimiento por lista de contactos
 * y enlaces con más clics. Todo se filtra por la fecha de envío de cada
 * campaña (hora de Bogotá, ver MailjetService::ZONA).
 *
 * Definiciones (las mismas de "Mis campañas" en Mailjet, para que los
 * números cuadren con lo que ve el equipo allá):
 *  - Tasa de entrega  = entregados / procesados
 *  - Tasa de apertura = abiertos / entregados
 *  - Clics / aperturas (CTOR) = clics / abiertos — es la columna "Clics" de Mailjet
 *  - CTR              = clics / entregados
 *  - Rebote           = rebotes (duros + suaves) / procesados
 *  - Bajas y spam     = sobre entregados
 * Las tasas de un rango se calculan sobre los TOTALES, no promediando las
 * tasas de cada campaña: una campaña de 22 correos no pesa igual que una de 5.000.
 *
 * El histórico crudo no es propiedad pública (ver CLAUDE.md, regla del
 * payload de Livewire): se relee de `$this->snapshot->payload` con
 * memoización en propiedades privadas.
 */
#[Layout('layouts.app')]
class Campanas extends Component
{
    use FiltersDateRange;

    /** Columnas por las que se puede ordenar la tabla de campañas. */
    private const ORDENABLES = ['fecha_envio', 'procesados', 'tasa_apertura', 'ctor', 'ctr', 'tasa_rebote', 'bajas'];

    /** Filas visibles de la tabla de campañas antes de "Ver todas". */
    private const FILAS_INICIALES = 25;

    /** Enlaces que se muestran en "Enlaces con más clics". */
    private const TOP_ENLACES = 15;

    public ?DataSnapshot $snapshot = null;

    public string $orden = 'fecha_envio';

    public string $direccion = 'desc';

    public bool $verTodas = false;

    /** @var array<string, array<int, array<string, mixed>>> */
    private array $cache = [];

    public function mount(): void
    {
        $this->snapshot = DataSnapshot::latestForSource('mailjet')->first();

        $fechas = collect($this->campanasCompletas())->pluck('fecha')->filter();
        $this->initDateRange($fechas->min(), $fechas->max());
    }

    /** @return array<int, array<string, mixed>> Todas las campañas del snapshot, con sus tasas. */
    private function campanasCompletas(): array
    {
        return $this->cache['campanas'] ??= collect($this->snapshot?->payload['campanas'] ?? [])
            ->map(fn (array $c) => array_merge($c, $this->tasas($c)))
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function enlacesCompletos(): array
    {
        return $this->cache['enlaces'] ??= (array) ($this->snapshot?->payload['enlaces'] ?? []);
    }

    /**
     * @param  array<string, mixed>  $t  Totales (procesados, entregados, abiertos, clics, rebotes, bajas, spam).
     * @return array<string, float>
     */
    private function tasas(array $t): array
    {
        $pct = fn ($a, $b) => $b > 0 ? round(($a / $b) * 100, 2) : 0.0;

        return [
            'tasa_entrega' => $pct($t['entregados'] ?? 0, $t['procesados'] ?? 0),
            'tasa_apertura' => $pct($t['abiertos'] ?? 0, $t['entregados'] ?? 0),
            'ctor' => $pct($t['clics'] ?? 0, $t['abiertos'] ?? 0),
            'ctr' => $pct($t['clics'] ?? 0, $t['entregados'] ?? 0),
            'tasa_rebote' => $pct($t['rebotes'] ?? 0, $t['procesados'] ?? 0),
            'tasa_bajas' => $pct($t['bajas'] ?? 0, $t['entregados'] ?? 0),
            'tasa_spam' => $pct($t['spam'] ?? 0, $t['entregados'] ?? 0),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $campanas
     * @return array<string, int>
     */
    private function totales(Collection $campanas): array
    {
        return collect(['procesados', 'entregados', 'abiertos', 'clics', 'rebotes', 'rebotes_duros', 'rebotes_suaves', 'bloqueados', 'spam', 'bajas'])
            ->mapWithKeys(fn (string $campo) => [$campo => (int) $campanas->sum($campo)])
            ->all();
    }

    /** @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function campanasFiltradas(): Collection
    {
        return $this->filterByDate(collect($this->campanasCompletas()), 'fecha');
    }

    /** KPIs del encabezado. @return array<string, int|float> */
    #[Computed]
    public function resumen(): array
    {
        $totales = $this->totales($this->campanasFiltradas());

        return array_merge($totales, $this->tasas($totales), ['campanas' => $this->campanasFiltradas()->count()]);
    }

    /**
     * Tendencia por mes de envío.
     *
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function porMes(): array
    {
        return $this->campanasFiltradas()
            ->groupBy(fn (array $c) => substr($c['fecha'], 0, 7))
            ->sortKeys()
            ->map(function (Collection $g, string $mes) {
                $t = $this->totales($g);

                return array_merge($t, $this->tasas($t), [
                    'mes' => $mes,
                    'etiqueta' => Carbon::createFromFormat('Y-m', $mes)->locale('es')->isoFormat('MMM YYYY'),
                    'campanas' => $g->count(),
                ]);
            })
            ->values()
            ->all();
    }

    /** Campañas del rango ordenadas según la columna elegida. @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function campanasOrdenadas(): Collection
    {
        $ordenadas = $this->campanasFiltradas()->sortBy($this->orden, SORT_REGULAR, $this->direccion === 'desc')->values();

        return $this->verTodas ? $ordenadas : $ordenadas->take(self::FILAS_INICIALES);
    }

    /**
     * Rendimiento por lista de contactos: ayuda a ver qué audiencia responde
     * mejor y cuál acumula rebotes (lista para depurar).
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function porLista(): Collection
    {
        return $this->campanasFiltradas()
            ->groupBy(fn (array $c) => $c['lista'] ?? 'Sin lista (segmento o envío directo)')
            ->map(function (Collection $g, string $lista) {
                $t = $this->totales($g);

                return array_merge($t, $this->tasas($t), ['lista' => $lista, 'campanas' => $g->count()]);
            })
            ->sortByDesc('procesados')
            ->values();
    }

    /**
     * Enlaces con más clics únicos entre las campañas del rango. Se agrupan
     * por la URL sin parámetros (?utm_…, tokens), para que el mismo destino
     * etiquetado distinto en cada campaña sume en una sola fila.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function enlacesTop(): Collection
    {
        $ids = $this->campanasFiltradas()->pluck('id')->flip();

        return collect($this->enlacesCompletos())
            ->filter(fn (array $e) => $ids->has($e['campana_id']))
            ->groupBy(fn (array $e) => strtok($e['url'], '?#'))
            ->map(fn (Collection $g, string $url) => [
                'url' => $url,
                'clics_unicos' => (int) $g->sum('clics_unicos'),
                'clics_totales' => (int) $g->sum('clics_totales'),
                'campanas' => $g->pluck('campana_id')->unique()->count(),
            ])
            ->sortByDesc('clics_unicos')
            ->take(self::TOP_ENLACES)
            ->values();
    }

    /** ¿El rango incluye campañas más viejas que las que tienen datos de enlaces? */
    #[Computed]
    public function enlacesParciales(): bool
    {
        $conEnlaces = collect($this->enlacesCompletos())->pluck('campana_id')->flip();

        return $this->campanasFiltradas()->contains(fn (array $c) => $c['clics'] > 0 && ! $conEnlaces->has($c['id']));
    }

    /** @return array<string, string> Motivos guardados por el conector cuando una consulta accesoria falló. */
    #[Computed]
    public function avisos(): array
    {
        return (array) ($this->snapshot?->payload['avisos'] ?? []);
    }

    public function ordenarPor(string $columna): void
    {
        abort_unless(in_array($columna, self::ORDENABLES, true), 400);

        $this->direccion = $this->orden === $columna && $this->direccion === 'desc' ? 'asc' : 'desc';
        $this->orden = $columna;
    }

    public function verTodoElPeriodoMailjet(): void
    {
        $fechas = collect($this->campanasCompletas())->pluck('fecha')->filter();
        $this->verTodoElPeriodo($fechas->min(), $fechas->max());
        $this->pushChartData();
    }

    public function updatedPreset(): void
    {
        if ($this->preset === 'todo') {
            $this->verTodoElPeriodoMailjet();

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
        $this->cache = [];
        $this->snapshot = DataSnapshot::latestForSource('mailjet')->first();
        $this->pushChartData();
    }

    protected function pushChartData(): void
    {
        unset($this->campanasFiltradas, $this->porMes);

        $this->dispatch('mailjet-chart-update', porMes: $this->porMes());
    }

    public function render(): View
    {
        return view('livewire.dashboard.mailjet.campanas', ['filasIniciales' => self::FILAS_INICIALES]);
    }
}
