<?php

use App\Services\DataSources\CrmAcoficumService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.crm_acoficum.base_url' => 'https://fake-krayin.test',
        'services.crm_acoficum.token' => 'testtoken',
        'services.crm_acoficum.currency' => 'COP',
    ]);
});

it('extracts and normalizes crm_acoficum data into the common schema', function () {
    Http::fake([
        '*api/reports/leads*' => Http::response([
            'data' => [
                [
                    'id' => 100,
                    'title' => 'Deal 1',
                    'value' => 500000,
                    'closed_at' => '2026-01-15T00:00:00+00:00',
                    'created_at' => '2026-01-01T00:00:00+00:00',
                    'source' => 'Página Web',
                    'stage_code' => 'won',
                    'owner' => ['id' => 1, 'name' => 'Daniel Arroyo', 'email' => 'daniel@acoficum.test'],
                    'products' => [
                        ['name' => 'Membresía', 'quantity' => 1, 'price' => 500000, 'total' => 500000],
                    ],
                ],
            ],
            'meta' => ['current_page' => 1, 'last_page' => 1],
        ]),
    ]);

    $service = new CrmAcoficumService;

    expect($service->sourceName())->toBe('crm_acoficum');
    expect($service->validateConfig())->toBeTrue();

    $result = $service->extract('2026-01-01', '2026-01-31');

    expect($result['source'])->toBe('crm_acoficum');
    expect($result['status'])->toBe('ok');
    expect($result['error_message'])->toBeNull();
    expect($result['data']['vendedores'][0])->toBe(['id' => 1, 'nombre' => 'Daniel Arroyo', 'activo' => true]);
    expect($result['data']['negociaciones_ganadas'][0]['valor'])->toBe(500000.0);
    expect($result['data']['negociaciones_ganadas'][0]['moneda'])->toBe('COP');
    expect($result['data']['negociaciones_ganadas'][0]['fecha_creacion'])->toBe('2026-01-01');
    expect($result['data']['negociaciones_ganadas'][0]['fecha_cierre'])->toBe('2026-01-15');
    expect($result['data']['negociaciones_ganadas'][0]['fecha_venta'])->toBeNull();
    expect($result['data']['negociaciones_ganadas'][0]['origen_id'])->toBe('Página Web');
    expect($result['data']['productos_vendidos'][0]['producto'])->toBe('Deal 1');
    expect($result['data']['productos_vendidos'][0]['cantidad'])->toBe(1.0);
    expect($result['data']['origenes'][0])->toBe(['id' => 'Página Web', 'nombre' => 'Página Web']);

    Http::assertSent(fn ($request) => $request['stage_code'] === 'won'
        && $request['date_field'] === 'closed_at'
        && $request->hasHeader('Authorization', 'Bearer testtoken'));
});

it('always uses the lead title as the product, ignoring the products tab entirely', function () {
    Http::fake([
        '*api/reports/leads*' => Http::response([
            'data' => [
                [
                    'id' => 3459,
                    'title' => 'Certificación Oficial de Cumplimiento - ACOFICUM',
                    'value' => 2495430,
                    'closed_at' => '2026-09-23T00:00:00+00:00',
                    'created_at' => '2026-09-01T00:00:00+00:00',
                    'source' => 'Whatsapp',
                    'stage_code' => 'won',
                    'owner' => ['id' => 2, 'name' => 'Daniel Arroyo'],
                    'products' => [],
                ],
                [
                    'id' => 3460,
                    'title' => 'Membresía Premium - Año',
                    'value' => 1000000,
                    'closed_at' => '2026-09-23T00:00:00+00:00',
                    'created_at' => '2026-09-01T00:00:00+00:00',
                    'source' => 'Web',
                    'stage_code' => 'won',
                    'owner' => ['id' => 2, 'name' => 'Daniel Arroyo'],
                    // Aunque traiga `products` con cantidad 2, se ignora: el
                    // título manda, y cada negociación ganada cuenta como 1.
                    'products' => [
                        ['name' => 'Membresía Premium - Año', 'quantity' => 2, 'price' => 1200000],
                    ],
                ],
            ],
            'meta' => ['current_page' => 1, 'last_page' => 1],
        ]),
    ]);

    $result = (new CrmAcoficumService)->extract('2026-09-01', '2026-09-30');

    expect($result['data']['productos_vendidos'])->toHaveCount(2);
    expect($result['data']['productos_vendidos'][0])->toBe([
        'deal_id' => 3459,
        'producto' => 'Certificación Oficial de Cumplimiento - ACOFICUM',
        'precio' => 2495430.0,
        'cantidad' => 1.0,
    ]);
    expect($result['data']['productos_vendidos'][1])->toBe([
        'deal_id' => 3460,
        'producto' => 'Membresía Premium - Año',
        'precio' => 1000000.0,
        'cantidad' => 1.0,
    ]);
});

it('extracts fecha_venta from custom_fields, separate from closed_at', function () {
    Http::fake([
        '*api/reports/leads*' => Http::response([
            'data' => [
                [
                    'id' => 100,
                    'title' => 'Deal 1',
                    'value' => 500000,
                    'closed_at' => '2026-01-15T00:00:00+00:00',
                    'created_at' => '2026-01-01T00:00:00+00:00',
                    'source' => 'Página Web',
                    'stage_code' => 'won',
                    'owner' => ['id' => 1, 'name' => 'Daniel Arroyo'],
                    'products' => [],
                    'custom_fields' => ['fecha_venta' => '2026-09-03'],
                ],
            ],
            'meta' => ['current_page' => 1, 'last_page' => 1],
        ]),
    ]);

    $result = (new CrmAcoficumService)->extract('2026-01-01', '2026-01-31');

    expect($result['data']['negociaciones_ganadas'][0]['fecha_venta'])->toBe('2026-09-03');
    expect($result['data']['negociaciones_ganadas'][0]['fecha_cierre'])->toBe('2026-01-15');
});

it('pages through the reporting API until the last page is exhausted', function () {
    Http::fake([
        'https://fake-krayin.test/api/reports/leads?*page=1*' => Http::response([
            'data' => [['id' => 1, 'title' => 'Deal 1', 'value' => 100, 'owner' => ['id' => 1, 'name' => 'A'], 'source' => 'WEB', 'products' => []]],
            'meta' => ['current_page' => 1, 'last_page' => 2],
        ]),
        'https://fake-krayin.test/api/reports/leads?*page=2*' => Http::response([
            'data' => [['id' => 2, 'title' => 'Deal 2', 'value' => 200, 'owner' => ['id' => 1, 'name' => 'A'], 'source' => 'WEB', 'products' => []]],
            'meta' => ['current_page' => 2, 'last_page' => 2],
        ]),
    ]);

    $result = (new CrmAcoficumService)->extract('2026-01-01', '2026-01-31');

    expect($result['data']['negociaciones_ganadas'])->toHaveCount(2);
});

it('returns a controlled error status when the network call fails', function () {
    Http::fake([
        '*api/reports/leads*' => Http::response([], 500),
    ]);

    $result = (new CrmAcoficumService)->extract('2026-01-01', '2026-01-31');

    expect($result['status'])->toBe('error');
    expect($result['error_message'])->not->toBeNull();
    expect($result['data'])->toBe([]);
});

it('reports invalid config without making any request', function () {
    config(['services.crm_acoficum.token' => null]);

    $service = new CrmAcoficumService;

    expect($service->validateConfig())->toBeFalse();

    $result = $service->extract('2026-01-01', '2026-01-31');
    expect($result['status'])->toBe('error');
});
