<?php

use App\Models\PagosCliente;
use App\Models\PagosProducto;
use App\Models\PagosVenta;
use App\Services\DataSources\PagosAcoficumService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function ventaApi(string $id, string $status = 'paid', int $amount = 238000): array
{
    return [
        'id' => $id, 'reference' => 'ref-'.$id, 'status' => $status, 'amount' => $amount, 'currency' => 'COP',
        'payment_method' => 'card', 'paid_at' => '2026-11-11T17:14:33-05:00',
        'created_at' => '2026-11-11T17:14:33-05:00', 'updated_at' => '2026-11-11T17:14:33-05:00',
        'product' => ['id' => 'p1', 'name' => 'Congreso', 'type' => 'one_time'],
        'plan' => ['id' => 'pl1', 'name' => 'Congreso', 'price' => 238000, 'interval' => 'yearly', 'interval_count' => 1],
        'subscription' => ['id' => 's1', 'status' => 'active', 'users_quantity' => 1, 'discount_amount' => 0, 'coupon_code' => null],
        'customer' => ['id' => 'c1', 'company_id' => 'co1', 'person_type' => 'natural', 'country' => 'Colombia', 'city' => 'Bogotá', 'economic_sector' => 'Servicios'],
        'invoice' => ['number' => 'CP-1', 'status' => 'paid', 'dian_status' => 'pending', 'subtotal' => 200000, 'tax' => 38000, 'discount' => 0, 'total' => 238000, 'issue_date' => '2026-11-11'],
    ];
}

function fakePortal(array $ventas): void
{
    Http::swap(new Factory);
    Http::fake([
        'pagos.test/api/v1/analytics/sales*' => Http::response(['data' => $ventas, 'meta' => ['last_page' => 1]]),
        'pagos.test/api/v1/analytics/products*' => Http::response(['data' => [
            ['id' => 'p1', 'name' => 'Congreso', 'type' => 'one_time', 'active' => true, 'updated_at' => '2026-11-01T10:00:00-05:00', 'deleted_at' => null],
        ]]),
        'pagos.test/api/v1/analytics/users*' => Http::response(['data' => [
            ['id' => 'c1', 'status' => 'active', 'document_type' => 'CC', 'email_verified' => true, 'company' => ['id' => 'co1', 'country' => 'Colombia']],
        ]]),
    ]);
}

beforeEach(function () {
    config([
        'services.pagos_acoficum.base_url' => 'https://pagos.test',
        'services.pagos_acoficum.token' => 'tok-secreto-1234',
    ]);
});

it('falla con mensaje claro si falta la configuración', function () {
    config(['services.pagos_acoficum.token' => null]);

    $result = app(PagosAcoficumService::class)->extract('2026-10-01', '2026-10-31');

    expect($result['status'])->toBe('error')->and($result['source'])->toBe('pagos_acoficum');
});

it('la primera corrida es completa, guarda las tres tablas y manda el token', function () {
    fakePortal([ventaApi('v1'), ventaApi('v2', 'failed')]);

    $result = app(PagosAcoficumService::class)->extract('2026-10-01', '2026-10-31');

    expect($result['status'])->toBe('ok')
        ->and($result['data']['ventas'])->toBe(['filas' => 2, 'completa' => true])
        ->and(PagosVenta::count())->toBe(2)
        ->and(PagosVenta::pagadas()->count())->toBe(1)
        ->and(PagosVenta::find('v1')->product_name)->toBe('Congreso')
        ->and(PagosProducto::count())->toBe(1)
        ->and(PagosCliente::find('c1')->country)->toBe('Colombia');

    Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer tok-secreto-1234')
        && $r->hasHeader('Accept', 'application/json')
        && ! isset($r['include_pii']));
});

it('la segunda corrida es incremental: usa updated_since y hace upsert por id', function () {
    fakePortal([ventaApi('v1', 'pending')]);
    app(PagosAcoficumService::class)->extract('2026-10-01', '2026-10-31');

    expect(DB::table('pagos_sync_states')->where('resource', 'ventas')->value('cursor_at'))->not->toBeNull();

    fakePortal([ventaApi('v1', 'paid'), ventaApi('v3')]);
    $result = app(PagosAcoficumService::class)->extract('2026-10-01', '2026-10-31');

    expect($result['data']['ventas'])->toBe(['filas' => 2, 'completa' => false])
        ->and(PagosVenta::count())->toBe(2)
        ->and(PagosVenta::find('v1')->status)->toBe('paid');

    Http::assertSent(fn ($r) => str_contains($r->url(), '/sales?')
        && isset($r['updated_since'])
        && $r['sort'] === 'updated_at'
        && $r['direction'] === 'asc');
});

it('la recarga completa elimina lo que ya no existe en el portal', function () {
    fakePortal([ventaApi('v1'), ventaApi('v2')]);
    app(PagosAcoficumService::class)->extract('2026-10-01', '2026-10-31');

    $this->travel(2)->minutes();
    fakePortal([ventaApi('v1')]);
    app(PagosAcoficumService::class)->extract('2026-10-01', '2026-10-31', full: true);

    expect(PagosVenta::pluck('id')->all())->toBe(['v1']);
});

it('si un recurso falla queda partial, su corte no avanza y no se filtra el token', function () {
    Http::fake([
        'pagos.test/api/v1/analytics/users*' => Http::response('error', 500),
        'pagos.test/api/v1/analytics/sales*' => Http::response(['data' => [ventaApi('v1')], 'meta' => ['last_page' => 1]]),
        'pagos.test/api/v1/analytics/products*' => Http::response(['data' => []]),
    ]);

    $result = app(PagosAcoficumService::class)->extract('2026-10-01', '2026-10-31');

    expect($result['status'])->toBe('partial')
        ->and($result['data']['clientes'])->toBeNull()
        ->and($result['error_message'])->not->toContain('tok-secreto-1234')
        ->and(DB::table('pagos_sync_states')->where('resource', 'clientes')->exists())->toBeFalse()
        ->and(DB::table('pagos_sync_states')->where('resource', 'ventas')->exists())->toBeTrue();
});
