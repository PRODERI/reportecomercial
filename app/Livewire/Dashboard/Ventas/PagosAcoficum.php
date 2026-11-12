<?php

namespace App\Livewire\Dashboard\Ventas;

use App\Livewire\Concerns\FiltersDateRange;
use App\Models\DataSnapshot;
use App\Models\PagosVenta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Ventas — Pagos Acoficum: lo que realmente se cobró y qué se pagó, tomado del
 * Portal de Pagos (tablas `pagos_*`, sincronizadas de forma incremental por
 * `PagosAcoficumSync`). Complementa al CRM, que dice lo que se vendió: aquí se
 * ve lo cobrado. No hay cruce fila a fila entre ambos.
 *
 * Reglas de negocio:
 *  - Un pago cuenta como ingreso solo si su estado es `paid`, y se ubica en el
 *    tiempo por `paid_at`. Los fallidos/pendientes/reembolsados se ubican por
 *    su fecha de creación y alimentan la tasa de aprobación.
 *  - Los montos nunca se suman entre monedas: todo se calcula para UNA moneda
 *    (selector), por defecto COP.
 *
 * Los pagos del rango se leen de la base en cada request (método privado
 * memoizado); nada voluminoso es propiedad pública de Livewire.
 */
#[Layout('layouts.app')]
class PagosAcoficum extends Component
{
    use FiltersDateRange;

    public ?DataSnapshot $snapshot = null;

    public string $moneda = 'COP';

    private ?Collection $pagadasCache = null;

    private const COLUMNAS = [
        'id', 'amount', 'paid_at', 'customer_id', 'product_name', 'product_type', 'plan_interval',
        'payment_method', 'card_brand', 'country', 'city', 'economic_sector', 'person_type',
        'coupon_code', 'discount_amount', 'dian_status', 'invoice_total',
    ];

    private const ESTADOS = [
        'paid' => 'Aprobado', 'failed' => 'Fallido', 'pending' => 'Pendiente',
        'refunded' => 'Reembolsado', 'cancelled' => 'Cancelado',
    ];

    private const METODOS = ['card' => 'Tarjeta', 'pse' => 'PSE', 'nequi' => 'Nequi', 'transfer' => 'Transferencia', 'cash' => 'Efectivo'];

    private const INTERVALOS = ['yearly' => 'Anual', 'monthly' => 'Mensual', 'quarterly' => 'Trimestral', 'semiannual' => 'Semestral', 'weekly' => 'Semanal'];

    public function mount(): void
    {
        $this->snapshot = DataSnapshot::latestForSource('pagos_acoficum')->first();

        $monedas = $this->monedas();
        if ($monedas !== [] && ! in_array($this->moneda, $monedas, true)) {
            $this->moneda = $monedas[0];
        }

        $this->verTodoElPeriodoPagos();
    }

    #[On('data-refreshed')]
    public function refrescarDesdeBase(): void
    {
        $this->snapshot = DataSnapshot::latestForSource('pagos_acoficum')->first();
        $this->limpiar();
        $this->pushChartData();
    }

    private function verTodoElPeriodoPagos(): void
    {
        $r = PagosVenta::pagadas()->selectRaw('MIN(paid_at) as mn, MAX(paid_at) as mx')->first();
        $this->verTodoElPeriodo($r?->mn ? substr((string) $r->mn, 0, 10) : null, $r?->mx ? substr((string) $r->mx, 0, 10) : null);
    }

    public function updatedPreset(): void
    {
        if ($this->preset === 'todo') {
            $this->verTodoElPeriodoPagos();
        } else {
            $this->aplicarPresetCalendario($this->preset);
        }

        $this->limpiar();
        $this->pushChartData();
    }

    public function updatedDesde(): void
    {
        $this->limpiar();
        $this->pushChartData();
    }

    public function updatedHasta(): void
    {
        $this->limpiar();
        $this->pushChartData();
    }

    public function updatedMoneda(): void
    {
        $this->limpiar();
        $this->pushChartData();
    }

    private function limpiar(): void
    {
        $this->pagadasCache = null;
        unset($this->kpis, $this->estados, $this->porProducto, $this->porTipo, $this->porMetodo, $this->porPais,
            $this->porCiudad, $this->porSector, $this->porPersona, $this->fallos, $this->clientes, $this->cupones,
            $this->facturacion, $this->tendenciaMensual, $this->tendenciaDiaria);
    }

    private function pushChartData(): void
    {
        $this->dispatch('pagos-chart-update', ...$this->datosGraficos());
    }

    /** @return array<int, string> */
    #[Computed]
    public function monedas(): array
    {
        return PagosVenta::pagadas()->whereNotNull('currency')->distinct()->orderBy('currency')->pluck('currency')->all();
    }

    public function haySincronizacion(): bool
    {
        return PagosVenta::query()->exists();
    }

    public function ultimaSincronizacion(): ?Carbon
    {
        $v = DB::table('pagos_sync_states')->where('resource', 'ventas')->value('cursor_at');

        return $v ? Carbon::parse($v) : null;
    }

