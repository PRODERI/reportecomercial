<?php

use App\Livewire\Dashboard\Facebook\Campanas;
use App\Models\DataSnapshot;
use App\Models\User;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

function campanasSnapshot(string $source = 'facebook_ads'): void
{
    DataSnapshot::create([
        'source' => $source,
        'extracted_at' => now(),
        'status' => 'ok',
        'error_message' => null,
        'payload' => [
            'por_campana' => [
                ['fecha' => '2026-08-01', 'campana' => 'Campaña A', 'gasto' => 600, 'impresiones' => 30000, 'clics' => 300, 'alcance' => 4000, 'conversiones' => 3],
                ['fecha' => '2026-08-02', 'campana' => 'Campaña A', 'gasto' => 200, 'impresiones' => 10000, 'clics' => 100, 'alcance' => 2000, 'conversiones' => 1],
                ['fecha' => '2026-08-02', 'campana' => 'Campaña B', 'gasto' => 400, 'impresiones' => 10000, 'clics' => 100, 'alcance' => 1000, 'conversiones' => 2],
            ],
        ],
    ]);
}

it('renders without a snapshot', function () {
    Livewire::test(Campanas::class)->assertOk()->assertSee('Todavía no se ha ejecutado un refresh');
});

it('groups the ranking by campaign and sorts by inversión desc by default', function () {
    campanasSnapshot();

    $ranking = Livewire::test(Campanas::class)->assertOk()->instance()->ranking();

    expect($ranking->pluck('campana')->all())->toBe(['Campaña A', 'Campaña B']);
    expect($ranking[0]['inversion'])->toBe(800.0);
    expect($ranking[0]['ctr'])->toBe(1.0); // 400 / 40000 * 100
    expect($ranking[0]['frecuencia'])->toBe(6.67); // 40000 / 6000
    expect($ranking[1]['costo_por_resultado'])->toBe(200.0); // 400 / 2
});

it('reverses the order when clicking the same column and switches columns', function () {
    campanasSnapshot();

    $component = Livewire::test(Campanas::class)->call('ordenarPor', 'inversion');

    expect($component->instance()->ranking()->pluck('campana')->all())->toBe(['Campaña B', 'Campaña A']);

    $component->call('ordenarPor', 'campana');
    expect($component->instance()->ranking()->pluck('campana')->all())->toBe(['Campaña A', 'Campaña B']);
});

it('computes KPIs for a single selected campaign and its daily series', function () {
    campanasSnapshot();

    $component = Livewire::test(Campanas::class)->call('verCampana', 'Campaña B');

    expect($component->instance()->seleccion()['inversion'])->toBe(400.0);
    expect($component->instance()->serieDiaria())->toHaveCount(1);
});

it('falls back to the total when the selected campaign has no activity in the new range', function () {
    campanasSnapshot();

    $component = Livewire::test(Campanas::class)
        ->set('campana', 'Campaña A')
        ->set('desde', '2026-08-02')
        ->set('hasta', '2026-08-02');
    expect($component->get('campana'))->toBe('Campaña A');

    $component->set('hasta', '2026-08-01')->set('desde', '2026-08-01')->set('campana', 'Campaña B')->set('desde', '2026-08-01');
    expect($component->get('campana'))->toBe('');
});

it('serves Proderi from its own source', function () {
    campanasSnapshot('facebook_proderi');

    Livewire::test(Campanas::class, ['source' => 'facebook_proderi'])
        ->assertOk()
        ->assertSee('Proderi');
});

it('rejects an unknown source', function () {
    Livewire::test(Campanas::class, ['source' => 'ga4'])->assertStatus(404);
});
