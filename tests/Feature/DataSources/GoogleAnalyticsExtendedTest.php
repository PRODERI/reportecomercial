<?php

use App\Services\DataSources\GoogleAnalyticsService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.ga4.property_id' => '436031292',
        'services.ga4.service_account_path' => 'tests/Fixtures/ga4-service-account.json',
    ]);
});

/**
 * Respuesta de runReport con las cabeceras que pide el request y las filas dadas
 * (cada fila: valores de dimensiones seguidos de valores de métricas).
 */
function respuestaGa4($request, array $filas, ?int $rowCount = null)
{
    $dims = collect($request['dimensions'])->pluck('name')->all();
    $metricas = collect($request['metrics'])->pluck('name')->all();

    return Http::response(array_filter([
        'dimensionHeaders' => collect($dims)->map(fn ($d) => ['name' => $d])->all(),
        'metricHeaders' => collect($metricas)->map(fn ($m) => ['name' => $m])->all(),
        'rowCount' => $rowCount,
        'rows' => collect($filas)->map(function ($f) use ($dims, $metricas) {
            $valores = array_map(fn ($v) => ['value' => (string) $v], $f);

            return [
                'dimensionValues' => array_slice($valores, 0, count($dims)),
                'metricValues' => array_pad(array_slice($valores, count($dims)), count($metricas), ['value' => '0']),
            ];
        })->all(),
    ], fn ($v) => $v !== null));
}

it('paginates runReport with offset until rowCount is covered instead of truncating at one page', function () {
    $servicio = new class extends GoogleAnalyticsService
    {
        protected function pageSize(): int
        {
            return 2;
        }
    };

    Http::fake([
        'https://fake-oauth.test/token' => Http::response(['access_token' => 'fake-token']),
        'https://analyticsdata.googleapis.com/*' => fn ($request) => respuestaGa4($request, match ($request['offset']) {
            0 => [['20260801', 1], ['20260802', 1]],
            2 => [['20260803', 1], ['20260804', 1]],
            default => [['20260805', 1]],
        }, 5),
    ]);

    $filas = $servicio->extract('2026-08-01', '2026-08-05')['data']['por_dia'];

    expect(collect($filas)->pluck('date')->all())->toBe(['20260801', '20260802', '20260803', '20260804', '20260805']);
});

it('adds source/campaign, key events, device and user type reports, keeping only events with key events', function () {
    Http::fake([
        'https://fake-oauth.test/token' => Http::response(['access_token' => 'fake-token']),
        'https://analyticsdata.googleapis.com/*' => function ($request) {
            $dims = collect($request['dimensions'])->pluck('name')->all();

            return respuestaGa4($request, match (true) {
                in_array('eventName', $dims) => [['20260801', 'form_submit', 4], ['20260801', 'page_view', 0]],
                in_array('sessionCampaignName', $dims) => [['20260801', 'facebook / cpc', 'Congreso', 10]],
                in_array('deviceCategory', $dims) => [['20260801', 'mobile', 10]],
                in_array('newVsReturning', $dims) => [['20260801', 'new', 10]],
                default => [['20260801', 10]],
            });
        },
    ]);

    $data = (new GoogleAnalyticsService)->extract('2026-08-01', '2026-08-01')['data'];

    expect($data['por_fuente'][0])->toMatchArray(['sessionSourceMedium' => 'facebook / cpc', 'sessionCampaignName' => 'Congreso', 'sessions' => 10.0])
        ->and($data['por_evento_clave'])->toHaveCount(1)
        ->and($data['por_evento_clave'][0])->toMatchArray(['eventName' => 'form_submit', 'keyEvents' => 4.0])
        ->and($data['por_dispositivo'][0]['deviceCategory'])->toBe('mobile')
        ->and($data['por_tipo_usuario'][0]['newVsReturning'])->toBe('new');
});

it('falls back to the original metrics when the extended ones are rejected', function () {
    Http::fake([
        'https://fake-oauth.test/token' => Http::response(['access_token' => 'fake-token']),
        'https://analyticsdata.googleapis.com/*' => function ($request) {
            if (in_array('userEngagementDuration', collect($request['metrics'])->pluck('name')->all())) {
                return Http::response(['error' => ['message' => 'Incompatible dimensions/metrics']], 400);
            }

            return respuestaGa4($request, [['20260801', 'x', 3, 3]]);
        },
    ]);

    $result = (new GoogleAnalyticsService)->extract('2026-08-01', '2026-08-01');

    expect($result['status'])->toBe('ok')
        ->and($result['data']['por_pagina'][0])->toHaveKeys(['screenPageViews', 'totalUsers'])
        ->and($result['data']['por_pagina'][0])->not->toHaveKey('userEngagementDuration')
        ->and($result['data']['por_canal'][0])->toHaveKeys(['sessions', 'keyEvents']);
});

it('drops only the incompatible metric and records why in the snapshot avisos', function () {
    Http::fake([
        'https://fake-oauth.test/token' => Http::response(['access_token' => 'fake-token']),
        'https://analyticsdata.googleapis.com/*' => function ($request) {
            // Simula a Google rechazando `entrances` con pagePath; todo lo demás es válido.
            if (in_array('entrances', collect($request['metrics'])->pluck('name')->all())) {
                return Http::response(['error' => ['message' => 'Field entrances is incompatible with pagePath']], 400);
            }

            return respuestaGa4($request, [['20260801', '/inicio', 10, 10, 5, 2, 7]]);
        },
    ]);

    $data = (new GoogleAnalyticsService)->extract('2026-08-01', '2026-08-01')['data'];

    // Conserva duración y eventos clave (el juego sin `entrances`), en vez de caer al reporte mínimo.
    expect(array_keys($data['por_pagina'][0]))->toContain('userEngagementDuration', 'keyEvents')
        ->and($data['por_pagina'][0])->not->toHaveKey('entrances')
        ->and($data['avisos']['por_pagina'])->toContain('entrances')
        ->and($data['avisos'])->not->toHaveKey('por_canal');
});

it('records the reason when a complementary report fails', function () {
    Http::fake([
        'https://fake-oauth.test/token' => Http::response(['access_token' => 'fake-token']),
        'https://analyticsdata.googleapis.com/*' => function ($request) {
            if (in_array('eventName', collect($request['dimensions'])->pluck('name')->all())) {
                return Http::response(['error' => ['message' => 'Quota exhausted']], 429);
            }

            return respuestaGa4($request, []);
        },
    ]);

    $data = (new GoogleAnalyticsService)->extract('2026-08-01', '2026-08-01')['data'];

    expect($data['por_evento_clave'])->toBe([])
        ->and($data['avisos']['por_evento_clave'])->not->toBeEmpty();
});

it('keeps the source ok and leaves a complementary report empty when only that report fails', function () {
    Http::fake([
        'https://fake-oauth.test/token' => Http::response(['access_token' => 'fake-token']),
        'https://analyticsdata.googleapis.com/*' => function ($request) {
            if (in_array('deviceCategory', collect($request['dimensions'])->pluck('name')->all())) {
                return Http::response(['error' => ['message' => 'boom']], 500);
            }

            return respuestaGa4($request, []);
        },
    ]);

    $result = (new GoogleAnalyticsService)->extract('2026-08-01', '2026-08-01');

    expect($result['status'])->toBe('ok')
        ->and($result['data']['por_dispositivo'])->toBe([]);
});
