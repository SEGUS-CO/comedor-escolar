<?php

namespace App\Services\Payments;

use App\Models\GatewayPayment;
use Illuminate\Http\Request;

/**
 * A payment gateway adapter. The rest of the system only talks to this interface
 * (ARCHITECTURE §8). Adapters: DemoGateway (simulated) and WompiGateway (Colombia, COP).
 */
interface PaymentGateway
{
    /** Code stored in gateway_payments.gateway_code (e.g. "wompi"). */
    public function code(): string;

    /**
     * ISO 4217 codes this gateway can charge. A school whose currency is not listed cannot use it.
     *
     * @return list<string>
     */
    public function supportedCurrencies(): array;

    public function supportsCurrency(string $currency): bool;

    /** URL the guardian is sent to in order to pay this payment. */
    public function checkoutUrl(GatewayPayment $payment, string $returnUrl): string;

    /** Is the webhook authentic (signature computed with the gateway's secret)? */
    public function verifyWebhookSignature(Request $request): bool;

    /**
     * The event in a gateway-neutral shape, or null if the body is not an event this adapter knows.
     *
     * @return array{event_id: string, event_type: string, reference: string, transaction_id: string,
     *               status: string, amount_minor: int, currency: string}|null
     *               status is one of APPROVED, REJECTED, VOIDED, ERROR, PENDING.
     */
    public function parseWebhookEvent(Request $request): ?array;

    /** Estimated commission for an amount, in minor units (shown before paying). */
    public function estimatedFee(int $amountMinor): int;
}
