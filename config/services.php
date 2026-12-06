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

    'paystack' => [
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
    ],

    /*
    | Optional Slack/Discord/generic JSON webhook for production exception alerts.
    | Leave empty to disable (shared-host friendly — no vendor APM required).
    | Prefer SENTRY_LARAVEL_DSN for full APM; webhook is a lightweight fallback.
    */
    'error_webhook_url' => env('ERROR_WEBHOOK_URL'),

    /*
    | When true, ProductionErrorReporter runs outside production (for tests).
    */
    'error_reporting_force' => (bool) env('ERROR_REPORTING_FORCE', false),

];
