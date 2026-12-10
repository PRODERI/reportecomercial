<?php

namespace App\Livewire\Dashboard\Afiliacion;

use App\Livewire\Concerns\AgregaReportes;
use App\Livewire\Concerns\FiltersDateRange;
use App\Models\PagosCliente;
use App\Models\PagosVenta;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Acoficum — Asociados: quiénes pagan la membresía en el Portal de Pagos,
 * cuándo y desde dónde se asociaron, cuánto ingresa, cómo pagan, qué pagos se
 * caen y qué renovaciones vienen.
 *
 * Reporte independiente del de Afiliados: solo usa las tablas `pagos_*`
 * (sincronizadas por PagosAcoficumSync). Asociado = cliente con al menos un
 * pago aprobado de la membresía (config afiliaciones.asociados). Se asocia en
 * su primer pago aprobado. Solo agregados, sin nombres ni documentos.
 */
#[Layout('layouts.app')]
class Asociados extends Component
{
    use AgregaReportes;
    use FiltersDateRange;

    private const ESTADOS = [
        'active' => 'Al día',
        'payment_failed' => 'Pago de renovación fallido',
        'cancelled' => 'Cancelada',
    ];

    private const MEDIOS = ['card' => 'Tarjeta', 'pse' => 'PSE', 'bank_transfer' => 'Transferencia bancaria'];

    private const PERSONAS = ['natural' => 'Persona natural', 'juridica' => 'Persona jurídica'];

    private ?Collection $ventasCache = null;

    private ?Collection $asociadosCache = null;

    public function mount(): void
    {
        $this->initDateRange(...$this->rangoDisponible());
    }

    public function updatedPreset(): void
    {
        $this->preset === 'todo'
            ? $this->verTodoElPeriodo(...$this->rangoDisponible())
            : $this->aplicarPresetCalendario($this->preset);

        $this->actualizarGraficos();
    }

    public function updatedDesde(): void
    {
        $this->preset = 'personalizado';
        $this->actualizarGraficos();
    }

    public function updatedHasta(): void
    {
        $this->preset = 'personalizado';
        $this->actualizarGraficos();
    }

    /** "Actualizar datos" vuelve a sincronizar el Portal de Pagos. */
    #[On('data-refreshed')]
    public function refrescar(): void
    {
        $this->ventasCache = null;
        $this->asociadosCache = null;
        $this->actualizarGraficos();
    }

    private function actualizarGraficos(): void
    {
        unset($this->analisis);
        $this->dispatch('asociados-chart-update', graficos: $this->analisis['graficos']);
    }

    private function rangoDisponible(): array
    {
        $fechas = $this->ventas()->pluck('fecha')->filter();

        return [$fechas->min()?->toDateString(), $fechas->max()?->toDateString()];
    }

    /** Todos los intentos de pago de la membresía; `fecha` = cuándo se pagó o se intentó. */
    private function ventas(): Collection
    {
        return $this->ventasCache ??= PagosVenta::query()
            ->where('product_type', config('afiliaciones.asociados.product_type'))
            ->orderBy('api_created_at')
            ->get()
            ->map(fn (PagosVenta $v) => [
                'cliente' => $v->customer_id,
                'pagada' => $v->status === 'paid',
                'fallida' => $v->status === 'failed',
                'fecha' => $this->enColombia($v->status === 'paid' ? ($v->paid_at ?? $v->api_created_at) : $v->api_created_at),
                'monto' => $v->currency === config('afiliaciones.asociados.moneda') ? (float) $v->amount : 0.0,
                'descuento' => (float) $v->discount_amount,
                'cupon' => $v->coupon_code,
                'medio' => self::MEDIOS[$v->payment_method] ?? ($v->payment_method ?: 'Sin dato'),
                'motivo' => $v->failure_reason,
                'usuarios' => max(1, (int) $v->users_quantity),
                'estado_suscripcion' => $v->subscription_status,
                'intervalo' => $v->plan_interval,
                'intervalos' => max(1, (int) $v->plan_interval_count),
                'venta' => $v,
            ]);
    }

    /** Un elemento por asociado; `fecha` = su primer pago aprobado. */
    private function asociados(): Collection
    {
        if ($this->asociadosCache !== null) {
            return $this->asociadosCache;
        }

        $clientes = PagosCliente::query()
            ->whereIn('id', $this->ventas()->where('pagada', true)->pluck('cliente')->filter()->unique())
            ->get()
            ->keyBy('id');

        return $this->asociadosCache = $this->ventas()
            ->filter(fn (array $v) => $v['cliente'] !== null)
            ->groupBy('cliente')
            ->filter(fn (Collection $vs) => $vs->contains('pagada', true))
            ->map(function (Collection $vs, string $id) use ($clientes) {
                $pagos = $vs->where('pagada', true)->values();
                $ultimoPago = $pagos->last();
                $c = $clientes->get($id);
                $venta = $ultimoPago['venta'];

                return [
                    'fecha' => $pagos->first()['fecha'],
                    'pagos' => $pagos->count(),
                    'usuarios' => $ultimoPago['usuarios'],
                    'medio' => $pagos->first()['medio'],
                    'con_descuento' => $pagos->contains(fn ($p) => $p['descuento'] > 0 || $p['cupon']),
                    'estado' => self::ESTADOS[$vs->last()['estado_suscripcion']] ?? 'Sin dato',
                    'vence' => $this->vencimiento($ultimoPago),
                    'persona' => self::PERSONAS[$c?->person_type ?? $venta->person_type] ?? 'Sin dato',
                    'sector' => $c?->economic_sector ?? $venta->economic_sector,
                    'pais' => $c?->country ?? $venta->country,
                    'ciudad' => $c?->city ?? $venta->city,
                ];
            })
            ->values();
    }

