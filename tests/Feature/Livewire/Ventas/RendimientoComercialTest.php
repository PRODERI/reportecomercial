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

it('filtra y suma por fecha_venta, no por fecha_cierre, cuando ambas estan presentes y difieren', function () {
    // Deal 1 se cerro en el CRM el 15 de enero (fecha_cierre) pero la venta
    // real se registro el 3 de septiembre (fecha_venta) — ver conversacion
    // 2026-09-21/22: closed_at/fecha_cierre no siempre coincide con cuando
    // se cobro/factura la venta.
    DataSnapshot::create([
        'source' => 'crm_acoficum',
        'extracted_at' => now()->addMinute(),
        'status' => 'ok',
        'error_message' => null,
        'payload' => [
            'vendedores' => [
                ['id' => '1', 'nombre' => 'Daniel Arroyo', 'activo' => true],
            ],
            'origenes' => [],
            'negociaciones_ganadas' => [
                ['id' => '200', 'vendedor_id' => '1', 'valor' => 700000, 'fecha_creacion' => '2026-01-01', 'fecha_cierre' => '2026-01-15', 'fecha_venta' => '2026-09-03', 'origen_id' => 'WEB'],
            ],
            'productos_vendidos' => [],
        ],
    ]);

    // Si el filtro usara fecha_cierre, este rango (enero) traeria el deal;
    // si usa fecha_venta (septiembre), no deberia aparecer.
    $enero = Livewire::test(RendimientoComercial::class)
        ->set('desde', '2026-01-01')
        ->set('hasta', '2026-01-31');

    expect($enero->instance()->ingresoTotal)->toBe(0.0);

    $septiembre = Livewire::test(RendimientoComercial::class)
        ->set('desde', '2026-09-01')
        ->set('hasta', '2026-09-30');

    expect($septiembre->instance()->ingresoTotal)->toBe(700000.0);
});

it('usa fecha_cierre como respaldo cuando fecha_venta viene vacia', function () {
    // Negociaciones viejas migradas del CRM anterior que nunca tuvieron
    // fecha_venta diligenciada no deben desaparecer del reporte.
    DataSnapshot::create([
        'source' => 'crm_acoficum',
        'extracted_at' => now()->addMinute(),
        'status' => 'ok',
        'error_message' => null,
        'payload' => [
            'vendedores' => [],
            'origenes' => [],
            'negociaciones_ganadas' => [
                ['id' => '300', 'vendedor_id' => '1', 'valor' => 250000, 'fecha_creacion' => '2026-03-01', 'fecha_cierre' => '2026-03-10', 'fecha_venta' => null, 'origen_id' => 'WEB'],
            ],
            'productos_vendidos' => [],
        ],
    ]);

    $component = Livewire::test(RendimientoComercial::class)
        ->set('desde', '2026-03-01')
        ->set('hasta', '2026-03-31');

    expect($component->instance()->ingresoTotal)->toBe(250000.0);
});

it('reads the crm_proderi snapshot and keeps goals separate per source', function () {
    DataSnapshot::create([
        'source' => 'crm_proderi',
        'extracted_at' => now(),
        'status' => 'ok',
        'error_message' => null,
        'payload' => [
            'vendedores' => [['id' => '9', 'nombre' => 'Vendedor Proderi', 'activo' => true]],
            'origenes' => [],
            'negociaciones_ganadas' => [
                ['id' => '900', 'titulo' => 'Deal P', 'vendedor_id' => '9', 'valor' => 1000, 'moneda' => 'COP', 'fecha_creacion' => '2026-01-01', 'fecha_cierre' => '2026-01-10', 'origen_id' => null],
            ],
            'productos_vendidos' => [],
        ],
    ]);
    SalesGoal::create(['source' => 'crm_acoficum', 'year' => 2026, 'month' => 1, 'target_amount' => 999]);

    $this->get('/ventas/rendimiento-proderi')->assertOk()->assertSee('Rendimiento Proderi');

    Livewire::test(RendimientoComercial::class, ['source' => 'crm_proderi'])
        ->assertSet('source', 'crm_proderi')
        ->assertSet('snapshot.source', 'crm_proderi')
        ->assertCount('metasConfiguradas', 0);
});