    private function inicio(): Carbon
    {
        return Carbon::parse($this->desde ?: '1970-01-01')->startOfDay();
    }

    private function fin(): Carbon
    {
        return Carbon::parse($this->hasta ?: now()->toDateString())->endOfDay();
    }

    /** @return Collection<int, PagosVenta> Pagos aprobados del rango en la moneda elegida. */
    private function pagadas(): Collection
    {
        return $this->pagadasCache ??= PagosVenta::pagadas()
            ->where('currency', $this->moneda)
            ->whereBetween('paid_at', [$this->inicio(), $this->fin()])
            ->get(self::COLUMNAS);
    }

    /** Todos los pagos (cualquier estado) del rango, ubicados por fecha de pago o de creación. */
    private function todosEnRango(Carbon $inicio, Carbon $fin)
    {
        return PagosVenta::where('currency', $this->moneda)
            ->whereRaw('COALESCE(paid_at, api_created_at) BETWEEN ? AND ?', [$inicio, $fin]);
    }

    private function ingresoEntre(Carbon $inicio, Carbon $fin): float
    {
        return (float) PagosVenta::pagadas()->where('currency', $this->moneda)->whereBetween('paid_at', [$inicio, $fin])->sum('amount');
    }

    /** @return array<string, float|int|null> */
    #[Computed]
    public function kpis(): array
    {
        $p = $this->pagadas();
        $ingreso = (float) $p->sum('amount');
        $pagos = $p->count();
        $clientes = $p->pluck('customer_id')->filter()->unique();

        $dias = max(1, $this->diasEnRango());
        $anterior = $this->ingresoEntre($this->inicio()->copy()->subDays($dias), $this->inicio()->copy()->subSecond());

        // Cliente nuevo = su primer pago aprobado de toda la historia cae dentro del rango.
        $nuevos = $clientes->isEmpty() ? 0 : PagosVenta::pagadas()
            ->whereNotNull('customer_id')
            ->groupBy('customer_id')
            ->havingRaw('MIN(paid_at) BETWEEN ? AND ?', [$this->inicio(), $this->fin()])
            ->get(['customer_id'])
            ->count();

        $estados = $this->estados;
        $aprobados = $estados['paid']['pagos'] ?? 0;
        $fallidos = $estados['failed']['pagos'] ?? 0;

        return [
            'ingreso' => $ingreso,
            'pagos' => $pagos,
            'ticket' => $pagos > 0 ? $ingreso / $pagos : 0.0,
            'clientes' => $clientes->count(),
            'nuevos' => $nuevos,
            'recurrentes' => max(0, $clientes->count() - $nuevos),
            'aprobacion' => ($aprobados + $fallidos) > 0 ? round($aprobados / ($aprobados + $fallidos) * 100, 1) : null,
            'descuentos' => (float) $p->sum('discount_amount'),
            'anterior' => $anterior,
            'crecimiento' => $anterior > 0 ? round(($ingreso - $anterior) / $anterior * 100, 1) : null,
        ];
    }

