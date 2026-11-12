<?php

namespace App\Livewire\Dashboard\Ventas;

use App\Livewire\Concerns\FiltersDateRange;
use App\Livewire\Concerns\PaginatesArrays;
use App\Models\DataSnapshot;
use App\Models\PagosVenta;
use App\Support\PagosCrmCruce;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Ventas — CRM vs. pagos: de lo que el equipo comercial registró como ganado
 * en el CRM, qué se cobró de verdad en el Portal de Pagos, y qué se cobró sin
 * pasar por el CRM. El cruce es por contacto (correo, teléfono o documento,
 * comparados como huellas) y vive en `App\Support\PagosCrmCruce`.
 *
 * Las ganadas se leen del snapshot del CRM en cada request mediante un
 * método privado memoizado: nunca son propiedad pública de Livewire.
 */
#[Layout('layouts.app')]
class CrucePagos extends Component
{
    use FiltersDateRange;
    use PaginatesArrays;

    public ?DataSnapshot $snapshot = null;

    /** Filtro de la tabla de ventas: todas | sin_pago | no_registrado | cobrada | sin_contacto. */
    public string $estado = 'revisar';

    /**
     * Origen de las ventas que se muestran: `nuevas` (registradas en Krayin), `migradas`
     * (traídas de Bitrix, hechas en gran parte cuando el portal no operaba) o `todas`.
     */
    public string $origen = 'nuevas';

    private ?array $ganadasCache = null;

    public function mount(): void
    {
        $this->snapshot = DataSnapshot::latestForSource('crm_acoficum')->first();
        $this->verTodoElPeriodoCruce();
    }

    #[On('data-refreshed')]
    public function refrescar(): void
    {
        $this->snapshot = DataSnapshot::latestForSource('crm_acoficum')->first();
        $this->ganadasCache = null;
        unset($this->cruceCompleto, $this->cruce, $this->comparativo, $this->porVendedor, $this->lecturas, $this->graficos);
        $this->pushChartData();
    }

    /** @return array<int, array<string, mixed>> */
    private function ganadas(): array
    {
        return $this->ganadasCache ??= $this->snapshot?->payload['negociaciones_ganadas'] ?? [];
    }

    /** True si el snapshot del CRM ya trae las huellas de contacto (se agregaron después del primer refresh). */
    public function tieneContactos(): bool
    {
        return collect($this->ganadas())->contains(fn (array $g) => array_key_exists('contacto', $g));
    }

    public function hayPagos(): bool
    {
        return PagosVenta::query()->exists();
    }

    private function verTodoElPeriodoCruce(): void
    {
        $fechas = collect($this->ganadas())->map(fn (array $g) => $g['fecha_venta'] ?? $g['fecha_cierre'] ?? null)->filter();
        $this->verTodoElPeriodo($fechas->min(), $fechas->max());
    }

    public function updatedPreset(): void
    {
        $this->preset === 'todo' ? $this->verTodoElPeriodoCruce() : $this->aplicarPresetCalendario($this->preset);
        $this->reiniciarPaginas();
        unset($this->cruceCompleto, $this->cruce, $this->comparativo, $this->porVendedor, $this->lecturas, $this->graficos);
        $this->pushChartData();
    }

    public function updatedDesde(): void
    {
        $this->reiniciarPaginas();
        unset($this->cruceCompleto, $this->cruce, $this->comparativo, $this->porVendedor, $this->lecturas, $this->graficos);
        $this->pushChartData();
    }

    public function updatedHasta(): void
    {
        $this->reiniciarPaginas();
        unset($this->cruceCompleto, $this->cruce, $this->comparativo, $this->porVendedor, $this->lecturas, $this->graficos);
        $this->pushChartData();
    }

    /** Cruce de todas las ventas del rango, sin filtrar por origen. */
    #[Computed]
    public function cruceCompleto(): array
    {
        return app(PagosCrmCruce::class)->calcular($this->ganadas(), $this->desde ?: '1970-01-01', $this->hasta ?: now()->toDateString());
    }

    /** @return array{leads: array<int, array<string, mixed>>, resumen: array<string, int|float>, pagosSinCrm: array<string, mixed>} */
    #[Computed]
    public function cruce(): array
    {
        $completo = $this->cruceCompleto;
        $leads = collect($completo['leads'])
            ->when($this->origen === 'nuevas', fn ($c) => $c->where('migrada', false))
            ->when($this->origen === 'migradas', fn ($c) => $c->where('migrada', true))
            ->values()->all();

        return [
            'leads' => $leads,
            'resumen' => app(PagosCrmCruce::class)->resumir($leads),
            'pagosSinCrm' => $completo['pagosSinCrm'],
        ];
    }

