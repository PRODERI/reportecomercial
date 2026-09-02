<?php

use App\Jobs\RefreshDataSourceJob;
use App\Livewire\Dashboard\RefreshButton;
use App\Models\DataSnapshot;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    config([
        'sources' => [
            'bitrix24' => ['enabled' => true, 'service' => App\Services\DataSources\Bitrix24Service::class, 'refresh_schedule' => '06:00'],
            'facebook_ads' => ['enabled' => true, 'service' => App\Services\DataSources\FacebookAdsService::class, 'refresh_schedule' => '06:00'],
        ],
    ]);
});

it('dispatches a refresh job per active source and shows a loading state', function () {
    Queue::fake();

    Livewire::test(RefreshButton::class)
        ->assertSet('refreshing', false)
        ->call('refresh')
        ->assertSet('refreshing', true);

    Queue::assertPushed(RefreshDataSourceJob::class, 2);
});

it('stops refreshing and emits data-refreshed once every active source has a fresh snapshot', function () {
    Queue::fake();

    $component = Livewire::test(RefreshButton::class)
        ->call('refresh')
        ->assertSet('refreshing', true);

    // Simula que los jobs en cola ya corrieron y persistieron sus snapshots.
    DataSnapshot::create(['source' => 'bitrix24', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null, 'payload' => []]);
    DataSnapshot::create(['source' => 'facebook_ads', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null, 'payload' => []]);

    $component->call('checkStatus')
        ->assertSet('refreshing', false)
        ->assertDispatched('data-refreshed');
});

it('does not stop refreshing while some active sources are still missing a fresh snapshot', function () {
    Queue::fake();

    $component = Livewire::test(RefreshButton::class)
        ->call('refresh')
        ->assertSet('refreshing', true);

    DataSnapshot::create(['source' => 'bitrix24', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null, 'payload' => []]);

    $component->call('checkStatus')
        ->assertSet('refreshing', true)
        ->assertNotDispatched('data-refreshed');
});
