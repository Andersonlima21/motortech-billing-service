<?php

return [
    'access_token' => env('MP_ACCESS_TOKEN'),
    'public_key' => env('MP_PUBLIC_KEY'),
    'webhook_secret' => env('MP_WEBHOOK_SECRET'),
    'webhook_url' => env('MP_WEBHOOK_URL'),
    'notification_url' => env('MP_NOTIFICATION_URL'),
    'success_url' => env('MP_SUCCESS_URL', 'http://localhost:8081/success'),
    'failure_url' => env('MP_FAILURE_URL', 'http://localhost:8081/failure'),
    'pending_url' => env('MP_PENDING_URL', 'http://localhost:8081/pending'),

    'sandbox' => filter_var(env('MP_SANDBOX', true), FILTER_VALIDATE_BOOLEAN),
];
