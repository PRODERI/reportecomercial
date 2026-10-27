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
                    'date_start' => '2026-08-04',
                    'campaign_name' => 'Campaña A',
                    'spend' => '150.50',
                    'impressions' => '10000',
                    'clicks' => '250',
                    'reach' => '8000',
                    'actions' => [['action_type' => 'lead', 'value' => '12']],
                ],
            ],
            'paging' => [],
        ]),
        'https://graph.facebook.com/*/act_123456/campaigns*' => Http::response(['data' => [['effective_status' => 'ACTIVE']]]),
        'https://graph.facebook.com/*/act_123456/adspixels*' => Http::response(['data' => []]),
        // La misma edge `{page_id}?fields=...` sirve tanto para
        // followers_count como para el intercambio por Page Access Token
        // (getPageAccessToken) — el fake devuelve ambos campos siempre.
        'https://graph.facebook.com/*/999888777?*' => Http::response(['followers_count' => 632, 'access_token' => 'fake-page-token']),
        'https://graph.facebook.com/*/999888777/insights*' => Http::response([
            'data' => [
                [
                    'name' => 'page_views_total',
                    'values' => [
                        ['value' => 10, 'end_time' => '2026-08-04T07:00:00+0000'],
                        ['value' => 20, 'end_time' => '2026-08-05T07:00:00+0000'],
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

    // Pauta (Marketing API) — una fila por día y campaña (time_increment=1),
    // necesario para que Facebook/Resumen y Facebook/Detalle puedan filtrar
    // por rango de fecha real.
    expect($result['data']['por_campana'][0]['fecha'])->toBe('2026-08-04');
    expect($result['data']['por_campana'][0]['campana'])->toBe('Campaña A');
    expect($result['data']['por_campana'][0]['conversiones'])->toBe(12.0);
    expect($result['data']['por_campana'][0]['alcance'])->toBe(8000);
    expect($result['data']['por_campana'][0]['gasto'])->toBe(150.5);
    // CTR/CPC ya no vienen crudos de Facebook: se derivan agrupando por
    // campaña en Livewire (clics/impresiones, gasto/clics), nunca
    // promediando los valores diarios de la API.
    expect($result['data']['por_campana'][0])->not->toHaveKeys(['ctr', 'cpc']);

    // Orgánico (Page Insights API) — ya no trae 'tendencia_seguidores' ni
    // 'crecimiento_pct' (Meta deprecó la métrica page_fans); el histórico
    // de seguidores se reconstruye en Facebook/Pagina.php a partir de los
    // propios DataSnapshot acumulados en cada refresh.
    expect($result['data']['pagina_organica']['seguidores_actuales'])->toBe(632);
    expect($result['data']['pagina_organica']['vistas_contenido_total'])->toBe(30);
    expect($result['data']['pagina_organica'])->not->toHaveKeys(['tendencia_seguidores', 'crecimiento_pct']);

    // Estado actual de la cuenta (no depende del rango), para Facebook/Detalle.
    expect($result['data']['campanas_activas'])->toBe(1);
});

it('returns a controlled OAuth error message when the token is genuinely expired (code 190)', function () {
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

it('surfaces the raw error message instead of a misleading "token expired" when the failure is unrelated (e.g. invalid metric, code 100)', function () {
    Http::fake([
        'https://graph.facebook.com/*/act_123456/insights*' => Http::response([
            'data' => [['date_start' => '2026-08-04', 'campaign_name' => 'A', 'spend' => '1']],
            'paging' => [],
        ]),
        'https://graph.facebook.com/*/999888777?*' => Http::response(['followers_count' => 100, 'access_token' => 'fake-page-token']),
        'https://graph.facebook.com/*/999888777/insights*' => Http::response([
            'error' => ['message' => '(#100) The value must be a valid insights metric', 'type' => 'OAuthException', 'code' => 100],
        ], 400),
    ]);

    $service = new FacebookAdsService;
    $result = $service->extract('2026-08-04', '2026-08-05');

    expect($result['status'])->toBe('error');
    expect($result['error_message'])->not->toContain('token de Facebook Ads');
    expect($result['error_message'])->toContain('valid insights metric');
});

it('extracts leads, custom conversions, attribution and bidding strategy for the ads-manager table', function () {
    Http::fake([
        'https://graph.facebook.com/*/act_123456/insights*' => Http::response([
            'data' => [[
                'date_start' => '2026-08-04',
                'campaign_id' => '11',
                'campaign_name' => 'Campaña A',
                'spend' => '100',
                'impressions' => '1000',
                'actions' => [
                    ['action_type' => 'lead', 'value' => '5'],
                    ['action_type' => 'offsite_conversion.custom.777', 'value' => '3'],
                ],
            ]],
            'paging' => [],
        ]),
        'https://graph.facebook.com/*/act_123456/customconversions*' => Http::response(['data' => [['id' => '777', 'name' => 'Clic Pagar Premium']]]),
        'https://graph.facebook.com/*/act_123456/adsets*' => Http::response(['data' => [[
            'campaign_id' => '11',
            'bid_strategy' => 'LOWEST_COST_WITHOUT_CAP',
            'attribution_spec' => [['event_type' => 'CLICK_THROUGH', 'window_days' => 7]],
        ]]]),
        'https://graph.facebook.com/*/act_123456/campaigns*' => Http::response(['data' => []]),
        'https://graph.facebook.com/*/act_123456/adspixels*' => Http::response(['data' => []]),
        'https://graph.facebook.com/*/999888777?*' => Http::response(['followers_count' => 1, 'access_token' => 'fake-page-token']),
        'https://graph.facebook.com/*/999888777/insights*' => Http::response(['data' => []]),
    ]);

    $data = (new FacebookAdsService)->extract('2026-08-04', '2026-08-04')['data'];

    expect($data['por_campana'][0]['leads'])->toBe(5.0);
    expect($data['por_campana'][0]['personalizadas'])->toBe(['777' => 3.0]);
    expect($data['conversiones_personalizadas'])->toBe(['777' => 'Clic Pagar Premium']);
    expect($data['adsets_info']['11'])->toBe(['atribucion' => '7 días tras clic', 'puja' => 'LOWEST_COST_WITHOUT_CAP']);
});

it('splits page insights requests into windows of at most 90 days (Meta limits since/until to ~93 days)', function () {
    Http::fake([
        'https://graph.facebook.com/*/act_123456/insights*' => Http::response(['data' => [], 'paging' => []]),
        'https://graph.facebook.com/*/act_123456/campaigns*' => Http::response(['data' => []]),
        'https://graph.facebook.com/*/act_123456/adspixels*' => Http::response(['data' => []]),
        'https://graph.facebook.com/*/act_123456/customconversions*' => Http::response(['data' => []]),
        'https://graph.facebook.com/*/act_123456/adsets*' => Http::response(['data' => []]),
        'https://graph.facebook.com/*/act_123456/ads?*' => Http::response(['data' => []]),
        'https://graph.facebook.com/*/999888777?*' => Http::response(['followers_count' => 1, 'access_token' => 'fake-page-token']),
        'https://graph.facebook.com/*/999888777/insights*' => Http::response(['data' => [['name' => 'x', 'values' => []]]]),
    ]);

    $service = new FacebookAdsService;
    // 200 días de rango: debe partirse en 3 ventanas (90 + 90 + 20).
    $result = $service->extract('2026-01-01', '2026-07-20');

    expect($result['status'])->toBe('ok');

    Http::assertSentCount(
        1 // campaign insights
        + 1 // followers_count
        + 1 // intercambio por page access token
        + (2 * 3) // 2 métricas × 3 ventanas de 90/90/21 días
        + 1 // campañas activas
        + 1 // estado/objetivo/presupuesto de campañas
        + 1 // descubrimiento de conjuntos de datos (sin pixels: no pide stats)
        + 1 // conversiones personalizadas
        + 1 // conjuntos de anuncios (atribución y puja)
        + 1 // insights por anuncio
        + 1 // estado de los anuncios
    );
});

it('keeps the cursor and query of paging.next when fetching campaign insights page 2+', function () {
    $next = 'https://graph.facebook.com/v21.0/act_123456/insights?level=campaign&time_increment=1&after=CURSOR2&limit=100';

    Http::fake([
        'https://graph.facebook.com/*/act_123456/insights?after=*' => Http::response([]),
        $next => Http::response([
            'data' => [['date_start' => '2026-05-01', 'campaign_name' => 'Campaña Pág 2', 'spend' => '20', 'impressions' => '10', 'clicks' => '1', 'reach' => '5']],
        ]),
        'https://graph.facebook.com/*/act_123456/insights*' => Http::response([
            'data' => [['date_start' => '2026-01-01', 'campaign_name' => 'Campaña Pág 1', 'spend' => '10', 'impressions' => '10', 'clicks' => '1', 'reach' => '5']],
            'paging' => ['next' => $next],
        ]),
    ]);

    $rows = (new FacebookAdsService)->getCampaignInsights('2026-01-01', '2026-10-26');

    expect(collect($rows)->pluck('campana')->all())->toBe(['Campaña Pág 1', 'Campaña Pág 2']);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'after=CURSOR2')
        && str_contains($request->url(), 'time_increment=1'));
});

it('extracts only messaging conversations as `mensajes`, separate from the all-actions `conversiones`', function () {
    Http::fake([
        'https://graph.facebook.com/*/act_123456/insights*' => Http::response([
            'data' => [[
                'date_start' => '2026-10-01', 'campaign_name' => 'Video', 'spend' => '10', 'impressions' => '10', 'clicks' => '1', 'reach' => '5',
                'actions' => [
                    ['action_type' => 'video_view', 'value' => '100'],
                    ['action_type' => 'onsite_conversion.messaging_conversation_started_7d', 'value' => '7'],
                ],
            ], [
                'date_start' => '2026-10-02', 'campaign_name' => 'Video', 'spend' => '10', 'impressions' => '10', 'clicks' => '1', 'reach' => '5',
            ]],
        ]),
    ]);

    $rows = (new FacebookAdsService)->getCampaignInsights('2026-10-01', '2026-10-02');

    expect($rows[0]['mensajes'])->toBe(7.0)
        ->and($rows[0]['conversiones'])->toBe(107.0)
        ->and($rows[1]['mensajes'])->toBe(0.0);
});

it('extracts link quality and video retention fields, and tolerates rows without them', function () {
    Http::fake([
        'https://graph.facebook.com/*/act_123456/insights*' => Http::response([
            'data' => [[
                'date_start' => '2026-10-01', 'campaign_id' => '77', 'campaign_name' => 'Video', 'spend' => '10', 'impressions' => '1000', 'clicks' => '50', 'reach' => '500',
                'inline_link_clicks' => '40',
                'actions' => [
                    ['action_type' => 'landing_page_view', 'value' => '30'],
                    ['action_type' => 'video_view', 'value' => '400'],
                ],
                'video_p25_watched_actions' => [['action_type' => 'video_view', 'value' => '200']],
                'video_p100_watched_actions' => [['action_type' => 'video_view', 'value' => '20']],
                'video_thruplay_watched_actions' => [['action_type' => 'video_view', 'value' => '90']],
            ], [
                'date_start' => '2026-10-02', 'campaign_name' => 'Sin datos', 'spend' => '1', 'impressions' => '1', 'clicks' => '0', 'reach' => '1',
            ]],
        ]),
    ]);

    $rows = (new FacebookAdsService)->getCampaignInsights('2026-10-01', '2026-10-02');

    expect($rows[0])->toMatchArray([
        'campana_id' => '77', 'clics_enlace' => 40, 'visitas_pagina' => 30.0, 'video_3s' => 400.0,
        'video_p25' => 200.0, 'video_p50' => 0.0, 'video_p100' => 20.0, 'thruplay' => 90.0,
    ])->and($rows[1])->toMatchArray(['clics_enlace' => 0, 'video_3s' => 0.0, 'thruplay' => 0.0]);
});

it('maps campaign status, objective and budget by id from /campaigns', function () {
    Http::fake([
        'https://graph.facebook.com/*/act_123456/campaigns*' => Http::response([
        'https://graph.facebook.com/*/act_123456/adspixels*' => Http::response(['data' => []]),
            'data' => [
                ['id' => '77', 'name' => 'Video', 'effective_status' => 'ACTIVE', 'objective' => 'OUTCOME_ENGAGEMENT', 'daily_budget' => '5000000'],
                ['id' => '78', 'name' => 'Otra', 'effective_status' => 'PAUSED', 'lifetime_budget' => '90000000'],
            ],
        ]),
    ]);

    $info = (new FacebookAdsService)->getCampaignsInfo();

    expect($info['77'])->toMatchArray(['nombre' => 'Video', 'estado' => 'ACTIVE', 'presupuesto_diario' => 5000000.0, 'presupuesto_total' => null])
        ->and($info['78'])->toMatchArray(['estado' => 'PAUSED', 'presupuesto_total' => 90000000.0]);
});

it('does not fail the whole source when /campaigns fails', function () {
    Http::fake([
        'https://graph.facebook.com/*/act_123456/insights*' => Http::response(['data' => [], 'paging' => []]),
        'https://graph.facebook.com/*/act_123456/campaigns?fields=name*' => Http::response(['error' => ['message' => 'sin permiso', 'code' => 200]], 403),
        'https://graph.facebook.com/*/act_123456/campaigns*' => Http::response(['data' => []]),
        'https://graph.facebook.com/*/act_123456/adspixels*' => Http::response(['data' => []]),
        'https://graph.facebook.com/*/999888777?*' => Http::response(['followers_count' => 1, 'access_token' => 'fake-page-token']),
        'https://graph.facebook.com/*/999888777/insights*' => Http::response(['data' => [['name' => 'x', 'values' => []]]]),
    ]);

    $result = (new FacebookAdsService)->extract('2026-10-01', '2026-10-05');

    expect($result['status'])->toBe('ok')
        ->and($result['data']['campanas_info'])->toBe([]);
});

it('reports invalid config without making any request', function () {
    config(['services.facebook_ads.page_id' => null]);

    $service = new FacebookAdsService;

    expect($service->validateConfig())->toBeFalse();

    $result = $service->extract('2026-01-01', '2026-01-31');
    expect($result['status'])->toBe('error');
});

it('discovers datasets and sums hourly pixel events into days in the app timezone', function () {
    config(['app.timezone' => 'America/Bogota']);

    Http::fake([
        'https://graph.facebook.com/*/act_123456/adspixels*' => Http::response(['data' => [
            ['id' => '111', 'name' => 'Congreso'],
            ['id' => '222', 'name' => 'Sin permiso'],
        ]]),
        'https://graph.facebook.com/*/222/stats*' => Http::response(['error' => ['message' => 'sin acceso', 'code' => 100]], 400),
        'https://graph.facebook.com/*/111/stats*' => Http::response(['data' => [
            // 02:00 UTC del 24 = 21:00 del 23 en Bogotá; 06:00 UTC del 24 = 01:00 del 24.
            ['start_time' => '2026-10-24T02:00:00+0000', 'aggregation' => 'event', 'data' => [['value' => 'PageView', 'count' => 10], ['value' => 'Lead', 'count' => 1]]],
            ['start_time' => '2026-10-24T03:00:00+0000', 'aggregation' => 'event', 'data' => [['value' => 'PageView', 'count' => 5]]],
            ['start_time' => '2026-10-24T06:00:00+0000', 'aggregation' => 'event', 'data' => [['value' => 'PageView', 'count' => 7]]],
        ]]),
    ]);

    $pixels = (new FacebookAdsService)->getPixelEvents('2026-10-01', '2026-10-26');

    // El conjunto sin permiso se omite sin afectar al otro.
    expect($pixels)->toHaveCount(1)
        ->and($pixels[0]['id'])->toBe('111')
        ->and($pixels[0]['nombre'])->toBe('Congreso');

    $porClave = collect($pixels[0]['eventos'])->mapWithKeys(fn ($e) => [$e['fecha'].'|'.$e['evento'] => $e['cantidad']]);
    expect($porClave->all())->toBe(['2026-10-23|PageView' => 15, '2026-10-23|Lead' => 1, '2026-10-24|PageView' => 7]);

    Http::assertSent(fn ($r) => str_contains($r->url(), '/111/stats') && str_contains($r->url(), 'aggregation=event'));
});
