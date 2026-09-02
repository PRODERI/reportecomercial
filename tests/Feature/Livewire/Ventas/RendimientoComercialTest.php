<?php

use App\Livewire\Dashboard\Ventas\RendimientoComercial;
use App\Models\DataSnapshot;
use App\Models\SalesGoal;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());

    DataSnapshot::create([
        'source' => 'bitrix24',
        'extracted_at' => now(),
        'status' => 'ok',
        'error_message' => null,
        'payload' => [
            'vendedores' => [
                ['id' => '1', 'nombre' => 'Daniel Arroyo', 'activo' => true],
                ['id' => '2', 'nombre' => 'Mariana Marquez', 'activo' => true],
            ],
            'origenes' => [
                ['id' => 'WEB', 'nombre' => 'Página Web'],
            ],
            'negociaciones_ganadas' => [
                ['id' => '100', 'titulo' => 'Deal 1', 'vendedor_id' => '1', 'valor' => 500000, 'moneda' => 'COP', 'fecha_creacion' => '2026-01-01', 'fecha_cierre' => '2026-01-15', 'origen_id' => 'WEB'],
                ['id' => '101', 'titulo' => 'Deal 2', 'vendedor_id' => '2', 'valor' => 300000, 'moneda' => 'COP', 'fecha_creacion' => '2026-01-05', 'fecha_cierre' => '2026-01-20', 'origen_id' => 'WEB'],
            ],
            'productos_vendidos' => [
                ['deal_id' => '100', 'producto' => 'Membresía', 'precio' => 500000, 'cantidad' => 1],
            ],
        ],
    ]);
});

it('renders without a snapshot', function () {
    DataSnapshot::query()->delete();

    Livewire::test(RendimientoComercial::class)->assertOk();
});

it('computes ingreso total, ticket promedio and tiempo promedio de cierre over the full range', function () {
    $component = Livewire::test(RendimientoComercial::class)->assertOk();

    expect($component->instance()->ingresoTotal)->toBe(800000.0);
    expect($component->instance()->ticketPromedio)->toBe(400000.0);
    // Deal 1: 14 días (ene 1 -> ene 15), Deal 2: 15 días (ene 5 -> ene 20) => promedio 14.5
    expect($component->instance()->tiempoPromedioCierre)->toBe(14.5);
});

it('excludes deals outside the selected date range', function () {
    $component = Livewire::test(RendimientoComercial::class)
        ->set('desde', '2026-01-01')
        ->set('hasta', '2026-01-16');

    expect($component->instance()->ingresoTotal)->toBe(500000.0);
    expect($component->instance()->negociacionesFiltradas)->toHaveCount(1);
});

it('computes compliance percentage against a configured monthly goal', function () {
    SalesGoal::create(['year' => 2026, 'month' => 1, 'target_amount' => 400000]);

    $component = Livewire::test(RendimientoComercial::class)
        ->set('desde', '2026-01-01')
        ->set('hasta', '2026-01-31');

    // Meta prorrateada de enero completo (31 días cubiertos de 31) = 400000
    expect($component->instance()->metaRango)->toBe(400000.0);
    expect($component->instance()->pctCumplimiento)->toBe(200.0);
});

it('creates a new sales goal from the config panel', function () {
    Livewire::test(RendimientoComercial::class)
        ->set('metaAno', 2026)
        ->set('metaMes', 2)
        ->set('metaMonto', '1000000')
        ->call('guardarMeta');

    expect(SalesGoal::where('year', 2026)->where('month', 2)->first()?->target_amount)->toEqual(1000000);
});

it('resets the date range to the full available period', function () {
    $component = Livewire::test(RendimientoComercial::class)
        ->set('desde', '2026-01-01')
        ->set('hasta', '2026-01-16')
        ->call('verTodoElPeriodoVentas');

    expect($component->get('desde'))->toBe('2026-01-15');
    expect($component->get('hasta'))->toBe('2026-01-20');
});
