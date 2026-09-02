<?php

namespace App\Livewire\Dashboard\Facebook;

use App\Models\DataSnapshot;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Detalle campaña por campaña de Facebook Ads (tabla completa con todas las
 * métricas), complemento del gráfico agregado de Resumen.php. Mismo
 * snapshot que Resumen — sin volver a llamar a la API.
 */
#[Layout('layouts.app')]
class Detalle extends Component
{
    public ?DataSnapshot $snapshot = null;

    public array $porCampana = [];

    public function mount(): void
    {
        $this->snapshot = DataSnapshot::latestForSource('facebook_ads')->first();

        $this->porCampana = collect($this->snapshot?->payload['por_campana'] ?? [])
            ->sortByDesc('gasto')
            ->values()
            ->all();
    }

    public function render()
    {
        return view('livewire.dashboard.facebook.detalle');
    }
}
