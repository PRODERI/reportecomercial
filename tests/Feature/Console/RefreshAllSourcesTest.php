<?php

use App\Jobs\RefreshDataSourceJob;
use Illuminate\Support\Facades\Queue;

it('dispatches one job per active source and none for disabled sources', function () {
    config([
        'sources' => [
            'bitrix24' => ['enabled' => true, 'service' => App\Services\DataSources\Bitrix24Service::class, 'refresh_schedule' => '06:00'],
            'ga4' => ['enabled' => false, 'service' => App\Services\DataSources\GoogleAnalyticsService::class, 'refresh_schedule' => '06:00'],
            'facebook_ads' => ['enabled' => true, 'service' => App\Services\DataSources\FacebookAdsService::class, 'refresh_schedule' => '06:00'],
        ],
    ]);

    Queue::fake();

    $this->artisan('sources:refresh')->assertSuccessful();

    Queue::assertPushed(RefreshDataSourceJob::class, 2);
    Queue::assertPushed(fn (RefreshDataSourceJob $job) => $job->source === 'bitrix24');
    Queue::assertPushed(fn (RefreshDataSourceJob $job) => $job->source === 'facebook_ads');
    Queue::assertNotPushed(fn (RefreshDataSourceJob $job) => $job->source === 'ga4');
});

it('warns and dispatches nothing when there are no active sources', function () {
    config(['sources' => []]);

    Queue::fake();

    $this->artisan('sources:refresh')->assertSuccessful();

    Queue::assertNothingPushed();
});
