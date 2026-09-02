<?php

use App\Livewire\Dashboard\Facebook\Resumen;
use App\Models\DataSnapshot;
use App\Models\User;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

it('renders without a snapshot', function () {
    Livewire::test(Resumen::class)->assertOk()->assertSee('Todavía no se ha ejecutado un refresh');
});

it('renders the error state', function () {
    DataSnapshot::create(['source' => 'facebook_ads', 'extracted_at' => now(), 'status' => 'error', 'error_message' => 'token inválido', 'payload' => []]);

    Livewire::test(Resumen::class)->assertOk()->assertSee('token inválido');
});

it('computes the 8 KPIs and the per-campaign comparison, deriving CTR/CPC/costo por resultado from grouped totals', function () {
    DataSnapshot::create([
        'source' => 'facebook_ads',
        'extracted_at' => now(),
        'status' => 'ok',
        'error_message' => null,
        'payload' => [
            'por_campana' => [
                ['fecha' => '2026-08-01', 'campana' => 'Campaña A', 'gasto' => 600, 'impresiones' => 30000, 'clics' => 300, 'alcance' => 4000, 'conversiones' => 3],
                ['fecha' => '2026-08-02', 'campana' => 'Campaña A', 'gasto' => 400, 'impresiones' => 20000, 'clics' => 200, 'alcance' => 3000, 'conversiones' => 2],
            ],
            'pagina_organica' => [],
        ],
    ]);

    $component = Livewire::test(Resumen::class)->assertOk()->assertSee('$1.000');

    $fila = $component->instance()->porCampanaAgrupado()[0];
    expect($fila['campana'])->toBe('Campaña A');
    expect($fila['gasto'])->toBe(1000.0);
    expect($fila['ctr'])->toBe(1.0); // 500 clics / 50000 impresiones * 100
    expect($fila['costo_por_resultado'])->toBe(200.0); // 1000 / 5 resultados

    $resumen = $component->instance()->resumen();
    expect($resumen['inversion'])->toBe(1000.0);
    expect($resumen['cpc'])->toBe(2.0); // 1000 / 500 clics
    expect($resumen['alcance'])->toBe(7000);
    expect($resumen['resultados'])->toBe(5.0);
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

    $component = Livewire::test(Resumen::class)
        ->set('desde', '2026-08-01')
        ->set('hasta', '2026-08-01');

    expect($component->instance()->resumen()['inversion'])->toBe(600.0);
});

it('keeps the monthly investment trend unfiltered by the selected date range', function () {
    DataSnapshot::create([
        'source' => 'facebook_ads',
        'extracted_at' => now(),
        'status' => 'ok',
        'error_message' => null,
        'payload' => [
            'por_campana' => [
                ['fecha' => '2026-07-15', 'campana' => 'Campaña A', 'gasto' => 500, 'impresiones' => 100, 'clics' => 10, 'alcance' => 50, 'conversiones' => 1],
                ['fecha' => '2026-08-01', 'campana' => 'Campaña A', 'gasto' => 600, 'impresiones' => 300, 'clics' => 30, 'alcance' => 100, 'conversiones' => 3],
            ],
        ],
    ]);

    $component = Livewire::test(Resumen::class)
        ->set('desde', '2026-08-01')
        ->set('hasta', '2026-08-01');

    $tendencia = $component->instance()->tendenciaMensual();
    expect($tendencia->firstWhere('mes', '2026-07')['gasto'])->toBe(500.0);
    expect($tendencia->firstWhere('mes', '2026-08')['gasto'])->toBe(600.0);
});
