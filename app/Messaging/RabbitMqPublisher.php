<?php

namespace App\Messaging;

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

class RabbitMqPublisher
{
    private ?AMQPStreamConnection $connection = null;

    public function __construct(private readonly array $config) {}

    public function publish(string $routingKey, array $payload, ?string $sagaId = null): void
    {
        $channel = $this->channel();
        $exchange = $this->config['exchange'];

        $message = new AMQPMessage(
            json_encode($payload, JSON_UNESCAPED_UNICODE),
            [
                'content_type' => 'application/json',
                'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                'application_headers' => new \PhpAmqpLib\Wire\AMQPTable([
                    'x-saga-id' => $sagaId ?? ($payload['saga_id'] ?? null),
                    'x-source' => 'billing-service',
                ]),
            ]
        );

        $channel->basic_publish($message, $exchange, $routingKey);
    }

    public function close(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    private function channel()
    {
        if (! $this->connection) {
            $this->connection = new AMQPStreamConnection(
                $this->config['host'],
                $this->config['port'],
                $this->config['user'],
                $this->config['password'],
                $this->config['vhost'],
            );
        }

        $channel = $this->connection->channel();
        $channel->exchange_declare(
            $this->config['exchange'],
            $this->config['exchange_type'],
            false, true, false
        );

        return $channel;
    }
}
