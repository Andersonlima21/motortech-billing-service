<?php

namespace Tests\Unit;

use App\Integrations\MercadoPago\MercadoPagoClient;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class MercadoPagoClientTest extends TestCase
{
    public function test_create_preference_retorna_id_e_init_points(): void
    {
        $mock = new MockHandler([
            new Response(201, [], json_encode([
                'id' => 'pref_123',
                'init_point' => 'https://mp/init',
                'sandbox_init_point' => 'https://mp/sandbox/init',
            ])),
        ]);
        $client = new MercadoPagoClient(
            accessToken: 'TEST-x',
            notificationUrl: 'https://app/webhook',
            sandbox: true,
            http: new Client(['handler' => HandlerStack::create($mock)]),
        );

        $pref = $client->createPreference('orc_1', [
            ['title' => 'Servico', 'quantity' => 1, 'unit_price' => 100.0],
        ]);

        $this->assertSame('pref_123', $pref['id']);
        $this->assertSame('https://mp/sandbox/init', $pref['sandbox_init_point']);
    }

    public function test_create_preference_dispara_excecao_em_erro_http(): void
    {
        $mock = new MockHandler([
            new \GuzzleHttp\Exception\ConnectException('falha', new \GuzzleHttp\Psr7\Request('POST', '/')),
        ]);
        $client = new MercadoPagoClient('x', null, true, new Client(['handler' => HandlerStack::create($mock)]));

        $this->expectException(RuntimeException::class);
        $client->createPreference('orc_1', [['title' => 'A', 'quantity' => 1, 'unit_price' => 1.0]]);
    }

    public function test_get_payment_retorna_payload(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode(['id' => 'pay_1', 'status' => 'approved', 'transaction_amount' => 250.0])),
        ]);
        $client = new MercadoPagoClient('x', null, true, new Client(['handler' => HandlerStack::create($mock)]));

        $data = $client->getPayment('pay_1');

        $this->assertSame('approved', $data['status']);
        $this->assertSame(250.0, $data['transaction_amount']);
    }

    public function test_refund_payment_envia_post(): void
    {
        $mock = new MockHandler([
            new Response(201, [], json_encode(['id' => 'ref_1', 'status' => 'approved'])),
        ]);
        $client = new MercadoPagoClient('x', null, true, new Client(['handler' => HandlerStack::create($mock)]));

        $data = $client->refundPayment('pay_1');

        $this->assertSame('ref_1', $data['id']);
    }
}
