<?php

use App\Jobs\RefreshDataSourceJob;
use App\Livewire\Dashboard\RefreshButton;
use App\Models\DataSnapshot;
use App\Services\DataSources\CrmAcoficumService;
use App\Services\DataSources\FacebookAdsService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function () {
    config([
        'sources' => [
            'crm_acoficum' => ['enabled' => true, 'service' => CrmAcoficumService::class, 'refresh_schedule' => '06:00'],
            'facebook_ads' => ['enabled' => true, 'service' => FacebookAdsService::class, 'refresh_schedule' => '06:00'],
        ],
    ]);

    // El rate limit del botón usa auth()->id() ?? IP como clave; en tests sin
    // usuario autenticado siempre es la misma IP, así que se limpia entre
    // tests para que no se contaminen entre sí.
    RateLimiter::clear('sources-refresh:127.0.0.1');
});

it('dispatches a refresh job per active source, shows a loading state and opens the SweetAlert2 countdown', function () {
    Queue::fake();

    Livewire::test(RefreshButton::class)
        ->assertSet('refreshing', false)
        ->call('refresh')
        ->assertSet('refreshing', true)
        ->assertDispatched('loading-start');

    Queue::assertPushed(RefreshDataSourceJob::class, 2);
});

it('stops refreshing, emits data-refreshed and notifies success once every active source has a fresh snapshot', function () {
    Queue::fake();

    $component = Livewire::test(RefreshButton::class)
        ->call('refresh')
        ->assertSet('refreshing', true);

    // Simula que los jobs en cola ya corrieron y persistieron sus snapshots.
    DataSnapshot::create(['source' => 'crm_acoficum', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null, 'payload' => []]);
    DataSnapshot::create(['source' => 'facebook_ads', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null, 'payload' => []]);

    $component->call('checkStatus')
        ->assertSet('refreshing', false)
        ->assertDispatched('data-refreshed')
        ->assertDispatched('notify', type: 'success');
});

it('notifies a warning instead of success when a source ended in error', function () {
    Queue::fake();

    $component = Livewire::test(RefreshButton::class)
        ->call('refresh')
        ->assertSet('refreshing', true);

    DataSnapshot::create(['source' => 'crm_acoficum', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null, 'payload' => []]);
    DataSnapshot::create(['source' => 'facebook_ads', 'extracted_at' => now(), 'status' => 'error', 'error_message' => 'boom', 'payload' => []]);

    $component->call('checkStatus')
        ->assertSet('refreshing', false)
        ->assertDispatched('notify', type: 'warning');
});

it('throttles repeated clicks and does not dispatch new jobs while within the cooldown', function () {
    Queue::fake();

    Livewire::test(RefreshButton::class)
        ->call('refresh')
        ->assertSet('refreshing', true)
        ->assertSet('throttleMessage', '');

    Queue::assertPushed(RefreshDataSourceJob::class, 2);

    // Un segundo clic inmediato, dentro de la ventana de cooldown, no debe
    // despachar jobs nuevos y debe exponer un mensaje de throttle.
    Livewire::test(RefreshButton::class)
        ->call('refresh')
        ->assertSet('throttleMessage', fn (string $message) => $message !== '');

    Queue::assertPushed(RefreshDataSourceJob::class, 2);
});

it('does not stop refreshing while some active sources are still missing a fresh snapshot', function () {
    Queue::fake();

    $component = Livewire::test(RefreshButton::class)
        ->call('refresh')
        ->assertSet('refreshing', true);

    DataSnapshot::create(['source' => 'crm_acoficum', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null, 'payload' => []]);

    $component->call('checkStatus')
        ->assertSet('refreshing', true)
        ->assertNotDispatched('data-refreshed');
});
