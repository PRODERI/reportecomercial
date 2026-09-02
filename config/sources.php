<?php

use App\Services\DataSources\Bitrix24Service;
use App\Services\DataSources\FacebookAdsService;
use App\Services\DataSources\GoogleAnalyticsService;

return [

    'bitrix24' => [
        'enabled' => env('SOURCE_BITRIX24_ENABLED', true),
        'service' => Bitrix24Service::class,
        'refresh_schedule' => '06:00',
    ],

    'ga4' => [
        'enabled' => env('SOURCE_GA4_ENABLED', true),
        'service' => GoogleAnalyticsService::class,
        'refresh_schedule' => '06:00',
    ],

    'facebook_ads' => [
        'enabled' => env('SOURCE_FACEBOOK_ADS_ENABLED', true),
        'service' => FacebookAdsService::class,
        'refresh_schedule' => '06:00',
    ],

];
