<?php

use App\Services\DataSources\Bitrix24Service;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.bitrix24.webhook_url' => 'https://fake-bitrix.test/rest/1/testtoken/',
        'services.bitrix24.category_id' => 13,
        'services.bitrix24.won_stage_id' => 'C13:WON',
    ]);
});

it('extracts and normalizes bitrix24 data into the common schema', function () {
    Http::fake([
        '*user.get*' => Http::response(['result' => [
            ['ID' => '1', 'NAME' => 'Daniel', 'LAST_NAME' => 'Arroyo', 'ACTIVE' => true],
        ]]),
        // DATE_CREATE/CLOSEDATE con formato real de Bitrix24 (ISO8601 + zona
        // horaria), para verificar que se normalizan a "YYYY-MM-DD".
        '*crm.deal.list*' => Http::response(['result' => [
            ['ID' => '100', 'TITLE' => 'Deal 1', 'ASSIGNED_BY_ID' => '1', 'OPPORTUNITY' => '500000', 'CURRENCY_ID' => 'COP', 'DATE_CREATE' => '2026-01-01T03:00:00+03:00', 'CLOSEDATE' => '2026-01-15T14:30:00+03:00', 'SOURCE_ID' => 'WEB'],
        ], 'next' => null]),
        '*batch.json*' => Http::response(['result' => ['result' => [
            'deal_100' => [
                ['PRODUCT_NAME' => 'Membresía', 'PRICE' => '500000', 'QUANTITY' => '1'],
            ],
        ]]]),
        '*crm.status.list*' => Http::response(['result' => [
            ['STATUS_ID' => 'WEB', 'NAME' => 'Página Web'],
        ]]),
    ]);

    $service = new Bitrix24Service;

    expect($service->sourceName())->toBe('bitrix24');
    expect($service->validateConfig())->toBeTrue();

    $result = $service->extract('2026-01-01', '2026-01-31');

    expect($result['source'])->toBe('bitrix24');
    expect($result['status'])->toBe('ok');
    expect($result['error_message'])->toBeNull();
    expect($result['data']['vendedores'][0]['nombre'])->toBe('Daniel Arroyo');
    expect($result['data']['negociaciones_ganadas'][0]['valor'])->toBe(500000.0);
    // DATE_CREATE es un timestamp real: "2026-01-01T03:00:00+03:00" (00:00
    // UTC) es 19:00 del día ANTERIOR en America/Bogota (UTC-05:00) —
    // demuestra la conversión de zona horaria, no un simple recorte del string.
    expect($result['data']['negociaciones_ganadas'][0]['fecha_creacion'])->toBe('2025-12-31');
    // CLOSEDATE, en cambio, es solo fecha (ver test de abajo) — se toma tal
    // cual, sin conversión de zona horaria.
    expect($result['data']['negociaciones_ganadas'][0]['fecha_cierre'])->toBe('2026-01-15');
    expect($result['data']['productos_vendidos'][0]['producto'])->toBe('Membresía');
    expect($result['data']['origenes'][0]['nombre'])->toBe('Página Web');
});

it('converts DATE_CREATE (a real timestamp) from the portal server timezone to America/Bogota, shifting the calendar day when needed', function () {
    Http::fake([
        '*user.get*' => Http::response(['result' => []]),
        // 23:00 en +03:00 (zona del servidor del portal) es 15:00 del MISMO
        // día en America/Bogota (UTC-05:00, 8h de diferencia) — no cruza
        // medianoche en este caso; el siguiente test cubre un caso que sí cruza.
        '*crm.deal.list*' => Http::response(['result' => [
            ['ID' => '200', 'TITLE' => 'Deal 2', 'ASSIGNED_BY_ID' => '1', 'OPPORTUNITY' => '100', 'CURRENCY_ID' => 'COP', 'DATE_CREATE' => '2026-01-10T23:00:00+03:00', 'CLOSEDATE' => '2026-01-15T03:00:00+03:00', 'SOURCE_ID' => 'WEB'],
        ], 'next' => null]),
        '*batch.json*' => Http::response(['result' => ['result' => []]]),
        '*crm.status.list*' => Http::response(['result' => []]),
    ]);

    $result = (new Bitrix24Service)->extract('2026-01-01', '2026-01-31');

    expect($result['data']['negociaciones_ganadas'][0]['fecha_creacion'])->toBe('2026-01-10');
});

it('never converts CLOSEDATE timezone — it is a date-only field always serialized by Bitrix24 as "03:00:00+03:00" (midnight UTC), and converting it would shift every single close date back one day', function () {
    Http::fake([
        '*user.get*' => Http::response(['result' => []]),
        // Confirmado en vivo contra la cuenta real: TODAS las negociaciones
        // ganadas devuelven CLOSEDATE con exactamente esta hora, sin importar
        // el día. Si se convirtiera a America/Bogota (medianoche UTC → 19:00
        // del día anterior en UTC-05:00), un cierre real de lunes aparecería
        // como domingo en el dashboard — el bug que reportó el usuario.
        '*crm.deal.list*' => Http::response(['result' => [
            ['ID' => '300', 'ASSIGNED_BY_ID' => '1', 'OPPORTUNITY' => '100', 'DATE_CREATE' => '2026-08-10T03:00:00+03:00', 'CLOSEDATE' => '2026-08-10T03:00:00+03:00', 'SOURCE_ID' => 'WEB'],
        ], 'next' => null]),
        '*batch.json*' => Http::response(['result' => ['result' => []]]),
        '*crm.status.list*' => Http::response(['result' => []]),
    ]);

    $result = (new Bitrix24Service)->extract('2026-01-01', '2026-12-31');

    expect($result['data']['negociaciones_ganadas'][0]['fecha_cierre'])->toBe('2026-08-10');
});

it('returns a controlled error status when the network call fails', function () {
    Http::fake([
        '*user.get*' => Http::response([], 500),
    ]);

    $service = new Bitrix24Service;
    $result = $service->extract('2026-01-01', '2026-01-31');

    expect($result['status'])->toBe('error');
    expect($result['error_message'])->not->toBeNull();
    expect($result['data'])->toBe([]);
});

it('reports invalid config without making any request', function () {
    config(['services.bitrix24.webhook_url' => null]);

    $service = new Bitrix24Service;

    expect($service->validateConfig())->toBeFalse();

    $result = $service->extract('2026-01-01', '2026-01-31');
    expect($result['status'])->toBe('error');
});
