<?php

use App\Livewire\Dashboard\Ga4\Resumen;
use App\Livewire\Dashboard\Ga4\TopPaginas;
use App\Models\DataSnapshot;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

/** 28 días (del 1 al 28 de octubre): la 1.ª quincena sana y la última semana con caída fuerte. */
function ga4Snapshot(array $extra = []): void
{
    $dias = [];
    foreach (range(1, 28) as $d) {
        $reciente = $d > 21;
        $dias[] = [
            'date' => sprintf('202610%02d', $d), 'sessions' => $reciente ? 40 : 100, 'activeUsers' => 50, 'newUsers' => 20,
            'engagedSessions' => $reciente ? 20 : 60, 'screenPageViews' => 150, 'keyEvents' => $reciente ? 2 : 10, 'averageSessionDuration' => 60,
        ];
    }

    DataSnapshot::create([
        'source' => 'ga4', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null,
        'payload' => array_merge(['por_dia' => $dias], $extra),
    ]);
}

it('compares KPIs against the previous period of the same length', function () {
    ga4Snapshot();

    $c = Livewire::test(Resumen::class)->set('desde', '2026-10-15')->set('hasta', '2026-10-21');

    // Rango = 15-21 oct (700 sesiones); anterior = 8-14 oct (700 sesiones): sin variación.
    expect($c->instance()->comparativa()['sessions'])->toBe(['variacion' => 0.0, 'unidad' => '%']);

    $c->set('desde', '2026-10-22')->set('hasta', '2026-10-28');
    // 22-28 oct: 280 sesiones frente a 700 → -60%; tasa de engagement 50% vs 60% → -10 pts.
    expect($c->instance()->comparativa()['sessions']['variacion'])->toBe(-60.0)
        ->and($c->instance()->comparativa()['engagementRate'])->toBe(['variacion' => -10.0, 'unidad' => 'pts']);
});

it('has no comparison when the previous period would start before the first data', function () {
    ga4Snapshot();

    // "Todo el período": el periodo anterior empezaría antes del primer dato.
    expect(Livewire::test(Resumen::class)->instance()->comparativa())->toBeNull();
});

it('warns when sessions and key events drop sharply in the last week', function () {
    ga4Snapshot();

    $alertas = Livewire::test(Resumen::class)->instance()->alertas();

    expect($alertas)->toHaveCount(2)
        ->and($alertas[0])->toContain('Las sesiones cayeron 60%')
        ->and($alertas[1])->toContain('Los eventos clave cayeron 80%');
});

it('does not warn with low volume or stable traffic', function () {
    DataSnapshot::create([
        'source' => 'ga4', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null,
        'payload' => ['por_dia' => collect(range(1, 14))->map(fn ($d) => [
            'date' => sprintf('202610%02d', $d), 'sessions' => $d > 7 ? 1 : 3, 'keyEvents' => 0,
        ])->all()],
    ]);

    expect(Livewire::test(Resumen::class)->instance()->alertas())->toBeEmpty();
});

it('groups channels with quality metrics and tolerates snapshots without them', function () {
    ga4Snapshot(['por_canal' => [
        ['date' => '20261001', 'sessionDefaultChannelGroup' => 'Paid Social', 'sessions' => 100, 'engagedSessions' => 50, 'keyEvents' => 10, 'userEngagementDuration' => 6000],
        ['date' => '20261002', 'sessionDefaultChannelGroup' => 'Direct', 'sessions' => 100, 'engagedSessions' => 80, 'keyEvents' => 2, 'userEngagementDuration' => 3000],
    ]]);

    $c = Livewire::test(Resumen::class);
    $canal = $c->instance()->porCanalAgrupado()->keyBy('canal');

    expect($c->instance()->hayCalidadCanal())->toBeTrue()
        ->and($canal['Paid Social'])->toMatchArray(['participacion' => 50.0, 'engagementRate' => 50.0, 'tiempoSesion' => 60.0, 'conversionRate' => 10.0])
        ->and($canal['Direct']['engagementRate'])->toBe(80.0);

    DataSnapshot::query()->delete();
    ga4Snapshot(['por_canal' => [['date' => '20261001', 'sessionDefaultChannelGroup' => 'Direct', 'sessions' => 10, 'keyEvents' => 1]]]);

    expect(Livewire::test(Resumen::class)->instance()->hayCalidadCanal())->toBeFalse();
});

