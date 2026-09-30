<?php

namespace App\Livewire\Dashboard\Ventas;

use App\Livewire\Concerns\FiltersDateRange;
use App\Models\DataSnapshot;
use App\Models\SalesGoal;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Ventas — Rendimiento Comercial: la vista más compleja del dashboard,
 * construida sobre el snapshot del CRM de ventas (`crm_acoficum` — Krayin
 * CRM, única fuente de ventas desde 2026-09-21; ver `CrmAcoficumService`):
 * negociaciones ganadas, vendedores, orígenes, productos. Especificación
 * visual completa y
 * decisiones de alcance acordadas con el usuario en CLAUDE.md sección 6.1
 * (Meta Comercial como KPI + panel de configuración con persistencia en
 * `sales_goals`).
 *
 * Todo lo filtrable por $desde/$hasta opera sobre `fecha_venta` (fecha real
 * de venta migrada del CRM anterior, con `fecha_cierre` como respaldo si faltara
 * — ver `negociaciones()`), incluido `tiempoPromedioCierre()`, EXCEPTO la
 * "Tendencia de ingresos mensuales"/"Proyección de cierre de año":
 * esas dos siempre muestran enero-diciembre del AÑO EN CURSO (`now()->year`),
 * sin importar el filtro Desde/Hasta ni "todo el histórico". Historial de
 * esta decisión (2026-09-02, dos ajustes en el mismo día):
 *  1. Originalmente mostraban TODO el histórico sin filtrar — se descartó
 *     porque un dato aislado meses/años antes del grueso de la actividad
 *     (ej. una única negociación en mayo 2025) producía un salto confuso
 *     en el gráfico.
 *  2. Se cambió a respetar $desde/$hasta como el resto de la vista — se
 *     descartó porque al acotar el filtro a un rango corto (ej. un mes),
 *     la "tendencia" quedaba con un solo punto, sin sentido como tendencia.
 * "Año en curso" resuelve ambos problemas sin depender de ningún filtro.
 *
 * IMPORTANTE — por qué el histórico crudo NO es una propiedad pública: con
 * varios años de negociaciones del CRM, `negociaciones_ganadas` y
 * `productos_vendidos` pueden crecer a miles de filas. Livewire serializa
 * TODAS las propiedades públicas en cada request, y eso revienta el límite
 * de payload de Livewire (1MB) apenas hay histórico real
 * (`PayloadTooLargeException` — ver Ga4/TopPaginas.php, donde se detectó
 * primero). En cambio, los métodos privados releen `$this->snapshot->payload`
 * en cada request — y `$this->snapshot` (un Eloquent Model) sí es liviano
 * de sincronizar porque Livewire solo viaja su clave primaria y lo
 * re-consulta a la base de datos.
 */
#[Layout('layouts.app')]
class RendimientoComercial extends Component
{
    use FiltersDateRange;

    /**
     * Fuente CRM que alimenta la vista (`crm_acoficum` o `crm_proderi`): las
     * dos comparten este componente y se distinguen por el default de la
     * ruta. #[Locked] impide que el cliente la cambie desde el navegador.
     */
    #[Locked]
    public string $source = 'crm_acoficum';

    public ?DataSnapshot $snapshot = null;

    public bool $mostrarConfigMeta = false;

    public int $metaAno;

    public int $metaMes;

    public string $metaMonto = '';

    /** Memoización dentro del mismo request; nunca se sincroniza por Livewire (no son públicas). */
    private ?array $negociacionesCache = null;

    private ?array $productosCache = null;

    private ?array $vendedoresPorIdCache = null;

    private ?array $origenesPorIdCache = null;

    public function mount(string $source = 'crm_acoficum'): void
    {
        abort_unless(in_array($source, ['crm_acoficum', 'crm_proderi'], true), 404);

        $this->source = $source;
        $this->snapshot = DataSnapshot::latestForSource($this->source)->first();

        $fechas = collect($this->negociaciones())->pluck('fecha_venta')->filter();
        $this->initDateRange($fechas->min(), $fechas->max());

        $this->metaAno = (int) now()->format('Y');
        $this->metaMes = (int) now()->format('n');
    }

