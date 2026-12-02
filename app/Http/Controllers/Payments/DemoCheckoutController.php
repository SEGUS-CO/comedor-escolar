<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Models\GatewayPayment;
use App\Services\Payments\DemoGateway;
use App\Services\Payments\PaymentService;
use App\Support\DatabaseContext;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The simulated gateway's checkout page. Approving or rejecting builds a SIGNED webhook and runs it
 * through the same pipeline as a real gateway (PaymentService::handleWebhook).
 */
class DemoCheckoutController extends Controller
{
    public function show(string $reference): View
    {
        abort_unless(config('payments.gateway') === 'demo', 404);
        $payment = GatewayPayment::query()->where('gateway_code', 'demo')->where('reference', $reference)->firstOrFail();

        return view('payments.demo', ['payment' => $payment, 'amount' => Money::format((int) $payment->amount_minor, $payment->currency_code)]);
    }

    public function decide(Request $request, string $reference, DemoGateway $gateway, PaymentService $payments): RedirectResponse
    {
        abort_unless(config('payments.gateway') === 'demo', 404);
        $status = $request->validate(['decision' => ['required', Rule::in(['APPROVED', 'REJECTED'])]])['decision'];
        $payment = GatewayPayment::query()->where('gateway_code', 'demo')->where('reference', $reference)->firstOrFail();

        [$body, $signature] = $gateway->buildWebhook($payment, $status);
        $webhook = Request::create('/webhooks/demo', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_'.str_replace('-', '_', strtoupper(DemoGateway::SIGNATURE_HEADER)) => $signature,
        ], $body);

        // The webhook acts as the system user (as a real one would); give the guardian's context back after.
        $payments->handleWebhook('demo', $webhook);
        DatabaseContext::setUser((int) auth()->id());

        return redirect()->route('portal.payment', $reference);
    }
}
