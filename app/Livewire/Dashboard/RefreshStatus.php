<?php

namespace App\Livewire\Dashboard;

use App\Models\SourceRefresh;
use App\Support\SourceCredentials;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Aviso NO bloqueante de "Actualizando datos…" que se pinta arriba de cada
 * reporte (está en layouts/app.blade.php). Reemplaza al modal de
 * SweetAlert que impedía usar la app mientras corrían las fuentes.
 *
 * Lee el progreso desde `source_refreshes`, así que funciona igual si el
 * refresh lo lanzó este usuario, otro, o el scheduler de las 06:00, y
 * sobrevive a la navegación (el layout se vuelve a montar en cada página).
 *
 * Una "tanda" es el conjunto de filas encoladas desde `$inicio` (la fila
 * activa más antigua). Al no quedar ninguna activa, despacha
 * `data-refreshed` (los reportes abiertos se recargan solos) y avisa el
 * resultado, como advertencia si alguna fuente terminó en error.
 */
class RefreshStatus extends Component
{
    /** Inicio de la tanda que se está siguiendo; null si no hay ninguna en curso. */
    public ?string $inicio = null;

    public function mount(): void
    {
        $this->seguirTandaActiva();
    }

    #[On('refresh-started')]
    public function seguirTandaActiva(): void
    {
        $primera = SourceRefresh::query()->activas()->min('queued_at');

        $this->inicio = $primera ? Carbon::parse($primera)->toDateTimeString() : null;
    }

    /** Lo llama el wire:poll mientras hay tanda en curso. */
    public function verificar(): void
    {
        if ($this->inicio === null || SourceRefresh::query()->activas()->exists()) {
            return;
        }

        $conError = $this->tanda()->where('status', '!=', SourceRefresh::OK)
            ->map(fn (SourceRefresh $r) => SourceCredentials::LABELS[$r->source] ?? $r->source);

        $this->inicio = null;
        $this->dispatch('data-refreshed');

        $conError->isEmpty()
            ? $this->dispatch('notify', type: 'success', message: 'Datos actualizados correctamente.')
            : $this->dispatch('notify', type: 'warning', message: 'Se actualizó, pero con errores en: '.$conError->unique()->implode(', ').'.');
    }

    /** @return Collection<int, SourceRefresh> */
    private function tanda(): Collection
    {
        return $this->inicio === null
            ? collect()
            : SourceRefresh::query()->where('queued_at', '>=', $this->inicio)->get();
    }

    public function render(): View
    {
        $tanda = $this->tanda();
        $activas = $tanda->isEmpty() ? collect() : SourceRefresh::query()->activas()->where('queued_at', '>=', $this->inicio)->get();
        $nombre = fn (SourceRefresh $r) => SourceCredentials::LABELS[$r->source] ?? $r->source;

        return view('livewire.dashboard.refresh-status', [
            'total' => $tanda->count(),
            'listas' => $tanda->count() - $activas->count(),
            'enProceso' => $activas->where('status', SourceRefresh::EN_PROCESO)->map($nombre)->values(),
        ]);
    }
}
