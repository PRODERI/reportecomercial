<?php

namespace App\Livewire\Dashboard\Cola;

use App\Models\SourceRefresh;
use App\Support\SecretMasker;
use App\Support\SourceCredentials;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Administración → Cola de actualización (solo admin). Muestra:
 *  - lo que está en cola o en proceso ahora (tabla `source_refreshes`),
 *  - si el worker parece detenido (hay trabajos esperando y nadie los toma),
 *  - el historial de actualizaciones, paginado y filtrable,
 *  - los trabajos fallidos de Laravel (`failed_jobs`), con reintentar/descartar.
 *
 * Doble protección como /usuarios: middleware `can:admin` en la ruta y
 * `isAdmin()` en mount() y en cada acción (wire:navigate no repite el
 * middleware en cada salto).
 */
#[Layout('layouts.app')]
class Index extends Component
{
    use WithPagination;

    public const FILAS_POR_PAGINA = [15, 25, 50, 100];

    /** Si hay trabajos esperando más que esto y ninguno en proceso, el worker probablemente no está corriendo. */
    private const MINUTOS_SIN_AVANZAR = 2;

    public int $porPagina = 15;

    public string $filtroFuente = '';

    public string $filtroEstado = '';

    public function mount(): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
    }

    public function updated(string $propiedad): void
    {
        if (in_array($propiedad, ['porPagina', 'filtroFuente', 'filtroEstado'], true)) {
            if (! in_array($this->porPagina, self::FILAS_POR_PAGINA, true)) {
                $this->porPagina = 15;
            }
            $this->resetPage('historial');
        }
    }

    /** @return Collection<int, SourceRefresh> En cola o en proceso ahora mismo. */
    #[Computed]
    public function activas(): Collection
    {
        return SourceRefresh::query()->activas()->with('user')->orderBy('queued_at')->get();
    }

    /** ¿Hay trabajos esperando hace rato sin que ninguno avance? */
    #[Computed]
    public function workerDetenido(): bool
    {
        $esperando = SourceRefresh::query()->where('status', SourceRefresh::PENDIENTE)
            ->where('queued_at', '<', now()->subMinutes(self::MINUTOS_SIN_AVANZAR))
            ->where('queued_at', '>=', now()->subMinutes(SourceRefresh::MAX_MINUTOS_EN_COLA))
            ->exists();

        return $esperando && ! SourceRefresh::query()->activas()->where('status', SourceRefresh::EN_PROCESO)->exists();
    }

    /** @return array{pendientes: int, reservados: int, fallidos: int} Estado crudo de las tablas de cola de Laravel. */
    #[Computed]
    public function colaLaravel(): array
    {
        return [
            'pendientes' => DB::table('jobs')->whereNull('reserved_at')->count(),
            'reservados' => DB::table('jobs')->whereNotNull('reserved_at')->count(),
            'fallidos' => DB::table('failed_jobs')->count(),
        ];
    }

    public function historial(): LengthAwarePaginator
    {
        return SourceRefresh::query()
            ->with('user')
            ->when($this->filtroFuente !== '', fn ($q) => $q->where('source', $this->filtroFuente))
            ->when($this->filtroEstado !== '', fn ($q) => $q->where('status', $this->filtroEstado))
            ->latest('queued_at')
            ->latest('id')
            ->paginate($this->porPagina, pageName: 'historial');
    }

    public function fallidos(): LengthAwarePaginator
    {
        $pagina = DB::table('failed_jobs')->latest('failed_at')->paginate(10, pageName: 'fallidos');

        $pagina->getCollection()->transform(function (object $f) {
            $payload = json_decode($f->payload, true) ?? [];
            preg_match('/"source";s:\d+:"([^"]+)"/', (string) ($payload['data']['command'] ?? ''), $m);

            return (object) [
                'uuid' => $f->uuid,
                'failed_at' => $f->failed_at,
                'trabajo' => class_basename((string) ($payload['displayName'] ?? '')),
                'fuente' => isset($m[1]) ? (SourceCredentials::LABELS[$m[1]] ?? $m[1]) : null,
                'error' => Str::limit(SecretMasker::mask(strtok((string) $f->exception, "\n")), 300),
            ];
        });

        return $pagina;
    }

    public function reintentar(string $uuid): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        Artisan::call('queue:retry', ['id' => [$uuid]]);
        $this->dispatch('notify', type: 'success', message: 'Trabajo devuelto a la cola.');
    }

    public function descartar(string $uuid): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        Artisan::call('queue:forget', ['id' => $uuid]);
        $this->dispatch('notify', type: 'success', message: 'Trabajo fallido descartado.');
    }

    public function render(): View
    {
        return view('livewire.dashboard.cola.index', [
            'historialPagina' => $this->historial(),
            'fallidosPagina' => $this->fallidos(),
            'fuentes' => SourceCredentials::LABELS,
        ]);
    }
}
