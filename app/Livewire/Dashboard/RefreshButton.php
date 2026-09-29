<?php

namespace App\Livewire\Dashboard;

use App\Jobs\RefreshDataSourceJob;
use App\Models\DataSnapshot;
use App\Support\DataSourceRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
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
 *
 * Rate limiting (Fase 4, adaptado): como no existe un endpoint HTTP
 * `/api/refresh` (Livewire es la capa de interacción, sin API intermedia),
 * el throttle se aplica aquí directamente por usuario, no vía middleware
 * `throttle` de una ruta — mismo objetivo: evitar agotar las cuotas de las
 * APIs externas si alguien queda haciendo clic repetido en el botón.
 */
class RefreshButton extends Component
{
    /** Máximo de refrescos manuales permitidos por usuario en la ventana de DECAY_SECONDS. */
    private const MAX_ATTEMPTS = 1;

    private const DECAY_SECONDS = 300;

    public bool $refreshing = false;

    public ?string $startedAt = null;

    public string $throttleMessage = '';

    /**
     * Despacha un job por cada fuente activa y arranca el polling de
     * estado. Antes de despachar, aplica el rate limit por usuario: si se
     * excede, no despacha nada y expone `$throttleMessage` para la vista.
     */
    public function refresh(DataSourceRegistry $registry): void
    {
        $this->throttleMessage = '';

        $key = $this->rateLimiterKey();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);
            $this->throttleMessage = "Ya se actualizaron los datos recientemente. Intenta de nuevo en {$seconds}s.";
            $this->dispatch('notify', type: 'warning', message: $this->throttleMessage);

            return;
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);

        [$from, $to] = DataSourceRegistry::defaultDateRange();

        $sources = $registry->getRefreshableSources();

        foreach ($sources as $source) {
            RefreshDataSourceJob::dispatch($source->sourceName(), $from, $to);
        }

        $this->refreshing = ! $sources->isEmpty();
        // Formato "Y-m-d H:i:s" para que la comparación de string en la
        // consulta de checkStatus() coincida con el formato de `created_at`
        // en SQLite (toIso8601String() usa "T" y rompería el orden lexicográfico).
        $this->startedAt = now()->format('Y-m-d H:i:s');

        if ($this->refreshing) {
            // Modal de SweetAlert2 con contador (ver resources/js/notifications.js),
            // se mantiene abierto hasta que checkStatus() despache el 'notify'
            // de resultado — no tiene timeout propio porque no sabemos de
            // antemano cuánto van a tardar las APIs externas.
            $this->dispatch('loading-start', message: 'Actualizando datos…');
        }
    }

    private function rateLimiterKey(): string
    {
        return 'sources-refresh:'.(auth()->id() ?? request()->ip());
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

        $activeSourceNames = $registry->getRefreshableSources()->map->sourceName();

        $refreshedCount = DataSnapshot::query()
            ->whereIn('source', $activeSourceNames)
            ->where('created_at', '>=', $this->startedAt)
            ->distinct()
            ->count('source');

        if ($refreshedCount >= $activeSourceNames->count()) {
            $this->refreshing = false;
            $this->dispatch('data-refreshed');
            $this->notificarResultado($activeSourceNames);
        }
    }

    /**
     * Notifica el resultado del refresh vía SweetAlert2 (evento `notify`,
     * escuchado globalmente en resources/js/notifications.js). Si alguna
     * fuente terminó en `error`, se avisa como advertencia en vez de éxito
     * — el usuario no debería asumir que todo se actualizó bien solo
     * porque el botón dejó de girar.
     *
     * @param  Collection<int, string>  $activeSourceNames
     */
    private function notificarResultado($activeSourceNames): void
    {
        $conError = DataSnapshot::query()
            ->whereIn('source', $activeSourceNames)
            ->where('created_at', '>=', $this->startedAt)
            ->where('status', 'error')
            ->pluck('source');

        if ($conError->isNotEmpty()) {
            $this->dispatch('notify', type: 'warning', message: 'Se actualizó, pero con errores en: '.$conError->implode(', ').'.');

            return;
        }

        $this->dispatch('notify', type: 'success', message: 'Datos actualizados correctamente.');
    }

    public function render(): View
    {
        return view('livewire.dashboard.refresh-button');
    }
}
