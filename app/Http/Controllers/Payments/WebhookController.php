<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /webhooks/{gateway}: no session, no CSRF; authenticity comes from the gateway signature. */
class WebhookController extends Controller
{
    public function __invoke(Request $request, string $gateway, PaymentService $payments): JsonResponse
    {
        abort_unless(in_array($gateway, ['demo', 'wompi'], true), 404);
        [$status, $body] = $payments->handleWebhook($gateway, $request);

        return response()->json($body, $status);
    }
}
