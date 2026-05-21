<?php

namespace App\Console\Commands;

use App\Messaging\RabbitMqConsumer;
use App\Services\OrcamentoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ConsumeBillingCommands extends Command
{
    protected $signature = 'rabbitmq:consume {--queue=billing.commands}';

    protected $description = 'Consome comandos da Saga (billing.commands) e dispara orcamento/pagamento.';

    public function handle(OrcamentoService $service): int
    {
        $queue = (string) $this->option('queue');
        $consumer = new RabbitMqConsumer(config('messaging.rabbitmq'));

        $this->info("Consumindo fila {$queue}...");

        $consumer->consume($queue, function (string $routingKey, array $payload) use ($service): void {
            Log::info('billing command', ['routing_key' => $routingKey, 'payload' => $payload]);

            match ($routingKey) {
                'saga.budget.create' => $service->criar($payload),
                'saga.budget.cancel' => $service->cancelar($payload),
                'saga.payment.refund' => $service->reembolsar($payload),
                default => Log::warning('Routing key ignorada', ['rk' => $routingKey]),
            };
        });

        return self::SUCCESS;
    }
}
