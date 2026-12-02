<?php

namespace Tests\Unit;

use App\Services\Payments\PaymentGateway;
use App\Services\Payments\WompiGateway;
use PHPUnit\Framework\TestCase;

class WompiGatewayTest extends TestCase
{
    public function test_wompi_only_supports_cop(): void
    {
        $gateway = new WompiGateway;

        $this->assertInstanceOf(PaymentGateway::class, $gateway);
        $this->assertSame('wompi', $gateway->code());
        $this->assertSame(['COP'], $gateway->supportedCurrencies());
        $this->assertTrue($gateway->supportsCurrency('COP'));
        $this->assertFalse($gateway->supportsCurrency('USD'));
    }
}
