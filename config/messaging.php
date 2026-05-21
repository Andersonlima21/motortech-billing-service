<?php

return [
    'rabbitmq' => [
        'host' => env('RABBITMQ_HOST', 'rabbitmq'),
        'port' => (int) env('RABBITMQ_PORT', 5672),
        'user' => env('RABBITMQ_USER', 'motortech'),
        'password' => env('RABBITMQ_PASSWORD', 'motortech123'),
        'vhost' => env('RABBITMQ_VHOST', '/'),

        'exchange' => env('RABBITMQ_EXCHANGE', 'motortech.saga'),
        'exchange_type' => 'topic',

        'queues' => [
            'billing.commands' => [
                'name' => 'billing.commands',
                'binding_keys' => [
                    'saga.budget.create',
                    'saga.budget.cancel',
                    'saga.payment.charge',
                    'saga.payment.refund',
                ],
            ],
        ],

        'routing_keys' => [
            'budget_created' => 'saga.budget.created',
            'budget_canceled' => 'saga.budget.canceled',
            'payment_confirmed' => 'saga.payment.confirmed',
            'payment_refunded' => 'saga.payment.refunded',
            'budget_failed' => 'saga.budget.failed',
            'payment_failed' => 'saga.payment.failed',
        ],
    ],
];
