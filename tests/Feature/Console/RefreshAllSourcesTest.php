<?php

use App\Jobs\RefreshDataSourceJob;
use App\Models\SourceRefresh;
use App\Services\DataSources\CrmAcoficumService;
use App\Services\DataSources\FacebookAdsService;
use App\Services\DataSources\GoogleAnalyticsService;
use Illuminate\Support\Facades\Queue;

it('dispatches one job per active source and none for disabled sources', function () {
    config([
        'sources' => [
            'crm_acoficum' => ['enabled' => true, 'service' => CrmAcoficumService::class, 'refresh_schedule' => '06:00'],
            'ga4' => ['enabled' => false, 'service' => GoogleAnalyticsService::class, 'refresh_schedule' => '06:00'],
            'facebook_ads' => ['enabled' => true, 'service' => FacebookAdsService::class, 'refresh_schedule' => '06:00'],
        ],
    ]);

    Queue::fake();

    $this->artisan('sources:refresh')->assertSuccessful();

    Queue::assertPushed(RefreshDataSourceJob::class, 2);
    Queue::assertPushed(fn (RefreshDataSourceJob $job) => $job->source === 'crm_acoficum');
    Queue::assertPushed(fn (RefreshDataSourceJob $job) => $job->source === 'facebook_ads');
    Queue::assertNotPushed(fn (RefreshDataSourceJob $job) => $job->source === 'ga4');
});

it('warns and dispatches nothing when there are no active sources', function () {
    config(['sources' => []]);

    Queue::fake();

    $this->artisan('sources:refresh')->assertSuccessful();

    Queue::assertNothingPushed();
});

it('records a scheduled tracking row per dispatched source', function () {
    config(['sources' => [
        'crm_acoficum' => ['enabled' => true, 'service' => CrmAcoficumService::class, 'refresh_schedule' => '06:00'],
    ]]);

    Queue::fake();

    $this->artisan('sources:refresh')->assertSuccessful();

    $fila = SourceRefresh::sole();
    expect($fila->source)->toBe('crm_acoficum')
        ->and($fila->origen)->toBe('programado')
        ->and($fila->status)->toBe('pendiente');
    Queue::assertPushed(fn (RefreshDataSourceJob $job) => $job->refreshId === $fila->id);
});
