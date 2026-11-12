<?php

use App\Livewire\Dashboard\Ventas\CrucePagos;
use App\Models\DataSnapshot;
use App\Models\PagosCliente;
use App\Models\PagosVenta;
use App\Models\User;
use App\Support\IdentityHash;
use Livewire\Livewire;

function snapshotCrmCruce(array $ganadas): void
{
    DataSnapshot::create([
        'source' => 'crm_acoficum', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null,
        'payload' => ['vendedores' => [['id' => 1, 'nombre' => 'Daniel Arroyo', 'activo' => true]], 'negociaciones_ganadas' => $ganadas],
    ]);
}

function ventaCrmCruce(int $id, string $correo, array $over = []): array
{
    return $over + [
        'id' => $id, 'titulo' => "Deal $id", 'vendedor_id' => 1, 'valor' => 100000.0, 'moneda' => 'COP',
        'fecha_venta' => '2026-10-10', 'fecha_cierre' => '2026-10-10',
        'contacto' => ['emails' => [IdentityHash::email($correo)], 'telefonos' => [], 'documentos' => []],
    ];
}

beforeEach(fn () => $this->actingAs(User::factory()->create()));

it('avisa si el CRM todavía no trae contactos o no hay pagos', function () {
    Livewire::test(CrucePagos::class)->assertSee('Todavía no hay datos del CRM');

    snapshotCrmCruce([['id' => 1, 'titulo' => 'Viejo', 'valor' => 1, 'fecha_cierre' => '2026-10-10']]);
    Livewire::test(CrucePagos::class)->assertSee('Falta actualizar el CRM');

    DataSnapshot::query()->delete();
    snapshotCrmCruce([ventaCrmCruce(1, 'a@x.com')]);
    Livewire::test(CrucePagos::class)->assertSee('Faltan los pagos');
});

it('cruza por documento además de correo y teléfono', function () {
    snapshotCrmCruce([ventaCrmCruce(1, 'no-coincide@x.com', ['contacto' => ['emails' => [], 'telefonos' => [], 'documentos' => [IdentityHash::document('52.267.667')]]])]);
    PagosCliente::create(['id' => 'c1', 'documento_hash' => IdentityHash::document('52267667'), 'synced_at' => now()]);
    PagosVenta::create(['id' => 'p1', 'status' => 'paid', 'amount' => 100000, 'currency' => 'COP', 'customer_id' => 'c1', 'paid_at' => '2026-10-11 09:00:00', 'synced_at' => now()]);

    $c = Livewire::test(CrucePagos::class);

    expect($c->instance()->cruce['leads'][0]['estado'])->toBe('cobrada');
});

it('muestra por defecto lo que hay que revisar y el resumen por vendedor', function () {
    snapshotCrmCruce([ventaCrmCruce(1, 'pago@x.com'), ventaCrmCruce(2, 'nopago@x.com'), ventaCrmCruce(3, 'ausente@x.com')]);
    PagosCliente::create(['id' => 'c1', 'email_hash' => IdentityHash::email('pago@x.com'), 'synced_at' => now()]);
    PagosCliente::create(['id' => 'c2', 'email_hash' => IdentityHash::email('nopago@x.com'), 'synced_at' => now()]);
    PagosVenta::create(['id' => 'p1', 'status' => 'paid', 'amount' => 100000, 'currency' => 'COP', 'customer_id' => 'c1', 'paid_at' => '2026-10-11 09:00:00', 'synced_at' => now()]);

    $c = Livewire::test(CrucePagos::class)->assertOk()->assertSee('Lectura rápida');

    expect(collect($c->instance()->ventasFiltradas)->pluck('estado')->sort()->values()->all())->toBe(['no_registrado', 'sin_pago'])
        ->and($c->instance()->porVendedor[0])->toMatchArray(['nombre' => 'Daniel Arroyo', 'ganadas' => 3, 'cobradas' => 1, 'sin_cobrar' => 2]);

    $c->set('estado', 'todas');
    expect($c->instance()->ventasFiltradas)->toHaveCount(3);
});

it('las tres pantallas de Acoficum comparten las pestañas', function () {
    PagosVenta::create(['id' => 'p1', 'status' => 'paid', 'amount' => 1, 'currency' => 'COP', 'paid_at' => '2026-10-11 09:00:00', 'synced_at' => now()]);

    foreach (['ventas.rendimiento-comercial', 'ventas.pagos-acoficum', 'ventas.cruce-pagos'] as $ruta) {
        $this->get(route($ruta))->assertOk()->assertSee('CRM vs. pagos')->assertSee('Pagos reales');
    }
});

it('pagina las ventas del CRM y no recorta la lista', function () {
    snapshotCrmCruce(collect(range(1, 40))->map(fn ($i) => ventaCrmCruce($i, "sin$i@x.com"))->all());
    PagosCliente::create(['id' => 'cx', 'email_hash' => IdentityHash::email('otro@x.com'), 'synced_at' => now()]);
    PagosVenta::create(['id' => 'px', 'status' => 'paid', 'amount' => 1, 'currency' => 'COP', 'customer_id' => 'cx', 'paid_at' => '2026-10-11 09:00:00', 'synced_at' => now()]);

    $c = Livewire::test(CrucePagos::class);

    expect($c->instance()->ventasFiltradas)->toHaveCount(40);
    $c->assertSee('Mostrando 1–15 de 40')->call('nextPage', 'ventas')->assertSee('Mostrando 16–30 de 40');
});

it('por defecto muestra las ventas nuevas y permite ver las migradas de Bitrix, comparándolas siempre', function () {
    snapshotCrmCruce([
        ventaCrmCruce(1, 'nueva@x.com'),
        ventaCrmCruce(2, 'vieja1@x.com', ['migrada_bitrix' => true]),
        ventaCrmCruce(3, 'vieja2@x.com', ['migrada_bitrix' => true]),
    ]);
    PagosCliente::create(['id' => 'cx', 'email_hash' => IdentityHash::email('otro@x.com'), 'synced_at' => now()]);
    PagosVenta::create(['id' => 'px', 'status' => 'paid', 'amount' => 1, 'currency' => 'COP', 'customer_id' => 'cx', 'paid_at' => '2026-10-11 09:00:00', 'synced_at' => now()]);

    $c = Livewire::test(CrucePagos::class)->assertSet('origen', 'nuevas');

    expect($c->instance()->cruce['resumen']['ganadas'])->toBe(1)
        ->and($c->instance()->comparativo['nuevas']['ganadas'])->toBe(1)
        ->and($c->instance()->comparativo['migradas']['ganadas'])->toBe(2);

    $c->set('origen', 'migradas');
    expect($c->instance()->cruce['resumen']['ganadas'])->toBe(2);

    $c->set('origen', 'todas');
    expect($c->instance()->cruce['resumen']['ganadas'])->toBe(3);

    $c->set('origen', 'invalido')->assertSet('origen', 'nuevas');
});
