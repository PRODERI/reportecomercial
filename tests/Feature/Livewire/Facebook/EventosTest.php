<?php

use App\Livewire\Dashboard\Facebook\Eventos;
use App\Models\DataSnapshot;
use App\Models\User;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

function eventosSnapshot(string $source = 'facebook_ads'): void
{
    $dia = fn (string $fecha, int $pv, int $lead, int $click = 0) => array_values(array_filter([
        ['fecha' => $fecha, 'evento' => 'PageView', 'cantidad' => $pv],
        ['fecha' => $fecha, 'evento' => 'Lead', 'cantidad' => $lead],
        $click ? ['fecha' => $fecha, 'evento' => 'InscripcionClick', 'cantidad' => $click] : null,
    ]));

    // 14 días: semana previa (1-7 oct) y última semana (8-14 oct). InscripcionClick solo hasta el 10.
    $eventos = [];
    foreach (range(1, 14) as $d) {
        $eventos = array_merge($eventos, $dia(sprintf('2026-10-%02d', $d), $d <= 7 ? 100 : 150, $d <= 7 ? 10 : 15, $d <= 10 ? 5 : 0));
    }

    DataSnapshot::create([
        'source' => $source, 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null,
        'payload' => ['eventos_pixel' => [
            ['id' => '1', 'nombre' => 'Pequeño', 'eventos' => [['fecha' => '2026-10-01', 'evento' => 'PageView', 'cantidad' => 1]]],
            ['id' => '2', 'nombre' => 'Congreso Mundial', 'eventos' => $eventos],
        ]],
    ]);
}

it('renders without a snapshot', function () {
    Livewire::test(Eventos::class)->assertOk()->assertSee('Todavía no se ha ejecutado un refresh');
});

it('explains an empty pixel list instead of failing', function () {
    DataSnapshot::create(['source' => 'facebook_ads', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null, 'payload' => ['por_campana' => []]]);

    Livewire::test(Eventos::class)->assertOk()->assertSee('Sin eventos del Pixel');
});

it('defaults to the dataset with the most events and summarizes events with totals and trend', function () {
    eventosSnapshot();

    $c = Livewire::test(Eventos::class)->assertOk();

    expect($c->get('pixel'))->toBe('2');

    $resumen = $c->instance()->resumenEventos()->keyBy('evento');
    expect($resumen['PageView']['total'])->toBe(1750) // 7×100 + 7×150
        ->and($resumen['PageView']['variacion'])->toBe(50.0) // 150 vs 100 por día
        ->and($resumen['PageView']['promedio_diario'])->toBe(125.0)
        ->and($resumen['Lead']['total'])->toBe(175);

    expect($c->instance()->resumen())->toMatchArray(['total' => 1750 + 175 + 50, 'tasa_lead' => 10.0]);
});

it('filters by date range and by dataset', function () {
    eventosSnapshot();

    $c = Livewire::test(Eventos::class)->set('desde', '2026-10-01')->set('hasta', '2026-10-07');
    expect($c->instance()->resumenEventos()->keyBy('evento')['PageView']['total'])->toBe(700);

    $c->set('pixel', '1');
    expect($c->instance()->resumen()['total'])->toBe(1)
        ->and($c->get('desde'))->toBe('2026-10-01');
});

it('flags events that used to arrive and stopped for the last 2 days', function () {
    eventosSnapshot();

    $inactivos = Livewire::test(Eventos::class)->instance()->inactivos();

    expect($inactivos->pluck('evento')->all())->toBe(['InscripcionClick'])
        ->and($inactivos->first()['promedio'])->toBe(5.0);
});

it('builds the chart series with the most frequent event as the main one', function () {
    eventosSnapshot();

    $serie = Livewire::test(Eventos::class)->instance()->serie();

    expect($serie['labels'])->toHaveCount(14)
        ->and($serie['datasets'][0])->toMatchArray(['evento' => 'PageView', 'principal' => true])
        ->and($serie['datasets'][1]['principal'])->toBeFalse();
});

it('serves Proderi and rejects unknown sources', function () {
    eventosSnapshot('facebook_proderi');

    Livewire::test(Eventos::class, ['source' => 'facebook_proderi'])->assertOk()->assertSee('Proderi');
    Livewire::test(Eventos::class, ['source' => 'ga4'])->assertStatus(404);
});
