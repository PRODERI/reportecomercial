<?php

use App\Livewire\Dashboard\Facebook\Pagina;
use App\Models\DataSnapshot;
use App\Models\User;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

it('renders without a snapshot', function () {
    Livewire::test(Pagina::class)->assertOk();
});

it('computes seguidores, crecimiento and monthly detail from the organic payload', function () {
    // Dos snapshots históricos dentro del rango de por_dia (2026-08-01 a
    // 2026-09-01): la tendencia de seguidores se construye a partir de
    // estos refreshes, no de un campo 'seguidores' por día en el payload
    // (Meta ya no lo expone — ver FacebookAdsService).
    DataSnapshot::create([
        'source' => 'facebook_ads',
        'extracted_at' => '2026-08-01',
        'status' => 'ok',
        'error_message' => null,
        'payload' => ['pagina_organica' => ['seguidores_actuales' => 600, 'por_dia' => []]],
    ]);

    DataSnapshot::create([
        'source' => 'facebook_ads',
        'extracted_at' => '2026-08-20',
        'status' => 'ok',
        'error_message' => null,
        'payload' => [
            'pagina_organica' => [
                'seguidores_actuales' => 632,
                'por_dia' => [
                    ['fecha' => '2026-08-01', 'vistas' => 10, 'interacciones' => 5],
                    ['fecha' => '2026-08-02', 'vistas' => 20, 'interacciones' => 8],
                    ['fecha' => '2026-09-01', 'vistas' => 5, 'interacciones' => 2],
                ],
            ],
        ],
    ]);

    $component = Livewire::test(Pagina::class)->assertOk();

    expect($component->get('seguidoresActuales'))->toBe(632);
    expect($component->instance()->crecimientoPct)->toBeFloat();

    $mensual = $component->instance()->detalleMensual;
    expect($mensual->firstWhere('mes', '2026-08')['vistas'])->toBe(30);
});
