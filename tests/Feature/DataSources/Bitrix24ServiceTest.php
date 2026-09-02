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
        '*crm.deal.list*' => Http::response(['result' => [
            ['ID' => '100', 'TITLE' => 'Deal 1', 'ASSIGNED_BY_ID' => '1', 'OPPORTUNITY' => '500000', 'CURRENCY_ID' => 'COP', 'CLOSEDATE' => '2026-01-15', 'SOURCE_ID' => 'WEB'],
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
    expect($result['data']['productos_vendidos'][0]['producto'])->toBe('Membresía');
    expect($result['data']['origenes'][0]['nombre'])->toBe('Página Web');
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
