<?php

use App\Livewire\Dashboard\Facebook\Detalle;
use App\Models\DataSnapshot;
use App\Models\User;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

it('renders without a snapshot', function () {
    Livewire::test(Detalle::class)->assertOk()->assertSee('Todavía no se ha ejecutado un refresh');
});

it('computes the 8 KPIs across the 3 sections plus campañas activas (account-wide, unfiltered)', function () {
    DataSnapshot::create([
        'source' => 'facebook_ads',
        'extracted_at' => now(),
        'status' => 'ok',
        'error_message' => null,
        'payload' => [
            'por_campana' => [
                ['fecha' => '2026-08-01', 'campana' => 'Campaña A', 'gasto' => 600, 'impresiones' => 30000, 'clics' => 300, 'alcance' => 4000, 'conversiones' => 3],
                ['fecha' => '2026-08-02', 'campana' => 'Campaña B', 'gasto' => 400, 'impresiones' => 20000, 'clics' => 200, 'alcance' => 3000, 'conversiones' => 2],
            ],
            'campanas_activas' => 2,
        ],
    ]);

    $component = Livewire::test(Detalle::class)->assertOk();

    $resumen = $component->instance()->resumen();
    expect($resumen['inversion'])->toBe(1000.0);
    expect($resumen['alcance'])->toBe(7000);
    expect($resumen['ctr'])->toBe(1.0); // 500 clics / 50000 impresiones * 100
    expect($resumen['cpc'])->toBe(2.0); // 1000 / 500 clics
    expect($resumen['cpm'])->toBe(20.0); // (1000 / 50000) * 1000
    expect($resumen['resultados'])->toBe(5.0);
    expect($resumen['costo_por_resultado'])->toBe(200.0); // 1000 / 5

    expect($component->get('campanasActivas'))->toBe(2);
});

it('excludes campaign days outside the selected date range', function () {
    DataSnapshot::create([
        'source' => 'facebook_ads',
        'extracted_at' => now(),
        'status' => 'ok',
        'error_message' => null,
        'payload' => [
            'por_campana' => [
                ['fecha' => '2026-08-01', 'campana' => 'Campaña A', 'gasto' => 600, 'impresiones' => 300, 'clics' => 30, 'alcance' => 100, 'conversiones' => 3],
                ['fecha' => '2026-08-02', 'campana' => 'Campaña A', 'gasto' => 400, 'impresiones' => 200, 'clics' => 20, 'alcance' => 80, 'conversiones' => 2],
            ],
        ],
    ]);

    $component = Livewire::test(Detalle::class)
        ->set('desde', '2026-08-01')
        ->set('hasta', '2026-08-01');

    expect($component->instance()->resumen()['inversion'])->toBe(600.0);
});