    /** Resumen por separado de las ventas nuevas y las migradas de Bitrix, para compararlas. */
    #[Computed]
    public function comparativo(): array
    {
        $servicio = app(PagosCrmCruce::class);
        $leads = collect($this->cruceCompleto['leads']);

        return [
            'nuevas' => $servicio->resumir($leads->where('migrada', false)->values()->all()),
            'migradas' => $servicio->resumir($leads->where('migrada', true)->values()->all()),
        ];
    }

    /** Fecha del primer pago aprobado del portal: antes de ella no se espera ninguna venta en él. */
    public function portalDesde(): ?string
    {
        $v = PagosVenta::pagadas()->min('paid_at');

        return $v ? substr((string) $v, 0, 10) : null;
    }

    public function updatedOrigen(): void
    {
        if (! in_array($this->origen, ['nuevas', 'migradas', 'todas'], true)) {
            $this->origen = 'nuevas';
        }

        $this->reiniciarPaginas();
        unset($this->cruceCompleto, $this->cruce, $this->comparativo, $this->porVendedor, $this->lecturas, $this->graficos);
        $this->pushChartData();
    }

    public function updatedEstado(): void
    {
        $this->reiniciarPaginas();
    }

    /** Ventas del CRM según el filtro de estado ('revisar' = las que no se cobraron o no se encuentran en el portal). */
    #[Computed]
    public function ventasFiltradas(): array
    {
        return collect($this->cruce['leads'])
            ->when($this->estado === 'revisar', fn ($c) => $c->whereIn('estado', ['sin_pago', 'no_registrado']))
            ->when(! in_array($this->estado, ['todas', 'revisar'], true), fn ($c) => $c->where('estado', $this->estado))
            ->values()->all();
    }

    /** @return array<string, string> id de vendedor → nombre */
    private function vendedores(): array
    {
        return collect($this->snapshot?->payload['vendedores'] ?? [])->pluck('nombre', 'id')->map(fn ($n) => (string) $n)->all();
    }

    public function nombreVendedor(mixed $id): string
    {
        return $this->vendedores()[$id] ?? 'Sin asignar';
    }

    /** @return array<int, array<string, mixed>> */
    #[Computed]
    public function porVendedor(): array
    {
        return collect($this->cruce['leads'])->groupBy(fn ($l) => $l['vendedor_id'] ?? 'sin')
            ->map(function ($g, $id) {
                $cobradas = $g->where('estado', 'cobrada')->count();

                return [
                    'nombre' => $this->nombreVendedor($id === 'sin' ? null : $id),
                    'ganadas' => $g->count(),
                    'cobradas' => $cobradas,
                    'sin_cobrar' => $g->whereIn('estado', ['sin_pago', 'no_registrado'])->count(),
                    'pct' => $g->count() > 0 ? round($cobradas / $g->count() * 100, 1) : 0.0,
                    'valor' => (float) $g->sum('valor'),
                    'cobrado' => (float) $g->sum('cobrado'),
                ];
            })->sortByDesc('ganadas')->values()->all();
    }

    /** @return array<int, array{tono: string, texto: string}> */
    #[Computed]
    public function lecturas(): array
    {
        $r = $this->cruce['resumen'];
        if ($r['ganadas'] === 0) {
            return [];
        }

        $d = fn (float $v) => '$'.number_format($v, 0, ',', '.');
        $cruzables = $r['ganadas'] - $r['sin_contacto'];
        $out = [];

        if ($cruzables > 0) {
            $pct = round($r['cobradas'] / $cruzables * 100, 1);
            $out[] = ['tono' => $pct >= 80 ? 'bien' : 'alerta', 'texto' => "De {$cruzables} ventas ganadas en el CRM que se pueden cruzar, {$r['cobradas']} ({$pct}%) tienen pago aprobado en el portal."];
        }
        if ($r['sin_pago'] > 0) {
            $out[] = ['tono' => 'alerta', 'texto' => "{$r['sin_pago']} ventas ganadas corresponden a un cliente que existe en el portal pero todavía no ha pagado: conviene hacer seguimiento de cobro."];
        }
        if ($r['no_registrado'] > 0) {
            $out[] = ['tono' => 'alerta', 'texto' => "{$r['no_registrado']} ventas ganadas no aparecen en el portal: el cliente no se ha registrado o pagó por otro medio con otros datos."];
        }
        if ($r['valor_crm'] > 0) {
            $out[] = ['tono' => 'info', 'texto' => "El CRM reporta {$d($r['valor_crm'])} en ventas ganadas; de eso, {$d($r['cobrado'])} aparece cobrado en el portal."];
        }
        $mig = $this->comparativo['migradas'];
        if ($mig['ganadas'] > 0) {
            $desdePortal = $this->portalDesde();
            $out[] = ['tono' => 'info', 'texto' => "De {$mig['ganadas']} ventas migradas de Bitrix, {$mig['cobradas']} ya aparecen cobradas en el portal. El resto se hizo cuando el portal no operaba".($desdePortal ? " (su primer pago aprobado es del {$desdePortal})" : '').', por eso se muestran aparte y no cuentan como pendientes.'];
        }
        if ($r['por_referencia'] > 0) {
            $out[] = ['tono' => 'info', 'texto' => "{$r['por_referencia']} de {$r['ganadas']} ventas se enlazaron con su pago por la referencia exacta de ePayco; el resto se buscó por correo, teléfono o documento del cliente."];
        }
        $sin = $this->cruce['pagosSinCrm'];
        if ($sin['total'] > 0) {
            $monto = collect($sin['montos'])->map(fn ($v, $m) => $d($v).' '.$m)->implode(' y ');
            $out[] = ['tono' => 'info', 'texto' => "{$sin['total']} pagos aprobados ({$monto}) no corresponden a ninguna venta ganada del CRM: compras directas por la web o ventas que nadie registró."];
        }

        return $out;
    }

