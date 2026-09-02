<?php

namespace App\Livewire\Dashboard\Facebook;

use App\Models\DataSnapshot;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Resumen de campañas pagadas de Facebook Ads (Marketing API): totales del
 * período cacheado (gasto, impresiones, clics, conversiones) y ranking de
 * campañas. Consulta directamente el último DataSnapshot de 'facebook_ads'
 * — sin lógica de negocio en la vista, solo presentación (CLAUDE.md Fase 6).
 */
#[Layout('layouts.app')]
class Resumen extends Component
{
    public ?DataSnapshot $snapshot = null;

    public array $resumen = [];

    public array $porCampana = [];

    public function mount(): void
    {
        $this->snapshot = DataSnapshot::latestForSource('facebook_ads')->first();

        $data = $this->snapshot?->payload ?? [];
        $this->resumen = $data['resumen'] ?? [];
        $this->porCampana = collect($data['por_campana'] ?? [])
            ->sortByDesc('gasto')
            ->values()
            ->all();
    }

    public function render()
    {
        return view('livewire.dashboard.facebook.resumen');
    }
}
