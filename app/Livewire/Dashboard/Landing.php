<?php

namespace App\Livewire\Dashboard;

use App\Models\DataSnapshot;
use App\Support\DataSourceRegistry;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Página de inicio del dashboard ('/dashboard'). Muestra una tarjeta por
 * cada fuente activa con el estado de su último snapshot (ok/error/sin
 * datos aún) y un enlace a su vista principal, para que el usuario vea de
 * un vistazo si todo está actualizado antes de entrar al detalle.
 */
#[Layout('layouts.app')]
class Landing extends Component
{
    /** @var array<int, array{source: string, empresa: string, label: string, route: string, snapshot: ?DataSnapshot}> */
    public array $fuentes = [];

    public function mount(DataSourceRegistry $registry): void
    {
        // Cada fuente pertenece a una empresa: la vista agrupa las tarjetas por
        // empresa para que se entienda de quién es cada dato.
        $labels = [
            'crm_acoficum' => ['empresa' => 'acoficum', 'label' => 'Ventas', 'route' => 'ventas.rendimiento-comercial'],
            'facebook_ads' => ['empresa' => 'acoficum', 'label' => 'Facebook', 'route' => 'facebook.resumen'],
            'ga4' => ['empresa' => 'acoficum', 'label' => 'Google Analytics', 'route' => 'ga4.resumen'],
            'mailjet' => ['empresa' => 'acoficum', 'label' => 'Mailjet', 'route' => 'mailjet.campanas'],
            'crm_proderi' => ['empresa' => 'proderi', 'label' => 'Ventas', 'route' => 'ventas.rendimiento-proderi'],
            'facebook_proderi' => ['empresa' => 'proderi', 'label' => 'Facebook', 'route' => 'proderi.facebook.resumen'],
            'ga4_proderi' => ['empresa' => 'proderi', 'label' => 'Google Analytics', 'route' => 'proderi.ga4.resumen'],
        ];

        $this->fuentes = $registry->getActiveSources()
            ->map(function ($source) use ($labels, $registry) {
                $name = $source->sourceName();

                return [
                    'source' => $name,
                    'empresa' => $labels[$name]['empresa'] ?? 'otras',
                    'label' => $labels[$name]['label'] ?? $name,
                    'route' => $labels[$name]['route'] ?? 'dashboard',
                    'snapshot' => DataSnapshot::latestForSource($name)->first(),
                    'sin_configurar' => $registry->isUnconfigured($source),
                ];
            })
            ->all();
    }

    public function render(): View
    {
        return view('livewire.dashboard.landing');
    }
}
