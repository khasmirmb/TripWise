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

    'payment' => [
        // Signs and verifies gateway webhooks (see App\Services\PaymentGateway).
        // APP_KEY stands in on a developer's machine only; elsewhere online payment is refused until this is set.
        'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET') ?: (in_array(env('APP_ENV'), ['local', 'testing'], true) ? env('APP_KEY') : null),
        // Service charge passed on to the customer, per payment method.
        'fees' => ['gcash' => 0.025, 'paymaya' => 0.020, 'grab_pay' => 0.022, 'card' => 0.035],
    ],

    // Reads the name on an uploaded discount ID (App\Services\IdScan), with a script inside this project
    'id_scan' => [
        'node' => env('NODE_BINARY', 'node'),
    ],

];
