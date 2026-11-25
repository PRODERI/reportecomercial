<?php

namespace App\Livewire\Dashboard;

use App\Models\SourceRefresh;
use App\Support\DataSourceRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Botón de actualización manual del dashboard (vive en el sidebar). Encola
 * un RefreshDataSourceJob por fuente vía SourceRefresh::despachar() — el
 * mismo camino que el scheduler diario — y NO bloquea la pantalla: el
 * progreso lo muestra el aviso superior (App\Livewire\Dashboard\RefreshStatus),
 * que lee el estado desde `source_refreshes` y por eso sobrevive a la
 * navegación entre páginas.
 *
 * Mientras haya una actualización en curso el botón queda deshabilitado
 * (estado leído de la base de datos, no de una propiedad del componente,
 * que se perdería al navegar).
 *
 * Rate limiting (Fase 4): 1 refresh manual cada DECAY_SECONDS por usuario,
 * para no agotar las cuotas de las APIs externas con clics repetidos.
 */
class RefreshButton extends Component
{
    /** Máximo de refrescos manuales permitidos por usuario en la ventana de DECAY_SECONDS. */
    private const MAX_ATTEMPTS = 1;

    private const DECAY_SECONDS = 300;

    public string $throttleMessage = '';

    public function refresh(DataSourceRegistry $registry): void
    {
        $this->throttleMessage = '';

        if (SourceRefresh::query()->activas()->exists()) {
            $this->dispatch('notify', type: 'info', message: 'Ya hay una actualización en curso.');

            return;
        }

        $key = 'sources-refresh:'.(auth()->id() ?? request()->ip());

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);
            $this->throttleMessage = "Ya se actualizaron los datos recientemente. Intenta de nuevo en {$seconds}s.";
            $this->dispatch('notify', type: 'warning', message: $this->throttleMessage);

            return;
        }

        $sources = $registry->getRefreshableSources();

        if ($sources->isEmpty()) {
            return;
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);

        [$from, $to] = DataSourceRegistry::defaultDateRange();

        foreach ($sources as $source) {
            SourceRefresh::despachar($source->sourceName(), $from, $to, 'manual', auth()->id());
        }

        // El aviso superior arranca su seguimiento; el usuario sigue navegando.
        $this->dispatch('refresh-started');
        $this->dispatch('notify', type: 'info', message: 'Actualización en curso. Puedes seguir usando el panel.');
    }

    /** Vuelve a pintar el botón (habilitado) cuando el aviso superior detecta que terminó. */
    #[On('data-refreshed')]
    public function alTerminar(): void {}

    public function render(): View
    {
        return view('livewire.dashboard.refresh-button', [
            'refreshing' => SourceRefresh::query()->activas()->exists(),
        ]);
    }
}
