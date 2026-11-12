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
    expect($result['data']['productos_vendidos'][0]['producto'])->toBe('Membresía');
    expect($result['data']['productos_vendidos'][0]['cantidad'])->toBe(1.0);
    expect($result['data']['origenes'][0])->toBe(['id' => 'Página Web', 'nombre' => 'Página Web']);

    Http::assertSent(fn ($request) => ($request['stage_code'] ?? null) === 'won'
        && ($request['date_field'] ?? null) === 'closed_at'
        && $request->hasHeader('Authorization', 'Bearer testtoken'));
});

it('uses the products tab and falls back to the lead title when a lead has none', function () {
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
                    // Con `products` diligenciado, manda la pestaña Productos.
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
        'precio' => 1200000.0,
        'cantidad' => 2.0,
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

it('stores a slim funnel of all leads in any stage, without personal data', function () {
    Http::fake(function ($request) {
        $won = ($request['stage_code'] ?? null) === 'won';

        return Http::response([
            'data' => $won
                ? [['id' => 1, 'title' => 'Won', 'value' => 100, 'owner' => ['id' => 1, 'name' => 'Daniel Arroyo'], 'source' => 'WEB', 'products' => []]]
                : [
                    ['id' => 1, 'value' => 100, 'owner' => ['id' => 1, 'name' => 'Daniel Arroyo'], 'stage_code' => 'won', 'stage' => 'CERRADO GANADO', 'source' => 'WEB', 'created_at' => '2026-01-01T00:00:00+00:00', 'updated_at' => '2026-02-01T10:00:00+00:00', 'contact' => ['emails' => ['x@y.z']]],
                    ['id' => 2, 'value' => 0, 'owner' => ['id' => 2, 'name' => 'Mariana Marquez'], 'stage_code' => 'en-gestion', 'stage' => 'EN GESTIÓN', 'source' => null, 'created_at' => '2026-01-03T00:00:00+00:00'],
                ],
            'meta' => ['current_page' => 1, 'last_page' => 1],
        ]);
    });

    $result = (new CrmAcoficumService)->extract('2026-01-01', '2026-01-31');

    expect($result['status'])->toBe('ok');
    expect($result['data']['leads'])->toHaveCount(2);
    expect($result['data']['leads'][1])->toMatchArray(['id' => 2, 'vendedor_id' => 2, 'etapa_codigo' => 'en-gestion', 'fecha_creacion' => '2026-01-03']);
    expect(json_encode($result['data']['leads']))->not->toContain('x@y.z');
    // Un vendedor sin ventas ganadas igual aparece (viene del embudo completo).
    expect(collect($result['data']['vendedores'])->pluck('nombre')->all())->toContain('Mariana Marquez');
});

it('keeps won deals and flags the snapshot as partial when the full funnel fails', function () {
    Http::fake(function ($request) {
        if (($request['stage_code'] ?? null) === 'won') {
            return Http::response([
                'data' => [['id' => 1, 'title' => 'Won', 'value' => 100, 'owner' => ['id' => 1, 'name' => 'A'], 'source' => 'WEB', 'products' => []]],
                'meta' => ['current_page' => 1, 'last_page' => 1],
            ]);
        }

        return Http::response([], 500);
    });

    $result = (new CrmAcoficumService)->extract('2026-01-01', '2026-01-31');

    expect($result['status'])->toBe('partial');
    expect($result['error_message'])->not->toBeNull();
    expect($result['data']['negociaciones_ganadas'])->toHaveCount(1);
    expect($result['data'])->not->toHaveKey('leads');
});

it('reports invalid config without making any request', function () {
    config(['services.crm_acoficum.token' => null]);

    $service = new CrmAcoficumService;

    expect($service->validateConfig())->toBeFalse();

    $result = $service->extract('2026-01-01', '2026-01-31');
    expect($result['status'])->toBe('error');
});

it('guarda correo y teléfono solo como huellas y deja el cliente identificable en las ganadas', function () {
    Http::fake(function ($request) {
        $won = ($request['stage_code'] ?? null) === 'won';

        return Http::response([
            'data' => $won ? [[
                'id' => 1, 'title' => 'Won', 'value' => 100, 'owner' => ['id' => 1, 'name' => 'A'], 'source' => 'WEB', 'products' => [],
                'custom_fields' => ['ref_epayco' => ' 393-391.387 ', 'bitrix_deal_id' => '4521'],
                'contact' => [
                    'id' => 9, 'name' => 'Cliente Demo',
                    'emails' => [['label' => 'work', 'value' => 'Cliente@Demo.com']],
                    'phones' => [['label' => 'work', 'value' => '+57 300 123 4567']],
                    'document_number' => '52.267.667',
                    'organization' => ['id' => 3, 'name' => 'Empresa Demo'],
                ],
            ], [
                'id' => 2, 'title' => 'Nueva', 'value' => 50, 'owner' => ['id' => 1, 'name' => 'A'], 'source' => 'WEB', 'products' => [], 'custom_fields' => [],
            ]] : [],
            'meta' => ['current_page' => 1, 'last_page' => 1],
        ]);
    });

    $result = (new CrmAcoficumService)->extract('2026-01-01', '2026-01-31');
    [$migrada, $nueva] = $result['data']['negociaciones_ganadas'];

    expect($migrada['contacto']['emails'])->toBe([\App\Support\IdentityHash::email('cliente@demo.com')])
        ->and($migrada['contacto']['telefonos'])->toBe([\App\Support\IdentityHash::phone('3001234567')])
        ->and($migrada['contacto']['documentos'])->toBe([\App\Support\IdentityHash::document('52267667')])
        ->and($migrada['cliente'])->toBe(['nombre' => 'Cliente Demo', 'documento' => '52.267.667', 'empresa' => 'Empresa Demo'])
        ->and($migrada['ref_epayco'])->toBe('393391387')
        ->and($migrada['migrada_bitrix'])->toBeTrue()
        ->and($nueva['ref_epayco'])->toBeNull()
        ->and($nueva['migrada_bitrix'])->toBeFalse();

    // El correo y el teléfono nunca quedan en claro en el snapshot.
    $json = json_encode($result['data']);
    expect($json)->not->toContain('demo.com')->not->toContain('3001234567');
});
