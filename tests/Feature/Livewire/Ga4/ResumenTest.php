<?php

use App\Livewire\Dashboard\Ga4\Resumen;
use App\Models\DataSnapshot;
use App\Models\User;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

it('renders without a snapshot', function () {
    Livewire::test(Resumen::class)->assertOk()->assertSee('Todavía no se ha ejecutado un refresh');
});

it('computes the 8 KPIs, weighting average session duration by sessions and deriving rates from totals', function () {
    DataSnapshot::create([
        'source' => 'ga4',
        'extracted_at' => now(),
        'status' => 'ok',
        'error_message' => null,
        'payload' => [
            'por_dia' => [
                ['date' => '20260801', 'sessions' => 100, 'activeUsers' => 80, 'newUsers' => 30, 'engagedSessions' => 60, 'screenPageViews' => 200, 'keyEvents' => 5, 'averageSessionDuration' => 100],
                ['date' => '20260802', 'sessions' => 300, 'activeUsers' => 200, 'newUsers' => 90, 'engagedSessions' => 150, 'screenPageViews' => 600, 'keyEvents' => 15, 'averageSessionDuration' => 200],
            ],
            'por_canal' => [
                ['date' => '20260801', 'sessionDefaultChannelGroup' => 'Organic Search', 'sessions' => 100, 'keyEvents' => 5],
                ['date' => '20260802', 'sessionDefaultChannelGroup' => 'Organic Search', 'sessions' => 300, 'keyEvents' => 15],
            ],
        ],
    ]);

    $component = Livewire::test(Resumen::class)->assertOk();

    $resumen = $component->instance()->resumen();
    expect($resumen['sessions'])->toBe(400.0);
    expect($resumen['engagementRate'])->toBe(52.5); // 210 engaged / 400 sessions * 100
    // Promedio ponderado: (100*100 + 300*200) / 400 = 175
    expect($resumen['averageSessionDuration'])->toBe(175.0);
    expect($resumen['conversionRate'])->toBe(5.0); // 20 eventos / 400 sesiones * 100

    $canal = $component->instance()->porCanalAgrupado()->first();
    expect($canal['canal'])->toBe('Organic Search');
    expect($canal['sessions'])->toBe(400.0);
    expect($canal['conversionRate'])->toBe(5.0);
});

it('excludes days outside the selected date range', function () {
    DataSnapshot::create([
        'source' => 'ga4',
        'extracted_at' => now(),
        'status' => 'ok',
        'error_message' => null,
        'payload' => [
            'por_dia' => [
                ['date' => '20260801', 'sessions' => 40, 'activeUsers' => 30, 'newUsers' => 10, 'engagedSessions' => 20, 'screenPageViews' => 80, 'keyEvents' => 1, 'averageSessionDuration' => 100],
                ['date' => '20260802', 'sessions' => 60, 'activeUsers' => 50, 'newUsers' => 20, 'engagedSessions' => 30, 'screenPageViews' => 120, 'keyEvents' => 2, 'averageSessionDuration' => 150],
            ],
        ],
    ]);

    $component = Livewire::test(Resumen::class)
        ->set('desde', '2026-08-02')
        ->set('hasta', '2026-08-02');

    expect($component->instance()->resumen()['sessions'])->toBe(60.0);
});
