<?php

/**
 * BDD - Fluxo completo de Billing (Pest).
 *
 * Cenario: orcamento gerado a partir de saga.budget.create
 *   Dado que recebo um comando saga.budget.create
 *   Quando o billing-service criar o orcamento e gerar preference no Mercado Pago
 *   Entao o orcamento e persistido como AGUARDANDO_APROVACAO
 *   E uma mensagem saga.budget.created e publicada no exchange motortech.saga
 *
 * Cenario: notificacao Mercado Pago confirma pagamento
 *   Dado um orcamento AGUARDANDO_APROVACAO no MongoDB
 *   Quando o webhook do Mercado Pago notifica pagamento APROVADO
 *   Entao o orcamento e marcado como PAGO
 *   E uma mensagem saga.payment.confirmed e publicada
 *
 * Cenario: compensacao - reembolso
 *   Dado um orcamento PAGO com mp_payment_id
 *   Quando recebemos saga.payment.refund (compensacao da saga)
 *   Entao o Mercado Pago e chamado para reembolsar
 *   E o orcamento e marcado como CANCELADO
 *   E uma mensagem saga.payment.refunded e publicada
 */

use App\Integrations\MercadoPago\MercadoPagoClient;
use App\Messaging\RabbitMqPublisher;
use App\Models\Orcamento;
use App\Models\Pagamento;
use App\Services\OrcamentoService;

beforeEach(function () {
    $this->mp = Mockery::mock(MercadoPagoClient::class);
    $this->publisher = Mockery::mock(RabbitMqPublisher::class);
    $this->service = new OrcamentoService($this->mp, $this->publisher);

    config()->set('messaging.rabbitmq.routing_keys', [
        'budget_created' => 'saga.budget.created',
        'budget_canceled' => 'saga.budget.canceled',
        'payment_confirmed' => 'saga.payment.confirmed',
        'payment_refunded' => 'saga.payment.refunded',
        'budget_failed' => 'saga.budget.failed',
        'payment_failed' => 'saga.payment.failed',
    ]);

    Orcamento::truncate();
    Pagamento::truncate();
})->skipOnMongoUnavailable();

it('cria orcamento a partir de saga.budget.create e publica budget.created', function () {
    $this->mp->shouldReceive('createPreference')->once()->andReturn([
        'id' => 'pref_bdd_1',
        'init_point' => 'https://mp/init',
        'sandbox_init_point' => 'https://mp/sandbox',
    ]);

    $this->publisher
        ->shouldReceive('publish')
        ->once()
        ->withArgs(fn ($rk, $payload, $sagaId) => $rk === 'saga.budget.created' && $sagaId === 'saga-bdd-1');

    $orc = $this->service->criar([
        'os_id' => 101,
        'saga_id' => 'saga-bdd-1',
        'cliente_id' => 1,
        'cliente_email' => 'cliente@motortech.local',
        'itens' => [
            ['title' => 'Troca de oleo', 'quantity' => 1, 'unit_price' => 150.00],
            ['title' => 'Filtro de oleo', 'quantity' => 1, 'unit_price' => 50.00],
        ],
    ]);

    expect($orc->status)->toBe(Orcamento::STATUS_AGUARDANDO_APROVACAO);
    expect((float) $orc->valor_total)->toBe(200.00);
    expect($orc->mp_preference_id)->toBe('pref_bdd_1');
});

it('confirma pagamento via webhook MP e publica payment.confirmed', function () {
    $orc = Orcamento::create([
        'os_id' => 102,
        'saga_id' => 'saga-bdd-2',
        'cliente_id' => 1,
        'itens' => [['title' => 'A', 'quantity' => 1, 'unit_price' => 100.0]],
        'valor_total' => 100.0,
        'status' => Orcamento::STATUS_AGUARDANDO_APROVACAO,
        'mp_preference_id' => 'pref_x',
    ]);

    $this->mp->shouldReceive('getPayment')->with('mp_pay_1')->andReturn([
        'id' => 'mp_pay_1',
        'status' => 'approved',
        'status_detail' => 'accredited',
        'transaction_amount' => 100.0,
        'payment_type_id' => 'credit_card',
        'external_reference' => (string) $orc->_id,
        'date_approved' => now()->toIso8601String(),
    ]);

    $this->publisher
        ->shouldReceive('publish')
        ->once()
        ->withArgs(fn ($rk) => $rk === 'saga.payment.confirmed');

    $this->service->processarNotificacaoMp(['data' => ['id' => 'mp_pay_1'], 'type' => 'payment']);

    $orc->refresh();
    expect($orc->status)->toBe(Orcamento::STATUS_PAGO);
});

it('reembolsa pagamento (compensacao saga) e publica payment.refunded', function () {
    $orc = Orcamento::create([
        'os_id' => 103,
        'saga_id' => 'saga-bdd-3',
        'cliente_id' => 1,
        'itens' => [['title' => 'A', 'quantity' => 1, 'unit_price' => 100.0]],
        'valor_total' => 100.0,
        'status' => Orcamento::STATUS_PAGO,
        'mp_preference_id' => 'pref_x',
        'mp_payment_id' => 'mp_pay_refundable',
    ]);

    Pagamento::create([
        'orcamento_id' => (string) $orc->_id,
        'os_id' => 103,
        'saga_id' => 'saga-bdd-3',
        'mp_payment_id' => 'mp_pay_refundable',
        'status' => Pagamento::STATUS_APROVADO,
        'valor' => 100.0,
    ]);

    $this->mp->shouldReceive('refundPayment')->with('mp_pay_refundable')->andReturn(['id' => 'r1', 'status' => 'approved']);

    $this->publisher
        ->shouldReceive('publish')
        ->once()
        ->withArgs(fn ($rk) => $rk === 'saga.payment.refunded');

    $this->service->reembolsar(['saga_id' => 'saga-bdd-3']);

    $orc->refresh();
    expect($orc->status)->toBe(Orcamento::STATUS_CANCELADO);
});
