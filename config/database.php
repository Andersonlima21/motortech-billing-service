<?php

return [
    'default' => env('DB_CONNECTION', 'mongodb'),
    'connections' => [
        'mongodb' => [
            'driver' => 'mongodb',
            'dsn' => env('DB_URI'),
            'host' => env('DB_HOST', 'mongodb'),
            'port' => env('DB_PORT', 27017),
            'database' => env('DB_DATABASE', 'motortech_billing'),
            'username' => env('DB_USERNAME'),
            'password' => env('DB_PASSWORD'),
            'options' => [
                'database' => env('DB_AUTHENTICATION_DATABASE', 'admin'),
            ],
        ],
    ],
    'migrations' => 'migrations',
    'redis' => [],
];
