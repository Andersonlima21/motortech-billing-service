<?php

namespace App\Integrations\MercadoPago;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

class MercadoPagoClient
{
    private const BASE_URL = 'https://api.mercadopago.com';

    private Client $http;

    public function __construct(
        private readonly string $accessToken,
        private readonly ?string $notificationUrl,
        private readonly bool $sandbox = true,
        ?Client $http = null,
    ) {
        $this->http = $http ?? new Client([
            'base_uri' => self::BASE_URL,
            'headers' => [
                'Authorization' => "Bearer {$accessToken}",
                'Content-Type' => 'application/json',
            ],
            'timeout' => 10,
        ]);
    }

    /**
     * Cria preference de Checkout Pro.
     *
     * @param array<int,array{title:string,quantity:int,unit_price:float}> $itens
     * @return array{id:string,init_point:string,sandbox_init_point:string}
     */
    public function createPreference(string $orcamentoId, array $itens, ?string $payerEmail = null): array
    {
        $payload = [
            'items' => array_map(fn ($it) => [
                'title' => $it['title'],
                'quantity' => $it['quantity'],
                'unit_price' => (float) $it['unit_price'],
                'currency_id' => 'BRL',
            ], $itens),
            'external_reference' => $orcamentoId,
            'notification_url' => $this->notificationUrl,
            'back_urls' => [
                'success' => config('mercadopago.success_url'),
                'failure' => config('mercadopago.failure_url'),
                'pending' => config('mercadopago.pending_url'),
            ],
        ];

        if ($payerEmail) {
            $payload['payer'] = ['email' => $payerEmail];
        }

        try {
            $resp = $this->http->post('/checkout/preferences', ['json' => $payload]);
            $body = json_decode((string) $resp->getBody(), true) ?? [];
        } catch (GuzzleException $e) {
            throw new RuntimeException('Falha ao criar preference no Mercado Pago: '.$e->getMessage(), 0, $e);
        }

        return [
            'id' => (string) ($body['id'] ?? ''),
            'init_point' => (string) ($body['init_point'] ?? ''),
            'sandbox_init_point' => (string) ($body['sandbox_init_point'] ?? ''),
        ];
    }

    /**
     * Consulta detalhes de um pagamento.
     *
     * @return array<string,mixed>
     */
    public function getPayment(string $paymentId): array
    {
        try {
            $resp = $this->http->get("/v1/payments/{$paymentId}");
        } catch (GuzzleException $e) {
            throw new RuntimeException('Falha ao consultar pagamento no Mercado Pago: '.$e->getMessage(), 0, $e);
        }

        return json_decode((string) $resp->getBody(), true) ?? [];
    }

    /**
     * Solicita reembolso total (compensação Saga).
     */
    public function refundPayment(string $paymentId): array
    {
        try {
            $resp = $this->http->post("/v1/payments/{$paymentId}/refunds", ['json' => (object) []]);
        } catch (GuzzleException $e) {
            throw new RuntimeException('Falha ao reembolsar pagamento no Mercado Pago: '.$e->getMessage(), 0, $e);
        }

        return json_decode((string) $resp->getBody(), true) ?? [];
    }
}