    /**
     * @return array<int, array<string, mixed>> Histórico completo, sin filtrar.
     *
     * Todo lo que filtra o suma por fecha usa `fecha_venta` (la fecha real
     * de venta, custom field migrado del CRM anterior), no `fecha_cierre` (cuándo
     * cambió la etapa en el CRM, que puede no coincidir con cuándo se
     * cobró/facturó) — ver conversación 2026-09-21/22. Se normaliza acá, en
     * un solo lugar, con `fecha_cierre` como respaldo para negociaciones
     * viejas migradas del CRM anterior que nunca tuvieron `fecha_venta`
     * diligenciada: así ninguna negociación ganada desaparece del reporte,
     * solo cae al dato menos preciso que haya disponible.
     */
    private function negociaciones(): array
    {
        if ($this->negociacionesCache !== null) {
            return $this->negociacionesCache;
        }

        return $this->negociacionesCache = collect($this->snapshot?->payload['negociaciones_ganadas'] ?? [])
            ->map(function (array $negociacion) {
                $negociacion['fecha_venta'] = $negociacion['fecha_venta'] ?? $negociacion['fecha_cierre'] ?? null;

                return $negociacion;
            })
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function productos(): array
    {
        if ($this->productosCache !== null) {
            return $this->productosCache;
        }

        return $this->productosCache = $this->snapshot?->payload['productos_vendidos'] ?? [];
    }

    /** @return array<string, string> id vendedor => nombre */
    private function vendedoresPorId(): array
    {
        if ($this->vendedoresPorIdCache !== null) {
            return $this->vendedoresPorIdCache;
        }

        return $this->vendedoresPorIdCache = collect($this->snapshot?->payload['vendedores'] ?? [])
            ->pluck('nombre', 'id')
            ->all();
    }

    /** @return array<string, string> id origen => nombre */
    private function origenesPorId(): array
    {
        if ($this->origenesPorIdCache !== null) {
            return $this->origenesPorIdCache;
        }

        return $this->origenesPorIdCache = collect($this->snapshot?->payload['origenes'] ?? [])
            ->pluck('nombre', 'id')
            ->all();
    }

    #[On('data-refreshed')]
    public function refrescarDesdeSnapshot(): void
    {
        $this->negociacionesCache = null;
        $this->productosCache = null;
        $this->vendedoresPorIdCache = null;
        $this->origenesPorIdCache = null;
        $this->snapshot = DataSnapshot::latestForSource($this->source)->first();
        $this->pushChartData();
    }

    public function verTodoElPeriodoVentas(): void
    {
        $fechas = collect($this->negociaciones())->pluck('fecha_venta')->filter();
        $this->verTodoElPeriodo($fechas->min(), $fechas->max());
        $this->pushChartData();
    }

    /** Preset del "Ver:" — 'todo' depende del dataset (min/max real), el resto son fórmulas de calendario fijas. */
    public function updatedPreset(): void
    {
        if ($this->preset === 'todo') {
            $this->verTodoElPeriodoVentas();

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

    /** @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function negociacionesFiltradas(): Collection
    {
        return $this->filterByDate(collect($this->negociaciones()), 'fecha_venta');
    }

    #[Computed]
    public function ingresoTotal(): float
    {
        return (float) $this->negociacionesFiltradas->sum('valor');
    }

    #[Computed]
    public function ticketPromedio(): float
    {
        $count = $this->negociacionesFiltradas->count();

        return $count > 0 ? $this->ingresoTotal / $count : 0.0;
    }

    /**
     * Días promedio entre la creación de la negociación y su `fecha_venta`
     * (ya normalizada en `negociaciones()`, con `fecha_cierre` de respaldo si
     * faltara), para que coincida con la fecha que usa el resto de la vista.
     * Si `fecha_venta` cae antes de la creación (dato mal diligenciado) se
     * cuenta como 0 días en vez de restar al promedio.
     */
    #[Computed]
    public function tiempoPromedioCierre(): ?float
    {
        $duraciones = $this->negociacionesFiltradas
            ->filter(fn (array $d) => filled($d['fecha_creacion'] ?? null) && filled($d['fecha_venta'] ?? null))
            ->map(fn (array $d) => max(0, Carbon::parse($d['fecha_creacion'])->startOfDay()->diffInDays(Carbon::parse($d['fecha_venta'])->startOfDay())));

        return $duraciones->isEmpty() ? null : round($duraciones->avg(), 1);
    }

    /** % de crecimiento del ingreso del rango vs. un período inmediatamente anterior de igual duración. */
    #[Computed]
    public function crecimientoPct(): ?float
    {
        $dias = $this->diasEnRango();

        if ($dias <= 0) {
            return null;
        }

        $prevHasta = Carbon::parse($this->desde)->subDay()->toDateString();
        $prevDesde = Carbon::parse($this->desde)->subDays($dias)->toDateString();

        $ingresoPrevio = collect($this->negociaciones())
            ->filter(function (array $d) use ($prevDesde, $prevHasta) {
                $fecha = substr((string) ($d['fecha_venta'] ?? ''), 0, 10);

                return $fecha !== '' && $fecha >= $prevDesde && $fecha <= $prevHasta;
            })
            ->sum('valor');

        if ($ingresoPrevio <= 0) {
            return null;
        }

        return round((($this->ingresoTotal - $ingresoPrevio) / $ingresoPrevio) * 100, 1);
    }

    /** Título de la vista según la fuente: cada CRM se rotula con su empresa. */
    #[Computed]
    public function titulo(): string
    {
        return $this->source === 'crm_proderi' ? 'Rendimiento Proderi' : 'Rendimiento Acoficum';
    }

    /** Suma prorrateada (por día) de las metas mensuales configuradas que caen dentro de [desde, hasta]. */
    #[Computed]
    public function metaRango(): float
    {
        if ($this->desde === '' || $this->hasta === '') {
            return 0.0;
        }

        $metas = SalesGoal::where('source', $this->source)->get()->keyBy(fn (SalesGoal $g) => sprintf('%04d-%02d', $g->year, $g->month));

        $inicio = Carbon::parse($this->desde);
        $fin = Carbon::parse($this->hasta);
        $total = 0.0;
        $cursor = $inicio->copy()->startOfMonth();

        while ($cursor->lte($fin)) {
            $meta = $metas->get($cursor->format('Y-m'));
            $objetivo = $meta ? (float) $meta->target_amount : 0.0;

            $inicioTramo = $cursor->copy()->max($inicio);
            $finTramo = $cursor->copy()->endOfMonth()->min($fin);
            $diasCubiertos = $inicioTramo->diffInDays($finTramo) + 1;

            $total += $objetivo * ($diasCubiertos / $cursor->daysInMonth);
            $cursor->addMonthNoOverflow()->startOfMonth();
        }

        return $total;
    }

    #[Computed]
    public function pctCumplimiento(): ?float
    {
        return $this->metaRango > 0 ? round(($this->ingresoTotal / $this->metaRango) * 100, 2) : null;
    }

    /** @return Collection<int, array{vendedor: string, ingreso: float, negociaciones: int, ticket_promedio: float}> */
    #[Computed]
    public function porVendedor(): Collection
    {
        return $this->negociacionesFiltradas
            ->groupBy('vendedor_id')
            ->map(function (Collection $grupo, $vendedorId) {
                $ingreso = (float) $grupo->sum('valor');
                $count = $grupo->count();

                return [
                    'vendedor' => $this->vendedoresPorId()[$vendedorId] ?? "#{$vendedorId}",
                    'ingreso' => $ingreso,
                    'negociaciones' => $count,
                    'ticket_promedio' => $count > 0 ? $ingreso / $count : 0.0,
                ];
            })
            ->sortByDesc('ingreso')
            ->values();
    }

    /** @return Collection<int, array{origen: string, ingreso: float}> */
    #[Computed]
    public function porOrigen(): Collection
    {
        return $this->negociacionesFiltradas
            ->groupBy('origen_id')
            ->map(fn (Collection $grupo, $origenId) => [
                'origen' => $this->origenesPorId()[$origenId] ?? ($origenId ?: 'Sin origen'),
                'ingreso' => (float) $grupo->sum('valor'),
            ])
            ->sortByDesc('ingreso')
            ->values();
    }

    /** @return Collection<int, array{dia: string, ingreso: float}> Lunes a domingo, en español. */
    #[Computed]
    public function porDiaSemana(): Collection
    {
        $nombres = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];

        $totales = $this->negociacionesFiltradas
            ->filter(fn (array $d) => filled($d['fecha_venta'] ?? null))
            ->groupBy(fn (array $d) => Carbon::parse($d['fecha_venta'])->isoWeekday())
            ->map(fn (Collection $grupo) => (float) $grupo->sum('valor'));

        return collect($nombres)->map(fn (string $nombre, int $iso) => [
            'dia' => $nombre,
            'ingreso' => $totales->get($iso, 0.0),
        ])->values();
    }

    /** @return Collection<int, array{fecha: string, ingreso: float}> */
    #[Computed]
    public function tendenciaDiaria(): Collection
    {
        return $this->negociacionesFiltradas
            ->filter(fn (array $d) => filled($d['fecha_venta'] ?? null))
            ->groupBy(fn (array $d) => substr($d['fecha_venta'], 0, 10))
            ->map(fn (Collection $grupo, string $fecha) => ['fecha' => $fecha, 'ingreso' => (float) $grupo->sum('valor')])
            ->sortKeys()
            ->values();
    }

    /** @return Collection<int, array{producto: string, cantidad: float}> Top 15 por unidades vendidas en el rango. */
    #[Computed]
    public function productosMasVendidos(): Collection
    {
        $dealIdsEnRango = $this->negociacionesFiltradas->pluck('id')->map(fn ($id) => (string) $id)->all();

        return collect($this->productos())
            ->filter(fn (array $p) => in_array((string) $p['deal_id'], $dealIdsEnRango, true))
            ->groupBy('producto')
            ->map(fn (Collection $grupo, string $producto) => ['producto' => $producto, 'cantidad' => (float) $grupo->sum('cantidad')])
            ->sortByDesc('cantidad')
            ->values()
            ->take(15);
    }

    /**
     * Tendencia mensual del AÑO EN CURSO (`now()->year`), sin depender del
     * filtro Desde/Hasta ni de "todo el histórico" — ver docblock de la
     * clase para el porqué. Con la meta mensual configurada al lado para
     * la línea punteada del gráfico.
     *
     * @return Collection<int, array{mes: string, mes_label: string, ingreso: float, meta: float}>
     */
    #[Computed]
    public function tendenciaMensual(): Collection
    {
        $metas = SalesGoal::where('source', $this->source)->get()->keyBy(fn (SalesGoal $g) => sprintf('%04d-%02d', $g->year, $g->month));
        $anoActual = (int) now()->format('Y');

        return collect($this->negociaciones())
            ->filter(fn (array $d) => filled($d['fecha_venta'] ?? null) && (int) substr($d['fecha_venta'], 0, 4) === $anoActual)
            ->groupBy(fn (array $d) => substr($d['fecha_venta'], 0, 7))
            ->map(fn (Collection $grupo, string $mes) => [
                'mes' => $mes,
                'mes_label' => $this->mesLabel($mes),
                'ingreso' => (float) $grupo->sum('valor'),
                'meta' => (float) ($metas->get($mes)->target_amount ?? 0),
            ])
            ->sortKeys()
            ->values();
    }

    /**
     * Ingreso por trimestre del AÑO EN CURSO (hasta el trimestre actual), con la
     * variación % contra el trimestre inmediatamente anterior. El Q1 se compara
     * contra el Q4 del año previo si hubo ventas en él; si el trimestre anterior
     * no tuvo ingreso no se puede calcular un % y `variacion` queda en null.
     * No depende del filtro Desde/Hasta (igual que `tendenciaMensual()`).
     *
     * @return Collection<int, array{label: string, ingreso: float, anterior: float|null, variacion: float|null}>
     */
    #[Computed]
    public function tendenciaTrimestral(): Collection
    {
        $anoActual = (int) now()->format('Y');
        $trimestreActual = (int) ceil(((int) now()->format('n')) / 3);

        $porTrimestre = collect($this->negociaciones())
            ->filter(fn (array $d) => filled($d['fecha_venta'] ?? null))
            ->groupBy(fn (array $d) => (int) substr($d['fecha_venta'], 0, 4).'-Q'.(int) ceil(((int) substr($d['fecha_venta'], 5, 2)) / 3))
            ->map(fn (Collection $grupo) => (float) $grupo->sum('valor'));

        $serie = collect();
        $anterior = $porTrimestre->get(($anoActual - 1).'-Q4');

        for ($q = 1; $q <= $trimestreActual; $q++) {
            $ingreso = (float) $porTrimestre->get("{$anoActual}-Q{$q}", 0);

            $serie->push([
                'label' => "T{$q} {$anoActual}",
                'ingreso' => $ingreso,
                'anterior' => $anterior,
                'variacion' => $anterior !== null && $anterior > 0 ? round((($ingreso - $anterior) / $anterior) * 100, 1) : null,
            ]);

            $anterior = $ingreso;
        }

        return $serie;
    }

    /** "2026-01" → "ene 2026" (nombre corto del mes en español + año, como en el mockup). */
    private function mesLabel(string $ym): string
    {
        $nombres = [1 => 'ene', 2 => 'feb', 3 => 'mar', 4 => 'abr', 5 => 'may', 6 => 'jun', 7 => 'jul', 8 => 'ago', 9 => 'sep', 10 => 'oct', 11 => 'nov', 12 => 'dic'];

        [$year, $month] = explode('-', $ym);

        return $nombres[(int) $month].' '.$year;
    }

    /**
     * Proyección de cierre de año vía regresión lineal simple sobre la
     * tendencia mensual del rango seleccionado (`tendenciaMensual()`, ya
     * filtrada por $desde/$hasta), con una banda de incertidumbre que se
     * ensancha con la distancia (desviación estándar de los residuos
     * escalada por sqrt(horizonte)). No considera estacionalidad.
     *
     * @return array{meses: array<int, array{mes: string, valor: float, min: float, max: float}>, cierre_ano: float}
     */
    #[Computed]
    public function proyeccionCierreAno(): array
    {
        $serie = $this->tendenciaMensual;
        $n = $serie->count();

        if ($n < 2) {
            return ['meses' => [], 'cierre_ano' => $serie->sum('ingreso')];
        }

        $ys = $serie->pluck('ingreso')->values()->all();
        $xs = range(0, $n - 1);
        $meanX = array_sum($xs) / $n;
        $meanY = array_sum($ys) / $n;

        $num = 0.0;
        $den = 0.0;
        foreach ($xs as $i => $x) {
            $num += ($x - $meanX) * ($ys[$i] - $meanY);
            $den += ($x - $meanX) ** 2;
        }
        $slope = $den > 0 ? $num / $den : 0.0;
        $intercept = $meanY - $slope * $meanX;

        $residuales = array_map(fn ($x, $y) => $y - ($intercept + $slope * $x), $xs, $ys);
        $varianza = array_sum(array_map(fn ($r) => $r ** 2, $residuales)) / max(1, $n - 1);
        $desviacion = sqrt($varianza);

        // "Y-m-01" en vez de "Y-m": createFromFormat con formato "Y-m" rellena el
        // día con el día actual, lo que puede desbordar a otro mes si el mes de la
        // serie tiene menos días que el día de hoy (ej. hoy 31, mes "2026-02").
        $ultimoMes = Carbon::createFromFormat('Y-m-d', $serie->last()['mes'].'-01')->startOfMonth();
        $mesesFaltantes = max(0, $ultimoMes->diffInMonths($ultimoMes->copy()->endOfYear()));

        $proyeccion = [];
        for ($i = 1; $i <= $mesesFaltantes; $i++) {
            $x = $n - 1 + $i;
            $valor = max(0, $intercept + $slope * $x);
            $margen = $desviacion * sqrt($i);

            $mesProyectado = $ultimoMes->copy()->addMonths($i)->format('Y-m');

            $proyeccion[] = [
                'mes' => $mesProyectado,
                'mes_label' => $this->mesLabel($mesProyectado),
                'valor' => round($valor),
                'min' => round(max(0, $valor - $margen)),
                'max' => round($valor + $margen),
            ];
        }

        return [
            'meses' => $proyeccion,
            'cierre_ano' => $serie->sum('ingreso') + collect($proyeccion)->sum('valor'),
        ];
    }

    /** Crea o actualiza la meta mensual del mes/año seleccionados en el panel de configuración. */
    public function guardarMeta(): void
    {
        $this->validate([
            'metaAno' => ['required', 'integer', 'min:2000', 'max:2100'],
            'metaMes' => ['required', 'integer', 'min:1', 'max:12'],
            'metaMonto' => ['required', 'numeric', 'min:0'],
        ]);

        SalesGoal::updateOrCreate(
            ['source' => $this->source, 'year' => $this->metaAno, 'month' => $this->metaMes],
            ['target_amount' => $this->metaMonto, 'updated_by' => auth()->id()]
        );

        $mes = $this->metaMes;
        $ano = $this->metaAno;
        $this->metaMonto = '';
        $this->pushChartData();

        $this->dispatch('notify', type: 'success', message: "Meta de {$mes}/{$ano} guardada correctamente.");
    }

    #[Computed]
    public function metasConfiguradas(): Collection
    {
        return SalesGoal::where('source', $this->source)->orderByDesc('year')->orderByDesc('month')->get();
    }

    protected function pushChartData(): void
    {
        $this->dispatch(
            'ventas-chart-update',
            porVendedor: $this->porVendedor->values()->all(),
            porOrigen: $this->porOrigen->values()->all(),
            porDiaSemana: $this->porDiaSemana->values()->all(),
            tendenciaDiaria: $this->tendenciaDiaria->values()->all(),
            productos: $this->productosMasVendidos->values()->all(),
            tendenciaMensual: $this->tendenciaMensual->values()->all(),
            proyeccion: $this->proyeccionCierreAno['meses'],
            tendenciaTrimestral: $this->tendenciaTrimestral->values()->all(),
        );
    }

    public function render(): View
    {
        return view('livewire.dashboard.ventas.rendimiento-comercial');
    }
}
