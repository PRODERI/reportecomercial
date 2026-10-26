<?php

use App\Livewire\Dashboard\Landing;
use App\Models\DataSnapshot;
use App\Models\User;
use App\Services\DataSources\CrmAcoficumService;
use App\Services\DataSources\FacebookAdsService;
use App\Services\DataSources\GoogleAnalyticsService;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());

    config([
        'sources' => [
            'crm_acoficum' => ['enabled' => true, 'service' => CrmAcoficumService::class, 'refresh_schedule' => '06:00'],
            'ga4' => ['enabled' => true, 'service' => GoogleAnalyticsService::class, 'refresh_schedule' => '06:00'],
            'facebook_ads' => ['enabled' => true, 'service' => FacebookAdsService::class, 'refresh_schedule' => '06:00'],
        ],
    ]);
});

it('renders with no snapshots for any source', function () {
    Livewire::test(Landing::class)->assertOk();
});

it('renders showing ok and error snapshot states', function () {
    DataSnapshot::create(['source' => 'crm_acoficum', 'extracted_at' => now(), 'status' => 'ok', 'error_message' => null, 'payload' => []]);
    DataSnapshot::create(['source' => 'ga4', 'extracted_at' => now(), 'status' => 'error', 'error_message' => 'boom', 'payload' => []]);

    Livewire::test(Landing::class)->assertOk()->assertSee('boom');
});
