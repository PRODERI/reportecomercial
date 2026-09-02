<?php

return [

    'bitrix24' => [
        'enabled' => env('SOURCE_BITRIX24_ENABLED', true),
        'service' => \App\Services\DataSources\Bitrix24Service::class,
        'refresh_schedule' => '06:00',
    ],

    'ga4' => [
        'enabled' => env('SOURCE_GA4_ENABLED', true),
        'service' => \App\Services\DataSources\GoogleAnalyticsService::class,
        'refresh_schedule' => '06:00',
    ],

    'facebook_ads' => [
        'enabled' => env('SOURCE_FACEBOOK_ADS_ENABLED', true),
        'service' => \App\Services\DataSources\FacebookAdsService::class,
        'refresh_schedule' => '06:00',
    ],

];
