<?php

namespace App\Services\Payments;

/**
 * A payment gateway adapter (Wompi first). The rest of the system only talks to this interface.
 *
 * Phase 0 defines the parts that do not depend on the top-up models. Phase 1 adds:
 * startPayment(), verifyWebhookSignature(), parseWebhookEvent() and fetchTransaction()
 * (see docs/ARCHITECTURE.md, "Payment gateways").
 */
interface PaymentGateway
{
    /** Code stored in gateway_payments.gateway_code (e.g. "wompi"). */
    public function code(): string;

    /**
     * ISO 4217 codes this gateway can charge. A school whose currency is not listed cannot use
     * this gateway; the UI must not offer it.
     *
     * @return list<string>
     */
    public function supportedCurrencies(): array;

    public function supportsCurrency(string $currency): bool;
}
