<?php

use App\Models\PagosCliente;
use App\Models\PagosVenta;
use App\Support\IdentityHash;
use App\Support\PagosCrmCruce;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function clientePortal(string $id, ?string $email = null, ?string $tel = null): void
{
    PagosCliente::create(['id' => $id, 'email_hash' => IdentityHash::email($email), 'telefono_hash' => IdentityHash::phone($tel), 'synced_at' => now()]);
}

function pagoPortal(string $id, string $cliente, array $over = []): void
{
    PagosVenta::create($over + [
        'id' => $id, 'status' => 'paid', 'amount' => 100000, 'currency' => 'COP', 'customer_id' => $cliente,
        'paid_at' => '2026-10-10 10:00:00', 'product_name' => 'Congreso', 'synced_at' => now(),
    ]);
}

function ganada(int $id, array $emails = [], array $telefonos = [], array $over = []): array
{
    return $over + [
        'id' => $id, 'titulo' => "Deal $id", 'vendedor_id' => 1, 'valor' => 100000.0, 'moneda' => 'COP',
        'fecha_venta' => '2026-10-10', 'fecha_cierre' => '2026-10-10',
        'contacto' => ['emails' => array_map(IdentityHash::email(...), $emails), 'telefonos' => array_map(IdentityHash::phone(...), $telefonos)],
    ];
}

it('normaliza correo, teléfono y documento para que coincidan entre sistemas', function () {
    expect(IdentityHash::email(' Ana@Correo.COM '))->toBe(IdentityHash::email('ana@correo.com'))
        ->and(IdentityHash::phone('+57 300 123 4567'))->toBe(IdentityHash::phone('3001234567'))
        ->and(IdentityHash::document('52.267.667-1'))->toBe(IdentityHash::document('522676671'))
        ->and(IdentityHash::email('no-es-correo'))->toBeNull()
        ->and(IdentityHash::email('ana@correo.com'))->not->toContain('ana');
});

it('clasifica cada venta del CRM según su contacto y lo cobrado', function () {
    clientePortal('c1', 'pagó@x.com');
    pagoPortal('p1', 'c1', ['amount' => 90000]);
    clientePortal('c2', 'nopagó@x.com');
    clientePortal('c3', null, '3001112222');
    pagoPortal('p3', 'c3');

    $r = (new PagosCrmCruce)->calcular([
        ganada(1, ['pagó@x.com']),
        ganada(2, ['nopagó@x.com']),
        ganada(3, ['otro@x.com']),
        ganada(4),
        ganada(5, [], ['+57 300 111 2222']),
    ], '2026-10-01', '2026-10-31');

    $estados = collect($r['leads'])->pluck('estado', 'id');
    expect($estados[1])->toBe('cobrada')
        ->and($estados[2])->toBe('sin_pago')
        ->and($estados[3])->toBe('no_registrado')
        ->and($estados[4])->toBe('sin_contacto')
        ->and($estados[5])->toBe('cobrada')
        ->and($r['resumen']['ganadas'])->toBe(5)
        ->and($r['resumen']['cobrado'])->toBe(190000.0);
});

it('lista los pagos aprobados que no corresponden a ninguna venta del CRM', function () {
    clientePortal('c1', 'a@x.com');
    pagoPortal('p1', 'c1');
    clientePortal('c9', 'directo@x.com');
    pagoPortal('p9', 'c9', ['amount' => 250000]);

    $r = (new PagosCrmCruce)->calcular([ganada(1, ['a@x.com'])], '2026-10-01', '2026-10-31');

    expect($r['pagosSinCrm']['total'])->toBe(1)
        ->and($r['pagosSinCrm']['filas'][0]['id'])->toBe('p9')
        ->and($r['pagosSinCrm']['montos'])->toBe(['COP' => 250000.0]);
});

it('no mezcla monedas: un pago en otra moneda no cuenta como cobro de la venta', function () {
    clientePortal('c1', 'a@x.com');
    pagoPortal('p1', 'c1', ['currency' => 'USD', 'amount' => 25]);

    $r = (new PagosCrmCruce)->calcular([ganada(1, ['a@x.com'])], '2026-10-01', '2026-10-31');

    expect($r['leads'][0]['estado'])->toBe('sin_pago')->and($r['resumen']['cobrado'])->toBe(0.0);
});
