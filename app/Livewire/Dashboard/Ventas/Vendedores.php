<?php

namespace App\Livewire\Dashboard\Ventas;

use App\Livewire\Concerns\FiltersDateRange;
use App\Models\DataSnapshot;
use App\Models\SellerGoal;
use App\Support\GoalProrator;
use App\Support\SellerPerformance;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Ventas — Rendimiento por Vendedor: una pestaña "Equipo" (comparativo) más
 * una pestaña por cada vendedor que aparezca en el CRM, sobre el snapshot de
 * `crm_acoficum`. Las pestañas se arman desde los datos (`leads` +
 * `vendedores`), así que un vendedor nuevo aparece solo. Las métricas y sus
 * definiciones viven en `App\Support\SellerPerformance`.
 *
 * Igual que `RendimientoComercial`: el histórico (`leads`, miles de filas) NO
 * es propiedad pública — se relee del snapshot en cada request mediante un
 * método privado memoizado, para no reventar el límite de payload de Livewire.
 */
#[Layout('layouts.app')]
class Vendedores extends Component
{
    use FiltersDateRange;

    /** Fuente CRM que lee esta vista: `crm_acoficum` (default) o `crm_proderi`, definida por el default de la ruta. */
    public string $source = 'crm_acoficum';

    public ?DataSnapshot $snapshot = null;

    /** 'equipo' o el id del vendedor. Va en la URL para poder compartir/enlazar a un vendedor. */
    #[Url(as: 'vendedor')]
    public string $pestana = 'equipo';

    public bool $mostrarConfigMeta = false;

    public int $metaAno;

    public int $metaMes;

    public string $metaMonto = '';

    private ?array $leadsCache = null;

    public function mount(string $source = 'crm_acoficum'): void
    {
        abort_unless(in_array($source, ['crm_acoficum', 'crm_proderi'], true), 404);

        $this->source = $source;
        $this->snapshot = DataSnapshot::latestForSource($this->source)->first();

        $this->verTodoElPeriodoVendedores();

        $this->metaAno = (int) now()->format('Y');
        $this->metaMes = (int) now()->format('n');
    }

    /** @return array<int, array<string, mixed>> Embudo completo sin filtrar. */
    private function leads(): array
    {
        return $this->leadsCache ??= $this->snapshot?->payload['leads'] ?? [];
    }

    /** True si el snapshot trae el embudo completo (los anteriores a esta vista solo traen ganadas). */
    public function tieneEmbudo(): bool
    {
        return $this->leads() !== [];
    }

    #[On('data-refreshed')]
    public function refrescarDesdeSnapshot(): void
    {
        $this->leadsCache = null;
        $this->snapshot = DataSnapshot::latestForSource($this->source)->first();
        unset($this->etapas, $this->filas, $this->equipo, $this->vendedores, $this->metasPorVendedor);
    }

    public function seleccionar(string $pestana): void
    {
        $this->pestana = $pestana;
        $this->mostrarConfigMeta = false;
    }

    /** Crea o actualiza la meta mensual del vendedor de la pestaña activa. */
    public function guardarMeta(): void
    {
        $this->validate([
            'metaAno' => ['required', 'integer', 'min:2000', 'max:2100'],
            'metaMes' => ['required', 'integer', 'min:1', 'max:12'],
            'metaMonto' => ['required', 'numeric', 'min:0'],
        ]);

        if (! $this->vendedorConMeta()) {
            return;
        }

        SellerGoal::updateOrCreate(
            ['source' => $this->source, 'vendedor_id' => $this->pestana, 'year' => $this->metaAno, 'month' => $this->metaMes],
            ['target_amount' => $this->metaMonto, 'updated_by' => auth()->id()]
        );

        $this->metaMonto = '';
        unset($this->metasPorVendedor);

        $this->dispatch('notify', type: 'success', message: "Meta de {$this->metaMes}/{$this->metaAno} guardada correctamente.");
    }

