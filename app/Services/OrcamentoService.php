<?php

namespace App\Services;

use App\Integrations\MercadoPago\MercadoPagoClient;
use App\Messaging\RabbitMqPublisher;
use App\Models\Orcamento;
use App\Models\Pagamento;
use RuntimeException;

class OrcamentoService
{
    public function __construct(
        private readonly MercadoPagoClient $mp,
        private readonly RabbitMqPublisher $publisher,
    ) {}

    /**
     * Cria orçamento e gera preference de pagamento Mercado Pago.
     * Disparado pelo comando saga.budget.create vindo do OS Service.
     *
     * @param array{os_id:int,saga_id:string,cliente_id:int,cliente_email?:string,itens:array<int,array<string,mixed>>} $payload
     */
    public function criar(array $payload): Orcamento
    {
        $itens = collect($payload['itens'] ?? []);
        $valorTotal = $itens->sum(fn ($it) => ((float) ($it['unit_price'] ?? 0)) * ((int) ($it['quantity'] ?? 1)));

        $orcamento = Orcamento::create([
            'os_id' => (int) $payload['os_id'],
            'saga_id' => $payload['saga_id'],
            'cliente_id' => (int) ($payload['cliente_id'] ?? 0),
            'itens' => $itens->all(),
            'valor_total' => $valorTotal,
            'status' => Orcamento::STATUS_AGUARDANDO_APROVACAO,
            'data_envio' => now(),
        ]);

        try {
            $pref = $this->mp->createPreference(
                orcamentoId: (string) $orcamento->_id,
                itens: $itens->all(),
                payerEmail: $payload['cliente_email'] ?? null,
            );

            $orcamento->mp_preference_id = $pref['id'];
            $orcamento->mp_init_point = config('mercadopago.sandbox') ? $pref['sandbox_init_point'] : $pref['init_point'];
            $orcamento->save();
        } catch (\Throwable $e) {
            $orcamento->status = Orcamento::STATUS_FALHA;
            $orcamento->save();

            $this->publisher->publish(
                config('messaging.rabbitmq.routing_keys.budget_failed'),
                [
                    'saga_id' => $payload['saga_id'],
                    'os_id' => (int) $payload['os_id'],
                    'orcamento_id' => (string) $orcamento->_id,
                    'reason' => $e->getMessage(),
                ],
                $payload['saga_id'],
            );

            throw $e;
        }

        $this->publisher->publish(
            config('messaging.rabbitmq.routing_keys.budget_created'),
            [
                'saga_id' => $payload['saga_id'],
                'os_id' => (int) $payload['os_id'],
                'orcamento_id' => (string) $orcamento->_id,
                'valor_total' => (float) $orcamento->valor_total,
                'init_point' => $orcamento->mp_init_point,
            ],
            $payload['saga_id'],
        );

        return $orcamento;
    }

    /**
     * Compensação: cancela orçamento (rollback).
     */
    public function cancelar(array $payload): void
    {
        $orc = Orcamento::where('saga_id', $payload['saga_id'])->first();
        if (! $orc) {
            return;
        }

        $orc->status = Orcamento::STATUS_CANCELADO;
        $orc->save();

        $this->publisher->publish(
            config('messaging.rabbitmq.routing_keys.budget_canceled'),
            [
                'saga_id' => $payload['saga_id'],
                'os_id' => (int) $orc->os_id,
                'orcamento_id' => (string) $orc->_id,
            ],
            $payload['saga_id'],
        );
    }

    /**
     * Aprova orçamento e processa notificação Mercado Pago.
     */
    public function processarNotificacaoMp(array $payload): void
    {
        $paymentId = (string) ($payload['data']['id'] ?? $payload['id'] ?? '');
        if (! $paymentId) {
            throw new RuntimeException('Notificação MP sem payment id.');
        }

        $payment = $this->mp->getPayment($paymentId);
        $orcamentoId = (string) ($payment['external_reference'] ?? '');
        $orcamento = Orcamento::where('_id', $orcamentoId)->first();
        if (! $orcamento) {
            throw new RuntimeException("Orçamento {$orcamentoId} não encontrado.");
        }

        $pagamento = Pagamento::updateOrCreate(
            ['mp_payment_id' => $paymentId],
            [
                'orcamento_id' => (string) $orcamento->_id,
                'os_id' => (int) $orcamento->os_id,
                'saga_id' => (string) $orcamento->saga_id,
                'mp_preference_id' => (string) $orcamento->mp_preference_id,
                'status' => $this->mapMpStatus((string) ($payment['status'] ?? '')),
                'status_detail' => (string) ($payment['status_detail'] ?? ''),
                'valor' => (float) ($payment['transaction_amount'] ?? 0),
                'metodo' => (string) ($payment['payment_type_id'] ?? ''),
                'payload' => $payment,
                'data_pagamento' => isset($payment['date_approved']) ? now()->parse($payment['date_approved']) : null,
            ]
        );

        if ($pagamento->status === Pagamento::STATUS_APROVADO) {
            $orcamento->status = Orcamento::STATUS_PAGO;
            $orcamento->mp_payment_id = $paymentId;
            $orcamento->data_pagamento = now();
            $orcamento->save();

            $this->publisher->publish(
                config('messaging.rabbitmq.routing_keys.payment_confirmed'),
                [
                    'saga_id' => (string) $orcamento->saga_id,
                    'os_id' => (int) $orcamento->os_id,
                    'orcamento_id' => (string) $orcamento->_id,
                    'pagamento_id' => (string) $pagamento->_id,
                    'valor' => (float) $pagamento->valor,
                ],
                (string) $orcamento->saga_id,
            );
        } elseif ($pagamento->status === Pagamento::STATUS_REJEITADO) {
            $orcamento->status = Orcamento::STATUS_REPROVADO;
            $orcamento->save();

            $this->publisher->publish(
                config('messaging.rabbitmq.routing_keys.payment_failed'),
                [
                    'saga_id' => (string) $orcamento->saga_id,
                    'os_id' => (int) $orcamento->os_id,
                    'orcamento_id' => (string) $orcamento->_id,
                    'reason' => $pagamento->status_detail,
                ],
                (string) $orcamento->saga_id,
            );
        }
    }

    /**
     * Compensação: reembolso (rollback do pagamento).
     */
    public function reembolsar(array $payload): void
    {
        $orc = Orcamento::where('saga_id', $payload['saga_id'])->first();
        if (! $orc || ! $orc->mp_payment_id) {
            return;
        }

        $this->mp->refundPayment((string) $orc->mp_payment_id);

        Pagamento::where('mp_payment_id', $orc->mp_payment_id)->update([
            'status' => Pagamento::STATUS_REEMBOLSADO,
            'data_reembolso' => now(),
        ]);

        $orc->status = Orcamento::STATUS_CANCELADO;
        $orc->save();

        $this->publisher->publish(
            config('messaging.rabbitmq.routing_keys.payment_refunded'),
            [
                'saga_id' => (string) $orc->saga_id,
                'os_id' => (int) $orc->os_id,
                'orcamento_id' => (string) $orc->_id,
            ],
            (string) $orc->saga_id,
        );
    }

    private function mapMpStatus(string $mpStatus): string
    {
        return match (strtolower($mpStatus)) {
            'approved' => Pagamento::STATUS_APROVADO,
            'rejected', 'cancelled' => Pagamento::STATUS_REJEITADO,
            'refunded' => Pagamento::STATUS_REEMBOLSADO,
            default => Pagamento::STATUS_PENDENTE,
        };
    }
}
