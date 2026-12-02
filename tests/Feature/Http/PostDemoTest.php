<?php

namespace Tests\Feature\Http;

use App\Models\GatewayPayment;
use App\Services\Payments\DemoGateway;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Post-demo decisions: transfers, reversal rule, gateway fee mode, shortcuts, treasurer permissions. */
class PostDemoTest extends HttpTestCase
{
    private function studentId(string $code): int
    {
        return (int) $this->lookup(fn () => DB::table('students')->where('student_code', $code)->value('id'));
    }

    private function balance(int $studentId): int
    {
        return (int) $this->lookup(fn () => DB::table('v_account_balances')->where('student_id', $studentId)->value('balance_units'));
    }

    /** A treasurer account (the test seed has none), created as superuser inside the test transaction. */
    private function treasurer(): void
    {
        $this->lookup(function () {
            $id = DB::table('users')->insertGetId(['name' => 'Demo Treasurer', 'email' => 'treasury@demo.comedor.test',
                'password' => bcrypt(self::PASSWORD), 'active' => true]);
            DB::insert("INSERT INTO user_roles (user_id, role_id, role_is_platform, school_id)
                SELECT ?, r.id, false, s.id FROM roles r, schools s WHERE r.code = 'treasurer' AND s.code = 'DEMO'", [$id]);
        });
        $this->actingAs($this->user('treasury@demo.comedor.test'));
    }

    // ── Transfers ──

    public function test_a_transfer_needs_a_reference_and_always_stays_pending(): void
    {
        Storage::fake('local');
        $this->actingAs($this->user('admin@demo.comedor.test'));   // the admin may approve, yet a transfer waits
        $id = $this->studentId('D0019');
        $before = $this->balance($id);

        $form = ['student_id' => $id, 'quantity' => 10, 'channel' => 'TRANSFER', 'form_key' => $this->key()];
        $this->post('/top-ups', $form)->assertSessionHasErrors('transfer_reference');
        $this->post('/top-ups', ['channel' => 'CASH', 'transfer_reference' => 'BANK-1'] + $form)->assertSessionHasErrors('transfer_reference');

        $receipt = UploadedFile::fake()->create('proof.pdf', 120, 'application/pdf');
        $this->post('/top-ups', $form + ['transfer_reference' => 'BANCO-123456', 'receipt' => $receipt])->assertRedirect()
            ->assertSessionHas('status_message', __('top_ups.transfer.pending', [], 'es'));
        $topUp = $this->lookup(fn () => DB::table('top_ups')->where('transfer_reference', 'BANCO-123456')->first());
        $this->assertSame('PENDING', $topUp->status);
        $this->assertSame($before, $this->balance($id));
        Storage::disk('local')->assertExists($topUp->receipt_path);
        $this->assertStringStartsWith('transfer-receipts/', $topUp->receipt_path);

        $this->get('/top-ups/transfers')->assertOk()->assertSee('BANCO-123456');
        $this->get("/top-ups/{$topUp->id}/transfer-receipt")->assertOk();
    }

    public function test_treasury_approves_or_rejects_a_transfer_and_a_cashier_cannot(): void
    {
        $this->actingAs($this->user('till@demo.comedor.test'));
        $id = $this->studentId('D0019');
        $before = $this->balance($id);
        $base = ['student_id' => $id, 'quantity' => 5, 'channel' => 'TRANSFER'];
        $this->post('/top-ups', $base + ['transfer_reference' => 'NEQUI-1', 'form_key' => $this->key()])->assertRedirect();
        $this->post('/top-ups', $base + ['transfer_reference' => 'NEQUI-2', 'form_key' => $this->key()])->assertRedirect();
        [$t1, $t2] = $this->lookup(fn () => [DB::table('top_ups')->where('transfer_reference', 'NEQUI-1')->value('id'),
            DB::table('top_ups')->where('transfer_reference', 'NEQUI-2')->value('id')]);

        // the cashier has top_ups.approve (cash), but a transfer needs top_ups.verify_transfers
        $this->get('/top-ups/transfers')->assertForbidden();
        $this->post("/top-ups/{$t1}/approve")->assertForbidden();
        $this->post("/top-ups/{$t1}/reject", ['rejection_reason' => 'Not in the bank'])->assertForbidden();
        $this->assertSame($before, $this->balance($id));

        $this->treasurer();
        $this->post("/top-ups/{$t1}/approve")->assertRedirect('/top-ups/transfers');
        $this->assertSame($before + 5, $this->balance($id));
        $this->post("/top-ups/{$t2}/reject", ['rejection_reason' => 'x'])->assertSessionHasErrors('rejection_reason');
        $this->post("/top-ups/{$t2}/reject", ['rejection_reason' => 'Not found in the bank statement'])->assertRedirect('/top-ups/transfers');
        $this->assertSame($before + 5, $this->balance($id));

        $rows = $this->lookup(fn () => DB::table('top_ups')->whereIn('id', [$t1, $t2])->orderBy('id')->get());
        $this->assertSame(['APPROVED', 'REJECTED'], $rows->pluck('status')->all());
        $this->assertNotNull($rows[0]->reviewed_by);
        $this->assertSame('Not found in the bank statement', $rows[1]->rejection_reason);
        $this->get('/top-ups/transfers')->assertOk()->assertSee(__('top_ups.transfer.none', [], 'es'));
    }

    public function test_cash_is_still_approved_at_once(): void
    {
        $this->actingAs($this->user('till@demo.comedor.test'));
        $id = $this->studentId('D0019');
        $before = $this->balance($id);
        $this->post('/top-ups', ['student_id' => $id, 'quantity' => 3, 'channel' => 'CASH', 'form_key' => $this->key()])
            ->assertSessionHas('status_message', __('top_ups.approved', [], 'es'));
        $this->assertSame($before + 3, $this->balance($id));
    }

    // ── Reversal rule (HTTP) ──

    public function test_a_cashier_cannot_reverse_a_meal_recorded_by_someone_else(): void
    {
        $this->actingAs($this->user('admin@demo.comedor.test'));
        $meal = $this->postJson('/pos/scan', ['token' => 'demo-qr-0004', 'key' => $this->key()])->assertJson(['status' => 'ok'])->json();

        $this->actingAs($this->user('till@demo.comedor.test'));
        $this->postJson('/pos/reverse', ['movement_id' => $meal['movement_id'], 'reason' => 'Not mine', 'key' => $this->key()])
            ->assertJson(['status' => 'error', 'code' => 'REVERSAL_ONLY_OWN']);

        $own = $this->postJson('/pos/scan', ['token' => 'demo-qr-0005', 'key' => $this->key()])->assertJsonPath('code', null)->json();
        $this->postJson('/pos/reverse', ['movement_id' => $own['movement_id'], 'reason' => 'Wrong student', 'key' => $this->key()])
            ->assertJson(['status' => 'reversed']);
    }

    // ── Gateway commission per school ──

    public function test_guardian_pays_the_commission_when_the_school_says_so(): void
    {
        config(['payments.gateway' => 'demo', 'payments.fee.demo' => ['percent_bp' => 265, 'fixed_minor' => 70000]]);
        $this->actingAs($this->user('admin@demo.comedor.test'));
        $this->put('/settings/payments', ['gateway_fee_mode' => 'GUARDIAN_PAYS', 'defaults' => 1])->assertRedirect('/settings/payments');

        $student = $this->lookup(fn () => DB::table('student_guardians as sg')->join('guardians as g', 'g.id', '=', 'sg.guardian_id')
            ->join('users as u', 'u.id', '=', 'g.user_id')->where('u.email', 'guardian01@demo.comedor.test')->value('sg.student_id'));
        $before = $this->balance($student);
        $this->actingAs($this->user('guardian01@demo.comedor.test'));
        $this->get("/portal/students/{$student}/buy")->assertOk()->assertSee(__('portal.fee_guardian', [], 'es'));

        $location = $this->post("/portal/students/{$student}/buy", ['quantity' => 10])->assertRedirect()->headers->get('Location');
        $payment = GatewayPayment::query()->where('reference', basename($location))->firstOrFail();
        $meals = (int) $this->lookup(fn () => DB::table('top_ups')->where('id', $payment->top_up_id)->value('total_amount_minor'));

        $this->assertSame($meals + (int) $payment->fee_minor, (int) $payment->amount_minor);
        $this->assertGreaterThan(0, (int) $payment->fee_minor);
        // after the gateway takes its commission on the charged amount, the school still gets the meals
        $this->assertGreaterThanOrEqual($meals, (int) $payment->amount_minor - app(DemoGateway::class)->estimatedFee((int) $payment->amount_minor));

        $this->post('/pay/demo/'.$payment->reference, ['decision' => 'APPROVED'])->assertRedirect();
        $this->assertSame($before + 10, $this->balance($student));
    }

    public function test_by_default_the_school_absorbs_the_commission(): void
    {
        config(['payments.gateway' => 'demo']);
        $student = $this->lookup(fn () => DB::table('student_guardians as sg')->join('guardians as g', 'g.id', '=', 'sg.guardian_id')
            ->join('users as u', 'u.id', '=', 'g.user_id')->where('u.email', 'guardian01@demo.comedor.test')->value('sg.student_id'));
        $this->actingAs($this->user('guardian01@demo.comedor.test'));
        $location = $this->post("/portal/students/{$student}/buy", ['quantity' => 10])->headers->get('Location');
        $payment = GatewayPayment::query()->where('reference', basename($location))->firstOrFail();
        $this->assertSame(0, (int) $payment->fee_minor);
        $this->assertSame((int) $this->lookup(fn () => DB::table('top_ups')->where('id', $payment->top_up_id)->value('total_amount_minor')),
            (int) $payment->amount_minor);
    }

    // ── Shortcuts per school ──

    public function test_school_shortcuts_are_editable(): void
    {
        $this->actingAs($this->user('admin@demo.comedor.test'));
        $this->put('/settings/payments', ['gateway_fee_mode' => 'SCHOOL_ABSORBS', 'shortcuts' => [
            ['label' => 'Semana', 'kind' => 'UNITS', 'units' => 5],
            ['label' => 'Quincena', 'kind' => 'UNITS', 'units' => 10],
            ['label' => 'Lo que queda del mes', 'kind' => 'REST_OF_MONTH', 'units' => ''],
            ['label' => '', 'kind' => 'UNITS', 'units' => ''],   // empty row: ignored
        ]])->assertRedirect();
        $stored = $this->lookup(fn () => json_decode(DB::table('schools')->where('code', 'DEMO')->value('top_up_shortcuts'), true));
        $this->assertEquals([['label' => 'Semana', 'units' => 5], ['label' => 'Quincena', 'units' => 10],
            ['label' => 'Lo que queda del mes', 'kind' => 'REST_OF_MONTH']], $stored);

        $this->get('/top-ups/create')->assertOk()->assertSee('Semana (5)')->assertSee('Quincena (10)');
        $this->put('/settings/payments', ['gateway_fee_mode' => 'SCHOOL_ABSORBS', 'shortcuts' => [['kind' => 'UNITS', 'units' => 0]]])
            ->assertSessionHasErrors('shortcuts.0.units');
    }

    // ── Role permissions ──

    public function test_treasurer_and_cashier_permissions(): void
    {
        $this->actingAs($this->user('till@demo.comedor.test'));
        $this->get('/reports/export?type=consumptions')->assertForbidden();
        $this->get('/settings/payments')->assertForbidden();
        $this->get('/settings/regional')->assertForbidden();

        $this->treasurer();
        $this->get('/reports/export?type=consumptions')->assertOk();
        $this->postJson('/pos/scan', ['token' => 'demo-qr-0006', 'key' => $this->key()])->assertForbidden();
        $this->get('/settings/payments')->assertForbidden();
    }
}