it('explains each channel in the channels tab and warns when no channel has key events', function () {
    ga4Snapshot(['por_canal' => [
        ['date' => '20261001', 'sessionDefaultChannelGroup' => 'Direct', 'sessions' => 100, 'engagedSessions' => 50, 'keyEvents' => 0, 'userEngagementDuration' => 4000],
        ['date' => '20261001', 'sessionDefaultChannelGroup' => 'AI Assistant', 'sessions' => 10, 'engagedSessions' => 5, 'keyEvents' => 0, 'userEngagementDuration' => 400],
    ]]);

    Livewire::test(Resumen::class)
        ->assertSee('Ningún canal registra eventos clave')
        ->assertSee('enlace sin información de origen')
        ->assertSee('asistentes de inteligencia artificial');
});

it('separates campaigns with UTM from sessions without one and flags paid traffic without a campaign', function () {
    ga4Snapshot(['por_fuente' => [
        ['date' => '20261001', 'sessionSourceMedium' => 'facebook / cpc', 'sessionCampaignName' => 'Congreso', 'sessions' => 60, 'engagedSessions' => 30, 'keyEvents' => 6],
        ['date' => '20261001', 'sessionSourceMedium' => 'facebook / cpc', 'sessionCampaignName' => '(not set)', 'sessions' => 40, 'engagedSessions' => 10, 'keyEvents' => 0],
        ['date' => '20261001', 'sessionSourceMedium' => 'google / organic', 'sessionCampaignName' => '(organic)', 'sessions' => 150, 'engagedSessions' => 70, 'keyEvents' => 1],
    ]]);

    $c = Livewire::test(Resumen::class);

    expect($c->instance()->porCampanaAgrupado()->pluck('campana')->all())->toBe(['Congreso'])
        ->and($c->instance()->porFuenteAgrupado()->first()['fuente'])->toBe('google / organic')
        ->and($c->instance()->pagoSinUtm())->toBe(['pago' => 100.0, 'sinCampana' => 40.0, 'pct' => 40.0]);
});

it('summarizes key events by name with share, daily average and week over week change', function () {
    $filas = [];
    foreach (range(1, 14) as $d) {
        $filas[] = ['date' => sprintf('202610%02d', $d), 'eventName' => 'form_submit', 'keyEvents' => $d <= 7 ? 2 : 3];
    }
    $filas[] = ['date' => '20261014', 'eventName' => 'wa_click', 'keyEvents' => 6];
    ga4Snapshot(['por_evento_clave' => $filas]);

    $c = Livewire::test(Resumen::class);
    $eventos = $c->instance()->eventosClave()->keyBy('evento');

    expect($eventos['form_submit']['total'])->toBe(35.0) // 7×2 + 7×3
        ->and($eventos['form_submit']['variacion'])->toBe(50.0)
        ->and($eventos['wa_click']['pct'])->toBe(14.6)
        ->and($c->instance()->serieEventos()['datasets'][0]['evento'])->toBe('form_submit');
});

it('summarizes devices and new vs returning users', function () {
    ga4Snapshot([
        'por_dispositivo' => [
            ['date' => '20261001', 'deviceCategory' => 'mobile', 'sessions' => 90, 'engagedSessions' => 45, 'keyEvents' => 9],
            ['date' => '20261001', 'deviceCategory' => 'desktop', 'sessions' => 10, 'engagedSessions' => 9, 'keyEvents' => 1],
        ],
        'por_tipo_usuario' => [['date' => '20261001', 'newVsReturning' => 'new', 'sessions' => 80, 'engagedSessions' => 40, 'keyEvents' => 4]],
    ]);

    $c = Livewire::test(Resumen::class);

    expect($c->instance()->dispositivos()->first())->toMatchArray(['dispositivo' => 'mobile', 'participacion' => 90.0, 'engagementRate' => 50.0])
        ->and($c->instance()->tipoUsuario()->first()['tipo'])->toBe('Nuevos');
});

it('renders every tab without errors', function () {
    ga4Snapshot();

    Livewire::test(Resumen::class)
        ->assertOk()
        ->assertSee('Fuentes y campañas')
        ->assertSee('Eventos clave')
        ->assertSee('Audiencia')
        ->assertSee('Las sesiones cayeron');
});