    private function pushChartData(): void
    {
        $this->dispatch('cruce-chart-update', ...$this->graficos);
    }

    /**
     * Series de los gráficos de la pantalla, calculadas sobre el mismo cruce
     * que las tablas para que siempre cuenten la misma historia.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    #[Computed]
    public function graficos(): array
    {
        $leads = collect($this->cruce['leads']);
        $etiquetas = ['cobrada' => 'Cobrada', 'sin_pago' => 'Sin pago', 'no_registrado' => 'No está en el portal', 'sin_contacto' => 'Sin contacto en el CRM'];

        $estados = collect($etiquetas)->map(fn ($etiqueta, $clave) => [
            'estado' => $clave,
            'etiqueta' => $etiqueta,
            'ventas' => $leads->where('estado', $clave)->count(),
            'valor' => (float) $leads->where('estado', $clave)->sum('valor'),
        ])->values()->all();

        $mensual = $leads->groupBy(fn ($l) => substr($l['fecha'], 0, 7))->sortKeys()
            ->map(fn ($g, $mes) => [
                'label' => Carbon::parse($mes.'-01')->locale('es')->isoFormat('MMM YY'),
                'crm' => (float) $g->sum('valor'),
                'cobrado' => (float) $g->sum('cobrado'),
            ])->values()->all();

        $vendedores = collect($this->porVendedor)->map(fn ($v) => [
            'nombre' => $v['nombre'],
            'cobradas' => $v['cobradas'],
            'revisar' => $v['sin_cobrar'],
            'otras' => $v['ganadas'] - $v['cobradas'] - $v['sin_cobrar'],
        ])->all();

        $hoy = Carbon::today();
        $cubos = ['0 a 7 días' => 0, '8 a 30 días' => 0, '31 a 60 días' => 0, 'Más de 60 días' => 0];
        foreach ($leads->whereIn('estado', ['sin_pago', 'no_registrado']) as $l) {
            $dias = (int) Carbon::parse($l['fecha'])->diffInDays($hoy);
            $cubos[match (true) {
                $dias <= 7 => '0 a 7 días',
                $dias <= 30 => '8 a 30 días',
                $dias <= 60 => '31 a 60 días',
                default => 'Más de 60 días',
            }]++;
        }
        $antiguedad = collect($cubos)->map(fn ($n, $etiqueta) => ['etiqueta' => $etiqueta, 'ventas' => $n])->values()->all();

        $sinCrm = collect($this->cruce['pagosSinCrm']['filas'])->groupBy('producto')
            ->map(fn ($g, $producto) => ['producto' => $producto, 'pagos' => $g->count()])
            ->sortByDesc('pagos')->take(10)->values()->all();

        $origenes = collect(['nuevas' => 'Nuevas (Krayin)', 'migradas' => 'Migradas de Bitrix'])
            ->map(fn ($etiqueta, $clave) => [
                'origen' => $etiqueta,
                'cobrada' => $this->comparativo[$clave]['cobradas'],
                'sin_pago' => $this->comparativo[$clave]['sin_pago'],
                'no_registrado' => $this->comparativo[$clave]['no_registrado'],
                'sin_contacto' => $this->comparativo[$clave]['sin_contacto'],
            ])->values()->all();

        return compact('estados', 'mensual', 'vendedores', 'antiguedad', 'sinCrm', 'origenes');
    }

    public function render()
    {
        return view('livewire.dashboard.ventas.cruce-pagos');
    }
}