    public function eliminarMeta(int $id): void
    {
        if (! $this->vendedorConMeta()) {
            return;
        }

        SellerGoal::where('id', $id)->where('source', $this->source)->where('vendedor_id', $this->pestana)->delete();
        unset($this->metasPorVendedor);
    }

    /** Solo se asignan metas a un vendedor real del CRM (no a "Equipo" ni a "Sin asignar"). */
    private function vendedorConMeta(): bool
    {
        return $this->pestana !== 'equipo'
            && $this->pestana !== SellerPerformance::SIN_ASIGNAR
            && $this->filas->has($this->pestana);
    }

    public function verTodoElPeriodoVendedores(): void
    {
        $fechas = collect($this->leads())->pluck('fecha_creacion')->filter();
        $this->verTodoElPeriodo($fechas->min(), $fechas->max());
    }

    public function updatedPreset(): void
    {
        $this->preset === 'todo'
            ? $this->verTodoElPeriodoVendedores()
            : $this->aplicarPresetCalendario($this->preset);
    }

    #[Computed]
    public function empresa(): string
    {
        return $this->source === 'crm_proderi' ? 'Proderi' : 'Acoficum';
    }

    /** @return array<string, string> codigo => nombre, en orden de embudo */
    #[Computed]
    public function etapas(): array
    {
        return app(SellerPerformance::class)->etapas($this->leads());
    }

    /** @return Collection<string, array<string, mixed>> */
    #[Computed]
    public function filas(): Collection
    {
        return app(SellerPerformance::class)
            ->porVendedor($this->leads(), $this->snapshot?->payload['negociaciones_ganadas'] ?? [], $this->desde, $this->hasta)
            ->sortByDesc('ingreso');
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function equipo(): array
    {
        return app(SellerPerformance::class)
            ->equipo($this->leads(), $this->snapshot?->payload['negociaciones_ganadas'] ?? [], $this->desde, $this->hasta);
    }

    /** @return array<string, string> id => nombre; "sin asignar" solo si existen leads sin dueño. */
    #[Computed]
    public function vendedores(): array
    {
        $nombres = collect($this->snapshot?->payload['vendedores'] ?? [])->pluck('nombre', 'id')
            ->mapWithKeys(fn ($nombre, $id) => [(string) $id => $nombre]);

        return $this->filas->keys()
            ->mapWithKeys(fn (string $id) => [
                $id => $id === SellerPerformance::SIN_ASIGNAR ? 'Sin asignar' : ($nombres[$id] ?? "Vendedor #{$id}"),
            ])
            ->all();
    }

    /** @return Collection<string, Collection<int, SellerGoal>> Metas mensuales agrupadas por id de vendedor. */
    #[Computed]
    public function metasPorVendedor(): Collection
    {
        return SellerGoal::where('source', $this->source)->orderByDesc('year')->orderByDesc('month')->get()->groupBy('vendedor_id');
    }

    /**
     * Meta del rango (prorrateada por día) de cada vendedor que tenga metas.
     *
     * @return array<string, float> id vendedor => meta del rango
     */
    #[Computed]
    public function metaRangoPorVendedor(): array
    {
        return $this->metasPorVendedor
            ->map(fn (Collection $metas) => GoalProrator::forRange(
                $metas->mapWithKeys(fn (SellerGoal $g) => [sprintf('%04d-%02d', $g->year, $g->month) => (float) $g->target_amount])->all(),
                $this->desde,
                $this->hasta,
            ))
            ->all();
    }

    /** Meta del rango de la pestaña activa; "Equipo" suma las metas individuales. */
    public function metaRangoActual(): float
    {
        return $this->pestana === 'equipo'
            ? array_sum($this->metaRangoPorVendedor)
            : (float) ($this->metaRangoPorVendedor[$this->pestana] ?? 0);
    }

    /** @return array<string, mixed>|null Fila de la pestaña activa; null en "Equipo" o si el vendedor ya no existe. */
    #[Computed]
    public function seleccionado(): ?array
    {
        return $this->pestana === 'equipo' ? null : $this->filas->get($this->pestana);
    }

    public function render()
    {
        return view('livewire.dashboard.ventas.vendedores');
    }
}
