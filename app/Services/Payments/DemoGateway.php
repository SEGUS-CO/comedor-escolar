<?php

namespace App\Services\Payments;

use App\Models\GatewayPayment;
use Illuminate\Http\Request;

/**
 * Simulated gateway for presentations (PAYMENT_GATEWAY=demo). Its "checkout" is a page of this
 * application where the payment is approved or rejected; that page then builds a SIGNED webhook and
 * hands it to the same webhook pipeline a real gateway uses (gateway_events, idempotency,
 * fn_approve_top_up). No money moves.
 */
class DemoGateway implements PaymentGateway
{
    public const SIGNATURE_HEADER = 'X-Demo-Signature';

    public function code(): string
    {
        return 'demo';
    }

    public function supportedCurrencies(): array
    {
        return ['COP', 'USD', 'EUR', 'MXN', 'PEN', 'CLP', 'ARS', 'BRL', 'GTQ', 'CRC'];
    }

    public function supportsCurrency(string $currency): bool
    {
        return in_array($currency, $this->supportedCurrencies(), true);
    }

    public function checkoutUrl(GatewayPayment $payment, string $returnUrl): string
    {
        return route('payments.demo.show', ['reference' => $payment->reference]);
    }

    /** Body + signature of a simulated webhook. */
    public function buildWebhook(GatewayPayment $payment, string $status): array
    {
        $body = json_encode([
            'event_id' => 'demo-evt-'.bin2hex(random_bytes(8)),
            'type' => 'payment.updated',
            'payment' => [
                'reference' => $payment->reference,
                'transaction_id' => 'demo-tx-'.$payment->id,
                'status' => $status,
                'amount_minor' => (int) $payment->amount_minor,
                'currency' => $payment->currency_code,
            ],
        ], JSON_THROW_ON_ERROR);

        return [$body, hash_hmac('sha256', $body, (string) config('payments.demo.secret'))];
    }

    public function verifyWebhookSignature(Request $request): bool
    {
        $expected = hash_hmac('sha256', $request->getContent(), (string) config('payments.demo.secret'));

        return hash_equals($expected, (string) $request->header(self::SIGNATURE_HEADER));
    }

    public function parseWebhookEvent(Request $request): ?array
    {
        $data = json_decode($request->getContent(), true);
        $p = $data['payment'] ?? null;
        if (! is_array($p) || empty($data['event_id']) || empty($p['reference'])) {
            return null;
        }

        return [
            'event_id' => (string) $data['event_id'],
            'event_type' => (string) ($data['type'] ?? 'payment.updated'),
            'reference' => (string) $p['reference'],
            'transaction_id' => (string) ($p['transaction_id'] ?? ''),
            'status' => in_array($p['status'] ?? '', ['APPROVED', 'REJECTED', 'VOIDED', 'ERROR', 'PENDING'], true) ? $p['status'] : 'ERROR',
            'amount_minor' => (int) ($p['amount_minor'] ?? 0),
            'currency' => (string) ($p['currency'] ?? ''),
        ];
    }

    /** Same formula as Wompi, with the demo rates (so the per-school fee mode can be shown). */
    public function estimatedFee(int $amountMinor): int
    {
        $fee = config('payments.fee.demo');

        return intdiv($amountMinor * $fee['percent_bp'], 10000) + $fee['fixed_minor'];
    }
}