    /** @return array<string, array{etiqueta: string, pagos: int, monto: float}> */
    #[Computed]
    public function estados(): array
    {
        return $this->todosEnRango($this->inicio(), $this->fin())
            ->selectRaw('status, COUNT(*) as n, COALESCE(SUM(amount), 0) as monto')
            ->groupBy('status')
            ->get()
            ->mapWithKeys(fn ($r) => [$r->status => [
                'etiqueta' => self::ESTADOS[$r->status] ?? ucfirst((string) $r->status),
                'pagos' => (int) $r->n,
                'monto' => (float) $r->monto,
            ]])
            ->sortByDesc('pagos')
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function agrupar(callable $clave, ?int $limite = null): array
    {
        $total = (float) $this->pagadas()->sum('amount');

        return $this->pagadas()
            ->groupBy($clave)
            ->map(fn (Collection $g, $nombre) => [
                'nombre' => $nombre,
                'pagos' => $g->count(),
                'ingreso' => (float) $g->sum('amount'),
                'ticket' => $g->count() > 0 ? (float) $g->sum('amount') / $g->count() : 0.0,
                'clientes' => $g->pluck('customer_id')->filter()->unique()->count(),
                'pct' => $total > 0 ? round((float) $g->sum('amount') / $total * 100, 1) : 0.0,
            ])
            ->sortByDesc('ingreso')
            ->when($limite, fn ($c) => $c->take($limite))
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    #[Computed]
    public function porProducto(): array
    {
        return $this->agrupar(fn ($p) => $p->product_name ?: 'Sin producto');
    }

    /** Pago único vs. suscripción (por su periodicidad). */
    #[Computed]
    public function porTipo(): array
    {
        return $this->agrupar(fn ($p) => $p->product_type === 'one_time'
            ? 'Pago único'
            : 'Suscripción '.mb_strtolower(self::INTERVALOS[$p->plan_interval] ?? (string) $p->plan_interval));
    }

    #[Computed]
    public function porMetodo(): array
    {
        return $this->agrupar(fn ($p) => (self::METODOS[$p->payment_method] ?? ucfirst((string) ($p->payment_method ?: 'Sin dato')))
            .($p->payment_method === 'card' && $p->card_brand ? ' · '.$p->card_brand : ''));
    }

    #[Computed]
    public function porPais(): array
    {
        return $this->agrupar(fn ($p) => $p->country ?: 'Sin dato', 10);
    }

    #[Computed]
    public function porCiudad(): array
    {
        return $this->agrupar(fn ($p) => $p->city ?: 'Sin dato', 10);
    }

    #[Computed]
    public function porSector(): array
    {
        return $this->agrupar(fn ($p) => $p->economic_sector ?: 'Sin dato', 10);
    }

    #[Computed]
    public function porPersona(): array
    {
        return $this->agrupar(fn ($p) => match ($p->person_type) {
            'natural' => 'Persona natural',
            'juridica', 'legal' => 'Persona jurídica',
            default => 'Sin dato',
        });
    }

    /** @return array<int, array{motivo: string, pagos: int, monto: float}> */
    #[Computed]
    public function fallos(): array
    {
        return $this->todosEnRango($this->inicio(), $this->fin())
            ->where('status', 'failed')
            ->selectRaw('failure_reason, COUNT(*) as n, COALESCE(SUM(amount), 0) as monto')
            ->groupBy('failure_reason')
            ->orderByDesc('n')
            ->get()
            ->map(fn ($r) => ['motivo' => $r->failure_reason ?: 'Sin motivo informado', 'pagos' => (int) $r->n, 'monto' => (float) $r->monto])
            ->all();
    }

    /**
     * Concentración y recurrencia de clientes. Se muestran como "Cliente 1,
     * 2…" a propósito: el portal no entrega datos personales y aquí no se
     * guardan.
     *
     * @return array{top: array<int, array<string, mixed>>, pctTop10: float|null, conVariasCompras: int}
     */
    #[Computed]
    public function clientes(): array
    {
        $total = (float) $this->pagadas()->sum('amount');
        $porCliente = $this->pagadas()->whereNotNull('customer_id')->groupBy('customer_id')
            ->map(fn (Collection $g) => ['pagos' => $g->count(), 'ingreso' => (float) $g->sum('amount')])
            ->sortByDesc('ingreso')
            ->values();

        $top = $porCliente->take(10)->map(fn ($c, $i) => $c + ['nombre' => 'Cliente '.($i + 1), 'pct' => $total > 0 ? round($c['ingreso'] / $total * 100, 1) : 0.0])->all();

        return [
            'top' => $top,
            'pctTop10' => $total > 0 ? round($porCliente->take(10)->sum('ingreso') / $total * 100, 1) : null,
            'conVariasCompras' => $porCliente->where('pagos', '>', 1)->count(),
        ];
    }

    #[Computed]
    public function cupones(): array
    {
        return $this->pagadas()->filter(fn ($p) => filled($p->coupon_code))
            ->groupBy('coupon_code')
            ->map(fn (Collection $g, $codigo) => [
                'nombre' => $codigo,
                'pagos' => $g->count(),
                'ingreso' => (float) $g->sum('amount'),
                'descuento' => (float) $g->sum('discount_amount'),
            ])
            ->sortByDesc('pagos')->values()->take(10)->all();
    }

    /** Estado de la facturación electrónica de los pagos aprobados. */
    #[Computed]
    public function facturacion(): array
    {
        return $this->agrupar(fn ($p) => $p->dian_status ?: 'Sin factura');
    }

    /** @return array<int, array{clave: string, label: string, ingreso: float, pagos: int}> */
    #[Computed]
    public function tendenciaMensual(): array
    {
        return $this->pagadas()
            ->groupBy(fn ($p) => $p->paid_at->format('Y-m'))
            ->sortKeys()
            ->map(fn (Collection $g, string $mes) => [
                'clave' => $mes,
                'label' => Carbon::parse($mes.'-01')->locale('es')->isoFormat('MMM YY'),
                'ingreso' => (float) $g->sum('amount'),
                'pagos' => $g->count(),
            ])
            ->values()->all();
    }

    #[Computed]
    public function tendenciaDiaria(): array
    {
        return $this->pagadas()
            ->groupBy(fn ($p) => $p->paid_at->format('Y-m-d'))
            ->sortKeys()
            ->map(fn (Collection $g, string $dia) => ['label' => $dia, 'ingreso' => (float) $g->sum('amount'), 'pagos' => $g->count()])
            ->values()->all();
    }

    /** @return array<string, mixed> */
    public function datosGraficos(): array
    {
        return [
            'mensual' => $this->tendenciaMensual,
            'diaria' => $this->tendenciaDiaria,
            'productos' => array_slice($this->porProducto, 0, 15),
            'metodos' => $this->porMetodo,
            'paises' => $this->porPais,
        ];
    }

    public function render()
    {
        return view('livewire.dashboard.ventas.pagos-acoficum');
    }
}
