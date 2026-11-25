<?php

use App\Jobs\RefreshDataSourceJob;
use App\Livewire\Dashboard\RefreshButton;
use App\Models\SourceRefresh;
use App\Models\User;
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

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    RateLimiter::clear('sources-refresh:'.$this->user->id);
});

it('queues one tracked job per source without blocking the screen', function () {
    Queue::fake();

    Livewire::test(RefreshButton::class)
        ->call('refresh')
        ->assertDispatched('refresh-started')
        ->assertNotDispatched('loading-start')
        ->assertDispatched('notify', type: 'info');

    Queue::assertPushed(RefreshDataSourceJob::class, 2);
    expect(SourceRefresh::where('origen', 'manual')->where('user_id', $this->user->id)->where('status', 'pendiente')->count())->toBe(2);
});

it('shows the button as busy while a refresh is active, even after navigating (state comes from the database)', function () {
    SourceRefresh::create(['source' => 'crm_acoficum', 'origen' => 'programado', 'status' => 'pendiente', 'queued_at' => now()]);

    Livewire::test(RefreshButton::class)->assertSee('Actualizando…')->assertDontSee('Actualizar datos');
});

it('does not queue a second refresh while one is running', function () {
    Queue::fake();
    SourceRefresh::create(['source' => 'crm_acoficum', 'origen' => 'programado', 'status' => 'en_proceso', 'queued_at' => now(), 'started_at' => now()]);

    Livewire::test(RefreshButton::class)->call('refresh')->assertNotDispatched('refresh-started');

    Queue::assertNothingPushed();
});

it('ignores stale rows left behind by a dead worker', function () {
    SourceRefresh::create(['source' => 'crm_acoficum', 'origen' => 'manual', 'status' => 'pendiente', 'queued_at' => now()->subHour()]);

    Livewire::test(RefreshButton::class)->assertSee('Actualizar datos');
});

it('throttles repeated clicks and does not dispatch new jobs while within the cooldown', function () {
    Queue::fake();

    Livewire::test(RefreshButton::class)->call('refresh')->assertSet('throttleMessage', '');
    Queue::assertPushed(RefreshDataSourceJob::class, 2);

    // Simula que esa tanda ya terminó: lo que frena el segundo clic es el throttle, no la tanda activa.
    SourceRefresh::query()->update(['status' => 'ok', 'finished_at' => now()]);

    Livewire::test(RefreshButton::class)
        ->call('refresh')
        ->assertSet('throttleMessage', fn (string $message) => $message !== '');

    Queue::assertPushed(RefreshDataSourceJob::class, 2);
});
