<?php

use App\Services\DataSources\GoogleAnalyticsService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.ga4.property_id' => '436031292',
        'services.ga4.service_account_path' => 'tests/Fixtures/ga4-service-account.json',
    ]);
});

it('extracts and normalizes ga4 data into the common schema', function () {
    Http::fake([
        'https://fake-oauth.test/token' => Http::response(['access_token' => 'fake-token', 'expires_in' => 3600]),
        'https://analyticsdata.googleapis.com/*' => Http::response([
            'dimensionHeaders' => [],
            'metricHeaders' => [
                ['name' => 'sessions'],
                ['name' => 'activeUsers'],
                ['name' => 'conversions'],
                ['name' => 'totalRevenue'],
            ],
            'rows' => [
                ['dimensionValues' => [], 'metricValues' => [
                    ['value' => '100'], ['value' => '80'], ['value' => '5'], ['value' => '1000'],
                ]],
            ],
        ]),
    ]);

    $service = new GoogleAnalyticsService;

    expect($service->sourceName())->toBe('ga4');
    expect($service->validateConfig())->toBeTrue();

    $result = $service->extract('2026-01-01', '2026-01-31');

    expect($result['source'])->toBe('ga4');
    expect($result['status'])->toBe('ok');
    expect($result['error_message'])->toBeNull();
    expect($result['data']['resumen']['sessions'])->toBe(100.0);
    expect($result['data'])->toHaveKeys(['resumen', 'por_canal', 'por_origen', 'por_dia', 'por_pagina']);
});

it('returns a controlled error status when the network call fails', function () {
    Http::fake([
        'https://fake-oauth.test/token' => Http::response(['error' => 'invalid_grant'], 400),
    ]);

    $service = new GoogleAnalyticsService;
    $result = $service->extract('2026-01-01', '2026-01-31');

    expect($result['status'])->toBe('error');
    expect($result['error_message'])->not->toBeNull();
    expect($result['data'])->toBe([]);
});

it('reports invalid config when the service account path is missing', function () {
    config(['services.ga4.service_account_path' => 'tests/Fixtures/does-not-exist.json']);

    $service = new GoogleAnalyticsService;

    expect($service->validateConfig())->toBeFalse();

    $result = $service->extract('2026-01-01', '2026-01-31');
    expect($result['status'])->toBe('error');
});