    private function vencimiento(array $pago): ?CarbonInterface
    {
        return match ($pago['intervalo']) {
            'yearly' => $pago['fecha']?->copy()->addYears($pago['intervalos']),
            'monthly' => $pago['fecha']?->copy()->addMonths($pago['intervalos']),
            default => null,
        };
    }

    #[Computed]
    public function analisis(): array
    {
        $asociados = $this->enRango($this->asociados());
        $intentos = $this->enRango($this->ventas()->filter(fn ($v) => $v['pagada'] || $v['fallida']));
        $pagadas = $intentos->where('pagada', true);
        $fallidas = $intentos->where('fallida', true);
        $total = $asociados->count();
        $ingresos = $pagadas->sum('monto');

        $porMes = $this->porMes($asociados);
        $ingresosMes = $pagadas->whereNotNull('fecha')->groupBy(fn ($v) => $v['fecha']->format('Y-m'))->map->sum('monto');
        $intentosMes = $intentos->whereNotNull('fecha')->groupBy(fn ($v) => $v['fecha']->format('Y-m'));

        foreach ($porMes as &$m) {
            $grupo = $intentosMes->get($m['mes'], collect());
            $m['ingresos'] = (float) $ingresosMes->get($m['mes'], 0);
            $m['intentos'] = $grupo->count();
            $m['aprobados'] = $grupo->where('pagada', true)->count();
            $m['aprobacion'] = $grupo->count() ? $m['aprobados'] / $grupo->count() * 100 : null;
        }
        unset($m);

        // Clientes que intentaron pagar la membresía en el rango y nunca lo lograron.
        $pagaron = $this->ventas()->where('pagada', true)->pluck('cliente')->filter()->flip();
        $sinPagar = $intentos->pluck('cliente')->filter()->unique()->reject(fn ($c) => isset($pagaron[$c]))->count();

        $hoy = now(self::ZONA)->startOfDay();
        $limite = $hoy->copy()->addDays(90);
        $proximos = $this->asociados()->filter(fn ($a) => $a['vence'] && $a['vence'] >= $hoy && $a['vence'] <= $limite);

        return [
            'kpis' => [
                'asociados' => $total,
                'al_dia' => $asociados->where('estado', 'Al día')->count(),
                'usuarios' => (int) $asociados->sum('usuarios'),
                'ingresos' => $ingresos,
                'promedio' => $pagadas->count() ? $ingresos / $pagadas->count() : null,
                'pico' => collect($porMes)->sortByDesc('valor')->first(),
                'aprobacion' => $intentos->count() ? $pagadas->count() / $intentos->count() * 100 : null,
                'fallidos' => $fallidas->count(),
                'sin_pagar' => $sinPagar,
                'con_descuento' => $asociados->where('con_descuento', true)->count(),
                'tasa_descuento' => $total ? $asociados->where('con_descuento', true)->count() / $total * 100 : 0,
                'descuentos' => (float) $pagadas->sum('descuento'),
                'renuevan_90' => $proximos->count(),
                'juridicas' => $asociados->where('persona', 'Persona jurídica')->count(),
            ],
            'meses_pico' => collect($porMes)->sortByDesc('valor')->take(5)->values()->all(),
            'tabla_mensual' => array_reverse($porMes),
            'cupones' => $pagadas->whereNotNull('cupon')->countBy('cupon')->sortDesc()->take(10)->map(fn ($n, $c) => ['cupon' => $c, 'usos' => $n])->values()->all(),
            'graficos' => [
                'mes' => $porMes,
                'anio' => $this->porAnio($asociados),
                'dia' => $this->porDiaSemana($asociados),
                'hora' => $this->porHora($asociados),
                'estado' => $this->ranking($asociados, 'estado', top: 5, textoLibre: false),
                'persona' => $this->ranking($asociados, 'persona', top: 5, textoLibre: false),
                'sector' => $this->ranking($asociados, 'sector', top: 10),
                'pais' => $this->ranking($asociados, 'pais', top: 10),
                'ciudad' => $this->ranking($asociados, 'ciudad', fn ($v) => $this->claveCiudad($v), 15),
                'medio' => $this->ranking($asociados, 'medio', top: 5, textoLibre: false),
                'motivos' => $this->ranking($fallidas->map(fn ($v) => ['motivo' => $this->motivo($v['motivo'])]), 'motivo', top: 8, textoLibre: false),
                'vencimientos' => $this->vencimientos(),
            ],
        ];
    }

    /** Renovaciones que vencen en cada uno de los próximos 12 meses (no depende del rango). */
    private function vencimientos(): array
    {
        $inicio = now(self::ZONA)->startOfMonth();
        $conteo = $this->asociados()->pluck('vence')->filter()->countBy(fn (CarbonInterface $f) => $f->format('Y-m'));

        return collect(range(0, 11))->map(function (int $i) use ($inicio, $conteo) {
            $mes = $inicio->copy()->addMonths($i);

            return ['etiqueta' => self::MESES[$mes->month - 1].' '.$mes->year, 'valor' => $conteo->get($mes->format('Y-m'), 0)];
        })->all();
    }

    /** "00020-Transacción abandonada en PSE…" → "Transacción abandonada en PSE…": sin el código de la pasarela. */
    private function motivo(?string $motivo): ?string
    {
        $m = trim((string) preg_replace('/^([A-Z]{0,3}-?\d+-?)?\s*(\([A-Z_]+\))?\s*/', '', trim((string) $motivo)));

        return $m === '' ? null : $m;
    }

    public function render(): View
    {
        return view('livewire.dashboard.afiliacion.asociados')->title('Asociados');
    }
}
