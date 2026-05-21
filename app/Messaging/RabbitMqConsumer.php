<?php

namespace App\Messaging;

use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

class RabbitMqConsumer
{
    public function __construct(private readonly array $config) {}

    /**
     * @param callable(string $routingKey, array $payload, AMQPMessage $msg):void $handler
     */
    public function consume(string $queueName, callable $handler): void
    {
        $queueConfig = $this->config['queues'][$queueName] ?? null;
        if (! $queueConfig) {
            throw new \InvalidArgumentException("Queue {$queueName} não configurada.");
        }

        $connection = new AMQPStreamConnection(
            $this->config['host'],
            $this->config['port'],
            $this->config['user'],
            $this->config['password'],
            $this->config['vhost'],
        );

        $channel = $connection->channel();
        $exchange = $this->config['exchange'];

        $channel->exchange_declare($exchange, $this->config['exchange_type'], false, true, false);
        $channel->queue_declare($queueConfig['name'], false, true, false, false);

        foreach ($queueConfig['binding_keys'] as $bk) {
            $channel->queue_bind($queueConfig['name'], $exchange, $bk);
        }

        $channel->basic_qos(null, 1, null);
        $channel->basic_consume(
            $queueConfig['name'],
            '',
            false,
            false,
            false,
            false,
            function (AMQPMessage $msg) use ($handler) {
                $routingKey = $msg->getRoutingKey();
                $payload = json_decode($msg->getBody(), true) ?? [];

                try {
                    $handler($routingKey, $payload, $msg);
                    $msg->ack();
                } catch (Throwable $e) {
                    Log::error('Falha ao processar mensagem RabbitMQ', [
                        'routing_key' => $routingKey,
                        'payload' => $payload,
                        'error' => $e->getMessage(),
                    ]);
                    $msg->nack(false, false);
                }
            }
        );

        while ($channel->is_consuming()) {
            $channel->wait();
        }

        $channel->close();
        $connection->close();
    }
}
