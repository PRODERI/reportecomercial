<?php

use App\Services\DataSources\CrmAcoficumService;
use App\Services\DataSources\CrmProderiService;
use App\Services\DataSources\FacebookAdsService;
use App\Services\DataSources\GoogleAnalyticsService;

return [

    'crm_acoficum' => [
        'enabled' => env('SOURCE_CRM_ACOFICUM_ENABLED', true),
        'service' => CrmAcoficumService::class,
        'refresh_schedule' => '06:00',
    ],

    'crm_proderi' => [
        'enabled' => env('SOURCE_CRM_PRODERI_ENABLED', true),
        'service' => CrmProderiService::class,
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
