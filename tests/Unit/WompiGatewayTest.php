<?php

namespace Tests\Unit;

use App\Models\GatewayPayment;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\WompiGateway;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Wompi adapter against example payloads shaped like Wompi's public documentation (no sandbox keys
 * in the repository: see docs/ASSUMPTIONS.md).
 */
class WompiGatewayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.wompi' => [
            'public_key' => 'pub_test_example', 'integrity_secret' => 'test_integrity_example',
            'events_secret' => 'test_events_example', 'checkout_url' => 'https://checkout.wompi.co/p/',
        ]]);
    }

    private function event(string $status = 'APPROVED', ?string $secret = null): string
    {
        $tx = ['id' => '1234-1610641025-49201', 'amount_in_cents' => 12000000, 'reference' => 'CE-1-77-ABC123',
            'customer_email' => 'guardian@example.test', 'currency' => 'COP', 'payment_method_type' => 'NEQUI', 'status' => $status];
        $timestamp = 1765000000;
        $checksum = hash('sha256', $tx['id'].$tx['status'].$tx['amount_in_cents'].$timestamp.($secret ?? 'test_events_example'));

        return json_encode(['event' => 'transaction.updated', 'data' => ['transaction' => $tx], 'environment' => 'test',
            'signature' => ['properties' => ['transaction.id', 'transaction.status', 'transaction.amount_in_cents'], 'checksum' => $checksum],
            'timestamp' => $timestamp, 'sent_at' => '2026-12-02T12:00:00.000Z']);
    }

    private function request(string $body): Request
    {
        return Request::create('/webhooks/wompi', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
    }

    public function test_wompi_only_supports_cop(): void
    {
        $gateway = new WompiGateway;

        $this->assertInstanceOf(PaymentGateway::class, $gateway);
        $this->assertSame(['COP'], $gateway->supportedCurrencies());
        $this->assertFalse($gateway->supportsCurrency('USD'));
    }

    public function test_checkout_url_carries_amount_in_cents_and_integrity_signature(): void
    {
        $payment = new GatewayPayment(['reference' => 'CE-1-77-ABC123', 'amount_minor' => 12000000, 'currency_code' => 'COP']);
        $url = (new WompiGateway)->checkoutUrl($payment, 'https://comedor.example.org/portal/payments/CE-1-77-ABC123');
        parse_str(parse_url($url, PHP_URL_QUERY), $q);

        $this->assertStringStartsWith('https://checkout.wompi.co/p/?', $url);
        $this->assertSame('12000000', $q['amount-in-cents']);
        $this->assertSame('COP', $q['currency']);
        $this->assertSame(hash('sha256', 'CE-1-77-ABC12312000000COPtest_integrity_example'), $q['signature:integrity']);
    }

    public function test_event_checksum_is_verified(): void
    {
        $gateway = new WompiGateway;

        $this->assertTrue($gateway->verifyWebhookSignature($this->request($this->event())));
        $this->assertFalse($gateway->verifyWebhookSignature($this->request($this->event(secret: 'someone-else'))));
        $tampered = str_replace('12000000', '99000000', $this->event());
        $this->assertFalse($gateway->verifyWebhookSignature($this->request($tampered)));
    }

    public function test_event_is_normalised(): void
    {
        $event = (new WompiGateway)->parseWebhookEvent($this->request($this->event('DECLINED')));

        $this->assertSame('CE-1-77-ABC123', $event['reference']);
        $this->assertSame('REJECTED', $event['status']);
        $this->assertSame(12000000, $event['amount_minor']);
        $this->assertStringStartsWith('wompi:', $event['event_id']);
    }

    public function test_fee_estimate(): void
    {
        config(['payments.fee.wompi' => ['percent_bp' => 265, 'fixed_minor' => 70000]]);

        $this->assertSame(intdiv(12000000 * 265, 10000) + 70000, (new WompiGateway)->estimatedFee(12000000));
    }
}
