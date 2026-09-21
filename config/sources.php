<?php

use App\Services\DataSources\Bitrix24Service;
use App\Services\DataSources\CrmAcoficumService;
use App\Services\DataSources\FacebookAdsService;
use App\Services\DataSources\GoogleAnalyticsService;

return [

    // ACOFICUM dejó Bitrix24 por Krayin CRM (ver crm_acoficum abajo) — se
    // mantiene aquí, deshabilitada por defecto, solo para no perder el
    // conector ni el histórico ya guardado en data_snapshots.
    'bitrix24' => [
        'enabled' => env('SOURCE_BITRIX24_ENABLED', false),
        'service' => Bitrix24Service::class,
        'refresh_schedule' => '06:00',
    ],

    'crm_acoficum' => [
        'enabled' => env('SOURCE_CRM_ACOFICUM_ENABLED', true),
        'service' => CrmAcoficumService::class,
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
