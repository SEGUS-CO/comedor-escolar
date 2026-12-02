<?php

namespace App\Services\Payments;

use App\Models\GatewayPayment;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Student;
use App\Models\TopUp;
use App\Support\CurrentSchool;
use App\Support\DatabaseContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Online top-ups: start a payment, and process gateway webhooks (ARCHITECTURE §8). */
class PaymentService
{
    public function gateway(?string $code = null): PaymentGateway
    {
        return match ($code ?? config('payments.gateway')) {
            'demo' => app(DemoGateway::class),
            'wompi' => app(WompiGateway::class),
            default => throw new InvalidArgumentException('Unknown payment gateway.'),
        };
    }

    /**
     * What the guardian pays for meals worth $mealsMinor. SCHOOL_ABSORBS: exactly the meals (the fee is
     * informational). GUARDIAN_PAYS: the smallest amount whose commission still leaves the school the
     * full value of the meals (gross-up), so `charged - fee(charged) >= meals`.
     *
     * @return array{meals: int, fee: int, charged: int, guardian_pays: bool}
     */
    public function amounts(School $school, int $mealsMinor): array
    {
        $gateway = $this->gateway();
        if ($school->gateway_fee_mode !== School::FEE_GUARDIAN_PAYS || $mealsMinor <= 0) {
            return ['meals' => $mealsMinor, 'fee' => $mealsMinor > 0 ? $gateway->estimatedFee($mealsMinor) : 0,
                'charged' => $mealsMinor, 'guardian_pays' => false];
        }
        $charged = $mealsMinor;
        for ($i = 0; $i < 50; $i++) {   // fixed point of c = meals + fee(c); converges geometrically
            $next = $mealsMinor + $gateway->estimatedFee($charged);
            if ($next === $charged) {
                break;
            }
            $charged = $next;
        }
        while ($charged - $gateway->estimatedFee($charged) < $mealsMinor) {
            $charged++;
        }

        return ['meals' => $mealsMinor, 'fee' => $charged - $mealsMinor, 'charged' => $charged, 'guardian_pays' => true];
    }

    /** Creates the PENDING top-up (channel GATEWAY) and its gateway payment, in one transaction. */
    public function start(Student $student, Guardian $guardian, int $quantity): GatewayPayment
    {
        $school = app(CurrentSchool::class)->get();
        $gateway = $this->gateway();

        return DB::transaction(function () use ($student, $guardian, $quantity, $school, $gateway) {
            $topUp = TopUp::query()->create([
                'school_id' => $school->id,
                'account_id' => $student->account->id,
                'guardian_id' => $guardian->id,
                'channel' => 'GATEWAY',
                'quantity_units' => $quantity,
            ])->fresh();
            $amounts = $this->amounts($school, (int) $topUp->total_amount_minor);

            return GatewayPayment::query()->create([
                'school_id' => $school->id,
                'top_up_id' => $topUp->id,
                'gateway_code' => $gateway->code(),
                'reference' => 'CE-'.$school->id.'-'.$topUp->id.'-'.Str::upper(Str::random(6)),
                'currency_code' => $topUp->currency_code,
                'amount_minor' => $amounts['charged'],
                'fee_minor' => $amounts['guardian_pays'] ? $amounts['fee'] : 0,
            ])->fresh();
        });
    }

    /**
     * Processes a webhook. Returns [http status, body]. Safe to call many times with the same event.
     *
     * @return array{0:int, 1:array<string, mixed>}
     */
    public function handleWebhook(string $gatewayCode, Request $request): array
    {
        $gateway = $this->gateway($gatewayCode);
        $event = $gateway->parseWebhookEvent($request);
        if ($event === null) {
            return [400, ['result' => 'unrecognised']];
        }
        $signatureValid = $gateway->verifyWebhookSignature($request);

        // Webhooks arrive without a school: resolve it from the payment reference.
        $schoolId = DB::selectOne('SELECT fn_gateway_payment_school(?, ?) AS id', [$gateway->code(), $event['reference']])->id;
        if ($schoolId === null) {
            Log::warning('Payment webhook for an unknown reference', ['gateway' => $gateway->code(), 'reference' => $event['reference']]);

            return [200, ['result' => 'unknown_reference']];
        }
        DatabaseContext::setSchool((int) $schoolId);
        DatabaseContext::setUser((int) DB::selectOne('SELECT fn_system_user_id() AS id')->id);
        DatabaseContext::setAudit('system:'.$gateway->code(), $request->ip(), $request->userAgent());

        return DB::transaction(function () use ($gateway, $event, $signatureValid, $request, $schoolId) {
            $payment = GatewayPayment::query()->where('gateway_code', $gateway->code())->where('reference', $event['reference'])->lockForUpdate()->firstOrFail();

            // Idempotency: the same event is stored (and processed) only once.
            $eventId = DB::selectOne(
                'INSERT INTO gateway_events (school_id, gateway_payment_id, gateway_code, event_id, event_type, signature_valid, payload)
                 VALUES (?, ?, ?, ?, ?, ?, ?::jsonb) ON CONFLICT (gateway_code, event_id) DO NOTHING RETURNING id',
                [$schoolId, $payment->id, $gateway->code(), $event['event_id'], $event['event_type'], $signatureValid ? 'true' : 'false',
                    $request->getContent()]
            )?->id;
            if ($eventId === null) {
                return [200, ['result' => 'duplicate']];
            }
            if (! $signatureValid) {
                return [401, ['result' => 'invalid_signature']];   // stored for investigation, never processed
            }

            $error = $this->apply($payment, $event);
            DB::update('UPDATE gateway_events SET processed_at = now(), processing_error = ? WHERE id = ?', [$error, $eventId]);

            return [200, ['result' => $error === null ? 'processed' : 'not_applied', 'error' => $error]];
        });
    }

    /** Applies the event to the payment and its top-up. Returns an error code or null. */
    private function apply(GatewayPayment $payment, array $event): ?string
    {
        $topUp = TopUp::query()->findOrFail($payment->top_up_id);
        $payment->fill(['gateway_transaction_id' => $event['transaction_id'] ?: $payment->gateway_transaction_id,
            'last_gateway_response' => $event]);

        if ($event['status'] === 'APPROVED') {
            if ($event['amount_minor'] !== (int) $payment->amount_minor || $event['currency'] !== $payment->currency_code) {
                $payment->fill(['status' => 'ERROR', 'status_changed_at' => now()])->save();

                return 'AMOUNT_MISMATCH';   // never credit a different amount
            }
            $payment->fill(['status' => 'APPROVED', 'status_changed_at' => now()])->save();
            DB::selectOne('SELECT * FROM fn_approve_top_up(?, ?)', [$topUp->id, $payment->gateway_code.':'.($event['transaction_id'] ?: $payment->reference)]);

            return null;
        }
        if (in_array($event['status'], ['REJECTED', 'VOIDED', 'ERROR'], true)) {
            $payment->fill(['status' => $event['status'], 'status_changed_at' => now()])->save();
            if ($topUp->status === 'PENDING') {
                $topUp->update(['status' => 'REJECTED']);
            }
        }

        return null;   // PENDING: nothing to do yet
    }
}
