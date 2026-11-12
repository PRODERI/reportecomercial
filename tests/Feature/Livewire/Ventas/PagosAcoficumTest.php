<?php

use App\Livewire\Dashboard\Ventas\PagosAcoficum;
use App\Models\PagosVenta;
use App\Models\User;
use Livewire\Livewire;

function pago(string $id, array $over = []): void
{
    PagosVenta::create($over + [
        'id' => $id, 'status' => 'paid', 'amount' => 100000, 'currency' => 'COP', 'payment_method' => 'card', 'card_brand' => 'VS',
        'paid_at' => '2026-10-10 10:00:00', 'api_created_at' => '2026-10-10 10:00:00',
        'product_name' => 'Congreso', 'product_type' => 'one_time', 'plan_interval' => 'yearly',
        'customer_id' => 'c-'.$id, 'country' => 'Colombia', 'city' => 'Bogotá', 'economic_sector' => 'Servicios',
        'person_type' => 'natural', 'dian_status' => 'pending', 'synced_at' => now(),
    ]);
}

beforeEach(fn () => $this->actingAs(User::factory()->create()));

it('renderiza sin datos sincronizados', function () {
    Livewire::test(PagosAcoficum::class)->assertOk()->assertSee('Todavía no hay pagos cargados');
});

it('calcula ingreso, ticket, aprobación y nunca suma monedas distintas', function () {
    pago('a', ['amount' => 300000]);
    pago('b', ['amount' => 100000]);
    pago('c', ['status' => 'failed', 'amount' => 50000, 'paid_at' => null, 'failure_reason' => 'Fondos insuficientes']);
    pago('d', ['currency' => 'USD', 'amount' => 70]);

    $c = Livewire::test(PagosAcoficum::class)->assertOk();
    $k = $c->instance()->kpis;

    expect($k['ingreso'])->toBe(400000.0)
        ->and($k['pagos'])->toBe(2)
        ->and($k['ticket'])->toBe(200000.0)
        ->and($k['aprobacion'])->toBe(66.7)
        ->and($c->instance()->fallos[0]['motivo'])->toBe('Fondos insuficientes');

    $c->set('moneda', 'USD');
    expect($c->instance()->kpis['ingreso'])->toBe(70.0);
});

it('el rango filtra por fecha de pago y compara contra el período anterior', function () {
    pago('a', ['amount' => 200000, 'paid_at' => '2026-10-10 10:00:00']);
    pago('b', ['amount' => 100000, 'paid_at' => '2026-09-10 10:00:00']);

    $c = Livewire::test(PagosAcoficum::class)->set('desde', '2026-10-01')->set('hasta', '2026-10-31');

    expect($c->instance()->kpis['ingreso'])->toBe(200000.0)
        ->and($c->instance()->kpis['anterior'])->toBe(100000.0)
        ->and($c->instance()->kpis['crecimiento'])->toBe(100.0);
});

it('agrupa por producto y marca como nuevo al cliente cuyo primer pago cae en el rango', function () {
    pago('a', ['product_name' => 'Congreso', 'customer_id' => 'x', 'paid_at' => '2026-09-01 10:00:00']);
    pago('b', ['product_name' => 'Curso', 'customer_id' => 'x', 'paid_at' => '2026-10-10 10:00:00']);
    pago('c', ['product_name' => 'Curso', 'customer_id' => 'y', 'paid_at' => '2026-10-11 10:00:00']);

    $c = Livewire::test(PagosAcoficum::class)->set('desde', '2026-10-01')->set('hasta', '2026-10-31');

    expect($c->instance()->porProducto[0]['nombre'])->toBe('Curso')
        ->and($c->instance()->kpis['nuevos'])->toBe(1)
        ->and($c->instance()->kpis['recurrentes'])->toBe(1);
});

it('la ruta exige sesión', function () {
    auth()->logout();
    $this->get(route('ventas.pagos-acoficum'))->assertRedirect();
});

it('la ruta carga autenticado', function () {
    pago('a');
    $this->get(route('ventas.pagos-acoficum'))->assertOk()->assertSee('Pagos Acoficum');
});
