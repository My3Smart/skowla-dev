<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

     // Google
    'google' => [
        'client_id'     => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect'      => env('GOOGLE_REDIRECT'),
    ],

    // Facebook
    'facebook' => [
        'client_id'     => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect'      => env('FACEBOOK_REDIRECT'),
    ],

    'cbs' => [
        'url' => env('CBS_API_URL'),
        'api_key' => env('CBS_API_KEY'),
        'organization_id' => env('CBS_ORGANIZATION_ID'),
    ],

    'odoo' => [
        'url' => env('ODOO_API_URL'),
        'api_key' => env('ODOO_API_KEY'),
    ],

    'cbs_auth' => [
        'url' => env('CBS_AUTH_BASE_URL'),
        'organization_id' => env('CBS_SKOOLA_ORGANIZATION_ID'),
    ],

    'wallet_notification' => [
        'api_key' => env('SKOWLA_NOTIFICATION_API_KEY'),
    ],

];
