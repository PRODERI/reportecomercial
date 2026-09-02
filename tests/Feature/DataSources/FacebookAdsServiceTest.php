<?php

use App\Services\DataSources\FacebookAdsService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.facebook_ads.system_user_token' => 'fake-token',
        'services.facebook_ads.ad_account_id' => 'act_123456',
        'services.facebook_ads.page_id' => '999888777',
        'services.facebook_ads.api_version' => 'v21.0',
    ]);
});

it('extracts and normalizes facebook ads + organic page data into the common schema', function () {
    Http::fake([
        'https://graph.facebook.com/*/act_123456/insights*' => Http::response([
            'data' => [
                [
                    'campaign_name' => 'Campaña A',
                    'spend' => '150.50',
                    'impressions' => '10000',
                    'clicks' => '250',
                    'ctr' => '2.5',
                    'cpc' => '0.6',
                    'actions' => [['action_type' => 'lead', 'value' => '12']],
                ],
            ],
            'paging' => [],
        ]),
        'https://graph.facebook.com/*/999888777?*' => Http::response(['followers_count' => 632]),
        'https://graph.facebook.com/*/999888777/insights*' => Http::response([
            'data' => [
                [
                    'name' => 'page_fans',
                    'values' => [
                        ['value' => 613, 'end_time' => '2026-08-04T07:00:00+0000'],
                        ['value' => 632, 'end_time' => '2026-08-05T07:00:00+0000'],
                    ],
                ],
            ],
        ]),
    ]);

    $service = new FacebookAdsService;

    expect($service->sourceName())->toBe('facebook_ads');
    expect($service->validateConfig())->toBeTrue();

    $result = $service->extract('2026-08-04', '2026-08-05');

    expect($result['source'])->toBe('facebook_ads');
    expect($result['status'])->toBe('ok');
    expect($result['error_message'])->toBeNull();

    // Pauta (Marketing API)
    expect($result['data']['por_campana'][0]['campana'])->toBe('Campaña A');
    expect($result['data']['por_campana'][0]['conversiones'])->toBe(12.0);
    expect($result['data']['resumen']['gasto'])->toBe(150.5);

    // Orgánico (Page Insights API)
    expect($result['data']['pagina_organica']['seguidores_actuales'])->toBe(632);
    expect($result['data']['pagina_organica']['tendencia_seguidores'])->toHaveCount(2);
    expect($result['data']['pagina_organica']['crecimiento_pct'])->toBeFloat();
});

it('returns a controlled OAuth error message when the token is invalid', function () {
    Http::fake([
        'https://graph.facebook.com/*' => Http::response([
            'error' => ['message' => 'Error validating access token', 'type' => 'OAuthException', 'code' => 190],
        ], 401),
    ]);

    $service = new FacebookAdsService;
    $result = $service->extract('2026-01-01', '2026-01-31');

    expect($result['status'])->toBe('error');
    expect($result['error_message'])->toContain('token de Facebook Ads');
    expect($result['data'])->toBe([]);
});

it('reports invalid config without making any request', function () {
    config(['services.facebook_ads.page_id' => null]);

    $service = new FacebookAdsService;

    expect($service->validateConfig())->toBeFalse();

    $result = $service->extract('2026-01-01', '2026-01-31');
    expect($result['status'])->toBe('error');
});
