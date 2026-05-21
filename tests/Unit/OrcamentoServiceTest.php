<?php

namespace Tests\Unit;

use App\Integrations\MercadoPago\MercadoPagoClient;
use App\Messaging\RabbitMqPublisher;
use App\Services\OrcamentoService;
use Mockery;
use PHPUnit\Framework\TestCase;

/**
 * Testes unitários do OrcamentoService usando mocks de MP + RabbitMQ + MongoDB driver.
 * Como o Mongo precisa de driver real, focamos em testar a lógica de orquestração
 * com factories estáticas (sem persistência).
 */
class OrcamentoServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
    }

    public function test_mapeamento_de_status_mp(): void
    {
        $svc = new OrcamentoService(
            Mockery::mock(MercadoPagoClient::class),
            Mockery::mock(RabbitMqPublisher::class),
        );

        $reflection = new \ReflectionClass($svc);
        $method = $reflection->getMethod('mapMpStatus');
        $method->setAccessible(true);

        $this->assertSame('APROVADO', $method->invoke($svc, 'approved'));
        $this->assertSame('REJEITADO', $method->invoke($svc, 'rejected'));
        $this->assertSame('REJEITADO', $method->invoke($svc, 'cancelled'));
        $this->assertSame('REEMBOLSADO', $method->invoke($svc, 'refunded'));
        $this->assertSame('PENDENTE', $method->invoke($svc, 'in_process'));
    }
}
