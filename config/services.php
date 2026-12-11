<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'crm_acoficum' => [
        'base_url' => env('CRM_ACOFICUM_BASE_URL'),
        'token' => env('CRM_ACOFICUM_API_TOKEN'),
        'leads_token' => env('CRM_ACOFICUM_LEADS_TOKEN'),
        'currency' => env('CRM_ACOFICUM_CURRENCY', 'COP'),
    ],

    'pagos_acoficum' => [
        'base_url' => env('PAGOS_ACOFICUM_BASE_URL'),
        'token' => env('TOKEN_API_PAGOS_AC'),
    ],

    'crm_proderi' => [
        'base_url' => env('CRM_PRODERI_BASE_URL'),
        'token' => env('CRM_PRODERI_API_TOKEN'),
        'currency' => env('CRM_PRODERI_CURRENCY', 'COP'),
    ],

    'facebook_proderi' => [
        'system_user_token' => env('FB_PRODERI_SYSTEM_USER_TOKEN'),
        'ad_account_id' => env('FB_PRODERI_AD_ACCOUNT_ID'),
        'page_id' => env('FB_PRODERI_PAGE_ID'),
    ],

    'ga4_proderi' => [
        'property_id' => env('GA4_PRODERI_PROPERTY_ID'),
        'service_account_path' => env('GA4_PRODERI_SERVICE_ACCOUNT_PATH'),
    ],

    'ga4' => [
        'property_id' => env('GA4_PROPERTY_ID'),
        'service_account_path' => env('GA4_SERVICE_ACCOUNT_PATH'),
    ],

    'mailjet' => [
        'api_key' => env('MAILJET_API_KEY_PUBLIC'),
        'secret_key' => env('MAILJET_API_KEY_SECRET'),
    ],

    'facebook_ads' => [
        'system_user_token' => env('FB_SYSTEM_USER_TOKEN'),
        'ad_account_id' => env('FB_AD_ACCOUNT_ID'),
        'page_id' => env('FB_PAGE_ID'),
        'api_version' => env('FB_API_VERSION', 'v21.0'),
    ],

];
