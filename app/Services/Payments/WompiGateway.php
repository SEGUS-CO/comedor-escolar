<?php

namespace App\Services\Payments;

/**
 * Wompi (Colombia). It only processes COP: schools in any other currency cannot use it.
 * The database enforces the same rule (chk_gateway_payments_wompi_currency).
 */
class WompiGateway implements PaymentGateway
{
    public function code(): string
    {
        return 'wompi';
    }

    public function supportedCurrencies(): array
    {
        return ['COP'];
    }

    public function supportsCurrency(string $currency): bool
    {
        return in_array($currency, $this->supportedCurrencies(), true);
    }
}
