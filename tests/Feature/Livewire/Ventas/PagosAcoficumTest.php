<?php

use App\Livewire\Dashboard\Ventas\PagosAcoficum;
use App\Models\PagosCliente;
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
    $this->get(route('ventas.pagos-acoficum'))->assertOk()->assertSee('Pagos reales Acoficum');
});

it('muestra el nombre y la empresa reales de los mayores clientes', function () {
    PagosCliente::create(['id' => 'c-a', 'nombre' => 'Ana Prueba', 'empresa' => 'Empresa Demo SAS', 'city' => 'Bogotá', 'synced_at' => now()]);
    pago('a', ['customer_id' => 'c-a', 'amount' => 500000]);

    $top = Livewire::test(PagosAcoficum::class)->instance()->clientes['lista'][0];

    expect($top['nombre'])->toBe('Ana Prueba')->and($top['empresa'])->toBe('Empresa Demo SAS')->and($top['pct'])->toBe(100.0);

    Livewire::test(PagosAcoficum::class)->call('seleccionar', 'clientes')->assertSee('Ana Prueba')->assertSee('Empresa Demo SAS');
});

it('cada pestaña muestra solo lo suyo y una pestaña inválida se ignora', function () {
    pago('a');

    Livewire::test(PagosAcoficum::class)
        ->assertSee('Lectura rápida')->assertDontSee('Mayores clientes del rango')
        ->call('seleccionar', 'clientes')->assertSee('Mayores clientes del rango')->assertDontSee('Lectura rápida')
        ->call('seleccionar', 'cobro')->assertSee('Por qué fallan los pagos')
        ->call('seleccionar', 'inexistente')->assertSet('pestana', 'cobro');
});

it('la lectura rápida resume lo importante en frases', function () {
    pago('a', ['amount' => 300000]);
    pago('b', ['status' => 'failed', 'amount' => 50000, 'paid_at' => null]);

    $textos = collect(Livewire::test(PagosAcoficum::class)->instance()->lecturas)->pluck('texto')->implode(' ');

    expect($textos)->toContain('Congreso')->toContain('1 pagos fallaron');
});

it('pagina las tablas de 15 en 15 por defecto y permite cambiar la cantidad', function () {
    foreach (range(1, 40) as $i) {
        pago("p$i", ['customer_id' => "c$i", 'product_name' => "Producto $i", 'amount' => 1000 * $i]);
    }

    $c = Livewire::test(PagosAcoficum::class)->call('seleccionar', 'productos');

    expect($c->instance()->porPagina)->toBe(15)
        ->and($c->instance()->paginar($c->instance()->porProducto, 'productos'))->toHaveCount(15)
        ->and($c->instance()->paginar($c->instance()->porProducto, 'productos')->lastPage())->toBe(3);

    $c->assertSee('Mostrando 1–15 de 40')->call('nextPage', 'productos')->assertSee('Mostrando 16–30 de 40');

    $c->set('porPagina', 50)->assertSee('Mostrando 1–40 de 40');
});

it('rechaza una cantidad de filas no permitida y vuelve a 15', function () {
    pago('a');

    Livewire::test(PagosAcoficum::class)->set('porPagina', 7)->assertSet('porPagina', 15);
});

it('la lista de clientes incluye a todos, no solo a los diez primeros', function () {
    foreach (range(1, 20) as $i) {
        pago("p$i", ['customer_id' => "c$i"]);
    }

    expect(Livewire::test(PagosAcoficum::class)->instance()->clientes['lista'])->toHaveCount(20);
});
