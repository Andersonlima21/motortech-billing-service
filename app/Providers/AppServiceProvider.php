<?php

namespace App\Providers;

use App\Integrations\MercadoPago\MercadoPagoClient;
use App\Messaging\RabbitMqPublisher;
use Illuminate\Support\ServiceProvider;
use MongoDB\Laravel\MongoDBServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(MongoDBServiceProvider::class);

        $this->app->singleton(RabbitMqPublisher::class, function () {
            return new RabbitMqPublisher(config('messaging.rabbitmq'));
        });

        $this->app->singleton(MercadoPagoClient::class, function () {
            return new MercadoPagoClient(
                accessToken: (string) config('mercadopago.access_token'),
                notificationUrl: (string) config('mercadopago.notification_url'),
                sandbox: (bool) config('mercadopago.sandbox'),
            );
        });
    }

    public function boot(): void
    {
    }
}
