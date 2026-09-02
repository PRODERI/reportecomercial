<?php

namespace App\Livewire\Dashboard;

use App\Jobs\RefreshDataSourceJob;
use App\Models\DataSnapshot;
use App\Support\DataSourceRegistry;
use Livewire\Component;

/**
 * Botón de actualización manual del dashboard. Vive en el Sidebar (Fase 6)
 * y despacha los mismos RefreshDataSourceJob que usa el scheduler diario,
 * sin pasar por un endpoint HTTP intermedio: Livewire ES la capa de
 * interacción (ver CLAUDE.md Fase 3, punto 3).
 *
 * Mientras `$refreshing` es true, la vista renderiza un elemento con
 * `wire:poll` que llama a `checkStatus()`; al desaparecer ese elemento
 * (cuando `$refreshing` vuelve a false) Livewire deja de hacer polling,
 * evitando peticiones infinitas.
 */
class RefreshButton extends Component
{
    public bool $refreshing = false;

    public ?string $startedAt = null;

    /** Despacha un job por cada fuente activa y arranca el polling de estado. */
    public function refresh(DataSourceRegistry $registry): void
    {
        [$from, $to] = DataSourceRegistry::defaultDateRange();

        $sources = $registry->getActiveSources();

        foreach ($sources as $source) {
            RefreshDataSourceJob::dispatch($source->sourceName(), $from, $to);
        }

        $this->refreshing = ! $sources->isEmpty();
        // Formato "Y-m-d H:i:s" para que la comparación de string en la
        // consulta de checkStatus() coincida con el formato de `created_at`
        // en SQLite (toIso8601String() usa "T" y rompería el orden lexicográfico).
        $this->startedAt = now()->format('Y-m-d H:i:s');
    }

    /**
     * Considera terminado el refresh cuando cada fuente activa tiene al
     * menos un snapshot creado después de `startedAt`. Es una aproximación
     * simple (no rastrea IDs de job individuales) suficiente para reflejar
     * progreso en la UI sin acoplarse al backend de colas.
     */
    public function checkStatus(DataSourceRegistry $registry): void
    {
        if (! $this->refreshing || $this->startedAt === null) {
            return;
        }

        $activeSourceNames = $registry->getActiveSources()->map->sourceName();

        $refreshedCount = DataSnapshot::query()
            ->whereIn('source', $activeSourceNames)
            ->where('created_at', '>=', $this->startedAt)
            ->distinct()
            ->count('source');

        if ($refreshedCount >= $activeSourceNames->count()) {
            $this->refreshing = false;
            $this->dispatch('data-refreshed');
        }
    }

    public function render()
    {
        return view('livewire.dashboard.refresh-button');
    }
}
