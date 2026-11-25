<?php

use App\Services\DataSources\CrmAcoficumService;
use App\Services\DataSources\CrmProderiService;
use App\Services\DataSources\FacebookAdsService;
use App\Services\DataSources\FacebookProderiService;
use App\Services\DataSources\GoogleAnalyticsProderiService;
use App\Services\DataSources\GoogleAnalyticsService;
use App\Services\DataSources\MailjetService;
use App\Services\DataSources\PagosAcoficumService;

return [

    'crm_acoficum' => [
        'enabled' => env('SOURCE_CRM_ACOFICUM_ENABLED', true),
        'service' => CrmAcoficumService::class,
        'refresh_schedule' => '06:00',
    ],

    'pagos_acoficum' => [
        'enabled' => env('SOURCE_PAGOS_ACOFICUM_ENABLED', true),
        'service' => PagosAcoficumService::class,
        'skip_if_unconfigured' => true,
        'refresh_schedule' => '06:00',
    ],

    'crm_proderi' => [
        'enabled' => env('SOURCE_CRM_PRODERI_ENABLED', true),
        'service' => CrmProderiService::class,
        'skip_if_unconfigured' => true,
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

    'mailjet' => [
        'enabled' => env('SOURCE_MAILJET_ENABLED', true),
        'service' => MailjetService::class,
        'skip_if_unconfigured' => true,
        'refresh_schedule' => '06:00',
    ],

    'facebook_proderi' => [
        'enabled' => env('SOURCE_FACEBOOK_PRODERI_ENABLED', true),
        'service' => FacebookProderiService::class,
        'skip_if_unconfigured' => true,
        'refresh_schedule' => '06:00',
    ],

    'ga4_proderi' => [
        'enabled' => env('SOURCE_GA4_PRODERI_ENABLED', true),
        'service' => GoogleAnalyticsProderiService::class,
        'skip_if_unconfigured' => true,
        'refresh_schedule' => '06:00',
    ],

];
