<?php

use App\Livewire\Dashboard\Ventas\RendimientoComercial;
use App\Models\DataSnapshot;
use App\Models\SalesGoal;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());

    DataSnapshot::create([
        'source' => 'crm_acoficum',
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

it('scopes the monthly trend and year-end projection to the current calendar year, ignoring Desde/Hasta and prior years', function () {
    // Historial de esta prueba en el mismo día (2026-09-02, ver docblock de
    // la clase): "todo el histórico" producía saltos confusos con datos
    // aislados de años anteriores; "respetar Desde/Hasta" dejaba la
    // tendencia con un solo mes al acotar el filtro. "Año en curso" es el
    // tercer y definitivo criterio, y no depende de ningún filtro.
    DataSnapshot::create([
        'source' => 'crm_acoficum',
        // Posterior al snapshot del beforeEach, para que latestForSource() lo elija.
        'extracted_at' => now()->addMinute(),
        'status' => 'ok',
        'error_message' => null,
        'payload' => [
            'vendedores' => [],
            'origenes' => [],
            'negociaciones_ganadas' => [
                // Año anterior: debe quedar fuera sin importar el filtro.
                ['id' => '50', 'vendedor_id' => '1', 'valor' => 100, 'fecha_creacion' => '2025-05-01', 'fecha_cierre' => '2025-05-01', 'origen_id' => 'WEB'],
                ['id' => '100', 'vendedor_id' => '1', 'valor' => 500000, 'fecha_creacion' => '2026-01-01', 'fecha_cierre' => '2026-01-15', 'origen_id' => 'WEB'],
                ['id' => '101', 'vendedor_id' => '2', 'valor' => 300000, 'fecha_creacion' => '2026-01-05', 'fecha_cierre' => '2026-01-20', 'origen_id' => 'WEB'],
            ],
            'productos_vendidos' => [],
        ],
    ]);

    // Un filtro Desde/Hasta muy angosto no debe reducir la tendencia
    // mensual — es justamente lo que se pidió evitar.
    $component = Livewire::test(RendimientoComercial::class)
        ->set('desde', '2026-08-01')
        ->set('hasta', '2026-08-02');

    $meses = $component->instance()->tendenciaMensual()->pluck('mes')->all();

    expect($meses)->toBe(['2026-01']);
    expect($meses)->not->toContain('2025-05');
});

it('resets the date range to the full available period', function () {
    $component = Livewire::test(RendimientoComercial::class)
        ->set('desde', '2026-01-01')
        ->set('hasta', '2026-01-16')
        ->call('verTodoElPeriodoVentas');

    expect($component->get('desde'))->toBe('2026-01-15');
    expect($component->get('hasta'))->toBe('2026-01-20');
});