it('ranks page quality by engagement time and hides pages with too few views', function () {
    DataSnapshot::create([
        'source' => 'ga4', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null,
        'payload' => ['por_pagina' => [
            ['date' => '20261001', 'pagePath' => '/inscripcion', 'screenPageViews' => 200, 'totalUsers' => 100, 'userEngagementDuration' => 12000, 'keyEvents' => 30],
            ['date' => '20261001', 'pagePath' => '/blog', 'screenPageViews' => 500, 'totalUsers' => 250, 'userEngagementDuration' => 5000, 'keyEvents' => 2],
            ['date' => '20261001', 'pagePath' => '/rara', 'screenPageViews' => 5, 'totalUsers' => 1, 'userEngagementDuration' => 9000, 'keyEvents' => 0],
        ], 'por_entrada' => [
            ['date' => '20261001', 'landingPage' => '/inscripcion', 'sessions' => 50],
            ['date' => '20261001', 'landingPage' => '/blog', 'sessions' => 300],
        ]],
    ]);

    $c = Livewire::test(TopPaginas::class);

    expect($c->instance()->hayCalidad())->toBeTrue()
        ->and($c->instance()->calidadPaginas()->pluck('pagePath')->all())->toBe(['/inscripcion', '/blog']) // 120 s vs 20 s; /rara descartada
        ->and($c->instance()->calidadPaginas()->first()['tiempoUsuario'])->toBe(120.0);

    $c->set('ordenCalidad', 'entradas');
    expect($c->instance()->calidadPaginas()->first()['pagePath'])->toBe('/blog');
});

it('shows why page quality metrics are missing when the connector stored a reason', function () {
    DataSnapshot::create([
        'source' => 'ga4', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null,
        'payload' => [
            'por_pagina' => [['date' => '20261001', 'pagePath' => '/inicio', 'screenPageViews' => 500, 'totalUsers' => 200]],
            'avisos' => ['por_pagina' => 'Field keyEvents is incompatible with pagePath'],
        ],
    ]);

    Livewire::test(TopPaginas::class)->assertOk()->assertSee('Field keyEvents is incompatible with pagePath');
});

it('shows a notice instead of page quality when the snapshot predates those metrics', function () {
    DataSnapshot::create([
        'source' => 'ga4', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null,
        'payload' => ['por_pagina' => [['date' => '20261001', 'pagePath' => '/inicio', 'screenPageViews' => 500, 'totalUsers' => 200]]],
    ]);

    $c = Livewire::test(TopPaginas::class)->assertOk()->assertSee('Calidad por página')->assertSee('aparecerán tras el próximo refresh');

    expect($c->instance()->hayCalidad())->toBeFalse();
});


it('groups users by country with share, ignores unlocatable countries on the map and follows the chosen metric', function () {
    DataSnapshot::create([
        'source' => 'ga4', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null,
        'payload' => ['por_pais' => [
            ['date' => '20261001', 'country' => 'Colombia', 'countryId' => 'CO', 'activeUsers' => 700, 'sessions' => 800, 'engagedSessions' => 400, 'keyEvents' => 5],
            ['date' => '20261002', 'country' => 'Colombia', 'countryId' => 'CO', 'activeUsers' => 100, 'sessions' => 100, 'engagedSessions' => 50, 'keyEvents' => 0],
            ['date' => '20261001', 'country' => 'United States', 'countryId' => 'US', 'activeUsers' => 150, 'sessions' => 150, 'engagedSessions' => 30, 'keyEvents' => 0],
            ['date' => '20261001', 'country' => '(not set)', 'countryId' => '(not set)', 'activeUsers' => 50, 'sessions' => 50, 'engagedSessions' => 0, 'keyEvents' => 0],
        ]],
    ]);

    $c = Livewire::test(TopPaginas::class);
    $paises = $c->instance()->paises();

    expect($paises->first())->toMatchArray(['id' => 'CO', 'pais' => 'Colombia', 'activeUsers' => 800.0, 'participacion' => 80.0, 'engagementRate' => 50.0])
        ->and($c->instance()->paisPrincipal())->toBe(['pais' => 'Colombia', 'pct' => 80.0])
        // "(not set)" cuenta en el total (los % suman 100) pero no se puede pintar en el mapa.
        ->and(collect($c->instance()->datosMapa())->pluck('id')->all())->toBe(['CO', 'US']);

    $c->set('metricaMapa', 'eventos');
    expect($c->instance()->datosMapa())->toBe([['id' => 'CO', 'pais' => 'Colombia', 'valor' => 5.0]]);
});

it('renders the location tab and a notice when the snapshot has no country data', function () {
    DataSnapshot::create([
        'source' => 'ga4', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null,
        'payload' => ['por_pagina' => [['date' => '20261001', 'pagePath' => '/inicio', 'screenPageViews' => 500, 'totalUsers' => 200]]],
    ]);

    Livewire::test(TopPaginas::class)->assertOk()->assertSee('Ubicación')->assertSee('Sin datos de ubicación');
});
