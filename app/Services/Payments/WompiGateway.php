<?php

namespace App\Services\Payments;

use App\Models\GatewayPayment;
use Illuminate\Http\Request;

/**
 * Wompi (Colombia). Only COP (also enforced by chk_gateway_payments_wompi_currency).
 * Based on Wompi's public documentation (checkout web widget/redirect, integrity signature,
 * events with checksum). Keys come from .env (sandbox keys start with pub_test_ / test_...).
 * Not exercised against the real sandbox yet: see docs/ASSUMPTIONS.md.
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

    /**
     * Web checkout (redirect). amount-in-cents is our amount_minor: COP minor_unit is 2.
     * signature:integrity = SHA256(reference + amountInCents + currency + integritySecret).
     */
    public function checkoutUrl(GatewayPayment $payment, string $returnUrl): string
    {
        $amount = (int) $payment->amount_minor;

        return rtrim((string) config('payments.wompi.checkout_url'), '?').'?'.http_build_query([
            'public-key' => config('payments.wompi.public_key'),
            'currency' => $payment->currency_code,
            'amount-in-cents' => $amount,
            'reference' => $payment->reference,
            'signature:integrity' => $this->integritySignature($payment->reference, $amount, $payment->currency_code),
            'redirect-url' => $returnUrl,
        ]);
    }

    public function integritySignature(string $reference, int $amountInCents, string $currency): string
    {
        return hash('sha256', $reference.$amountInCents.$currency.config('payments.wompi.integrity_secret'));
    }

    /**
     * Event checksum: SHA256 of the values of signature.properties (in order, read from data),
     * then timestamp, then the events secret. Compared with signature.checksum (and the
     * X-Event-Checksum header when present).
     */
    public function verifyWebhookSignature(Request $request): bool
    {
        $event = json_decode($request->getContent(), true);
        $properties = $event['signature']['properties'] ?? null;
        $checksum = (string) ($event['signature']['checksum'] ?? '');
        if (! is_array($properties) || $checksum === '' || ! isset($event['timestamp']) || ! config('payments.wompi.events_secret')) {
            return false;
        }
        $concatenated = '';
        foreach ($properties as $path) {
            $concatenated .= (string) data_get($event['data'] ?? [], $path);
        }
        $expected = hash('sha256', $concatenated.$event['timestamp'].config('payments.wompi.events_secret'));
        $header = $request->header('X-Event-Checksum');

        return hash_equals($expected, strtolower($checksum)) && ($header === null || hash_equals($expected, strtolower($header)));
    }

    public function parseWebhookEvent(Request $request): ?array
    {
        $event = json_decode($request->getContent(), true);
        $tx = $event['data']['transaction'] ?? null;
        if (($event['event'] ?? null) !== 'transaction.updated' || ! is_array($tx) || empty($tx['reference'])) {
            return null;
        }
        $status = match ($tx['status'] ?? '') {
            'APPROVED' => 'APPROVED',
            'DECLINED' => 'REJECTED',
            'VOIDED' => 'VOIDED',
            'PENDING' => 'PENDING',
            default => 'ERROR',
        };

        return [
            // Wompi events carry no id; the checksum is unique per event and per delivery content.
            'event_id' => 'wompi:'.($event['signature']['checksum'] ?? hash('sha256', $request->getContent())),
            'event_type' => 'transaction.updated',
            'reference' => (string) $tx['reference'],
            'transaction_id' => (string) ($tx['id'] ?? ''),
            'status' => $status,
            'amount_minor' => (int) ($tx['amount_in_cents'] ?? 0),
            'currency' => (string) ($tx['currency'] ?? ''),
        ];
    }

    public function estimatedFee(int $amountMinor): int
    {
        $fee = config('payments.fee.wompi');

        return intdiv($amountMinor * $fee['percent_bp'], 10000) + $fee['fixed_minor'];
    }
}
