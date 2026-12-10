<?php

use App\Livewire\Dashboard\Afiliacion\Asociados;
use App\Models\PagosCliente;
use App\Models\PagosVenta;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('lector');
    $lector = User::factory()->create();
    $lector->assignRole('lector');
    $this->actingAs($lector);
});

function cliente(string $id, array $extra = []): PagosCliente
{
    return PagosCliente::create(array_merge([
        'id' => $id, 'company_id' => 'co-'.$id, 'person_type' => 'natural', 'country' => 'Colombia',
        'city' => 'Bogotá', 'economic_sector' => 'Financiero', 'nombre' => 'Nombre Privado', 'documento' => '1020304050',
        'synced_at' => now(),
    ], $extra));
}

/** Pago de la membresía (fecha en hora de Colombia, guardada en UTC). */
function pagoMembresia(string $cliente, string $fechaColombia, string $status = 'paid', array $extra = []): PagosVenta
{
    $fecha = Carbon::parse($fechaColombia, 'America/Bogota')->utc();

    return PagosVenta::create(array_merge([
        'id' => (string) Str::uuid(), 'status' => $status, 'amount' => 1200000, 'currency' => 'COP',
        'payment_method' => 'card', 'product_type' => 'subscription', 'product_name' => 'MEMBRESIA ASOCIADO ACOFICUM',
        'plan_interval' => 'yearly', 'plan_interval_count' => 1, 'subscription_id' => 'sub-'.$cliente,
        'subscription_status' => $status === 'paid' ? 'active' : 'payment_failed', 'users_quantity' => 1,
        'customer_id' => $cliente, 'paid_at' => $status === 'paid' ? $fecha : null, 'api_created_at' => $fecha,
        'synced_at' => now(),
    ], $extra));
}

it('cualquier usuario con sesión la ve y no muestra datos personales', function () {
    cliente('c1');
    pagoMembresia('c1', '2026-05-10 10:00');

    $this->get(route('acoficum.asociados'))
        ->assertOk()
        ->assertDontSee('Nombre Privado')
        ->assertDontSee('1020304050');
});

it('asociado es solo quien pagó la membresía, no otros productos', function () {
    cliente('c1');
    cliente('c2');
    cliente('c3');
    pagoMembresia('c1', '2026-05-10 10:00');
    pagoMembresia('c2', '2026-05-11 10:00', 'failed');
    PagosVenta::create(['id' => 'curso', 'status' => 'paid', 'amount' => 500000, 'currency' => 'COP', 'product_type' => 'one_time', 'customer_id' => 'c3', 'paid_at' => now(), 'synced_at' => now()]);

    $k = Livewire::test(Asociados::class)->get('analisis')['kpis'];

    expect($k['asociados'])->toBe(1)
        ->and($k['ingresos'])->toBe(1200000.0)
        ->and($k['aprobacion'])->toBe(50.0)
        ->and($k['fallidos'])->toBe(1)
        ->and($k['sin_pagar'])->toBe(1);
});

it('cuenta al asociado en el mes de su primer pago y suma renovaciones a los ingresos', function () {
    cliente('c1');
    cliente('c2');
    pagoMembresia('c1', '2026-04-15 10:00', 'failed');
    pagoMembresia('c1', '2026-04-16 10:00');
    pagoMembresia('c2', '2026-06-01 10:00', extra: ['users_quantity' => 3, 'person_type' => 'juridica']);
    pagoMembresia('c1', '2026-06-20 10:00', extra: ['amount' => 600000]);

    $a = Livewire::test(Asociados::class)->get('analisis');
    $mes = collect($a['graficos']['mes'])->keyBy('mes');

    expect($a['kpis']['asociados'])->toBe(2)
        ->and($a['kpis']['usuarios'])->toBe(4)
        ->and($mes['2026-04']['valor'])->toBe(1)
        ->and($mes['2026-04']['intentos'])->toBe(2)
        ->and($mes['2026-04']['aprobados'])->toBe(1)
        ->and($mes['2026-06']['valor'])->toBe(1)
        ->and($mes['2026-06']['ingresos'])->toBe(1800000.0)
        ->and($a['kpis']['pico']['valor'])->toBe(1);
});

it('muestra el estado de la membresía y los vencimientos próximos', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-10 12:00', 'America/Bogota'));
    cliente('c1');
    cliente('c2');
    pagoMembresia('c1', '2026-01-20 10:00');                              // vence el 20 de enero 2027
    pagoMembresia('c2', '2026-05-01 10:00');
    pagoMembresia('c2', '2026-11-01 10:00', 'failed', ['subscription_status' => 'payment_failed']);

    $a = Livewire::test(Asociados::class)->get('analisis');
    $estados = collect($a['graficos']['estado'])->pluck('valor', 'etiqueta');

    expect($estados->all())->toMatchArray(['Al día' => 1, 'Pago de renovación fallido' => 1])
        ->and($a['kpis']['renuevan_90'])->toBe(1)
        ->and(collect($a['graficos']['vencimientos'])->firstWhere('etiqueta', 'ene 2027')['valor'])->toBe(1);

    Carbon::setTestNow();
});

it('quita el código de la pasarela en los motivos de rechazo', function () {
    cliente('c1');
    pagoMembresia('c1', '2026-05-01 10:00', 'failed', ['failure_reason' => '00020-Transacción abandonada en PSE al regresar al punto previo']);
    pagoMembresia('c1', '2026-05-02 10:00', 'failed', ['failure_reason' => '00020-Transacción abandonada en PSE al regresar al punto previo']);
    pagoMembresia('c1', '2026-05-03 10:00', 'failed', ['failure_reason' => '04-(FAIL_INVALIDPARAMETERS) PSE no se encuentra disponible']);

    $a = Livewire::test(Asociados::class)->get('analisis');

    expect($a['graficos']['motivos'])->toBe([
        ['etiqueta' => 'Transacción abandonada en PSE al regresar al punto previo', 'valor' => 2],
        ['etiqueta' => 'PSE no se encuentra disponible', 'valor' => 1],
    ]);
});

it('aparece en el menú', function () {
    $this->get(route('dashboard'))->assertSee(route('acoficum.asociados'));
});
