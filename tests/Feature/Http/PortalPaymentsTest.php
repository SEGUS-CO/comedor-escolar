<?php

namespace Tests\Feature\Http;

use App\Models\GatewayPayment;
use App\Services\Payments\DemoGateway;
use Illuminate\Support\Facades\DB;

class PortalPaymentsTest extends HttpTestCase
{
    private array $mine;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.gateway' => 'demo']);
        // guardian01's students, read as the test superuser before acting as the application
        DB::statement('RESET ROLE');
        $this->mine = DB::table('student_guardians as sg')->join('guardians as g', 'g.id', '=', 'sg.guardian_id')
            ->join('users as u', 'u.id', '=', 'g.user_id')->where('u.email', 'guardian01@demo.comedor.test')
            ->pluck('sg.student_id')->all();
        DB::statement('SET LOCAL ROLE comedor_app');
        $this->actingAs($this->user('guardian01@demo.comedor.test'));
    }

    private function balance(int $studentId): int
    {
        DB::statement('RESET ROLE');
        $b = (int) DB::table('v_account_balances')->where('student_id', $studentId)->value('balance_units');
        DB::statement('SET LOCAL ROLE comedor_app');

        return $b;
    }

    private function startPayment(int $studentId, int $quantity = 10): string
    {
        $location = $this->post("/portal/students/{$studentId}/buy", ['quantity' => $quantity])->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('/pay/demo/', $location);

        return basename($location);
    }

    public function test_guardian_lands_on_portal_and_sees_only_their_students(): void
    {
        $this->get('/home')->assertRedirect(route('portal.index'));
        $html = $this->get('/portal')->assertOk()->getContent();
        foreach ($this->mine as $id) {
            $this->get("/portal/students/{$id}")->assertOk();
        }
        $this->assertNotEmpty($this->mine);

        DB::statement('RESET ROLE');
        $other = DB::table('students')->whereNotIn('id', $this->mine)->value('id');
        DB::statement('SET LOCAL ROLE comedor_app');
        $this->get("/portal/students/{$other}")->assertNotFound();
        $this->post("/portal/students/{$other}/buy", ['quantity' => 10])->assertNotFound();
        $this->assertStringContainsString(__('portal.buy', [], 'es'), $html);
    }

    public function test_demo_payment_approved_credits_the_meals(): void
    {
        $id = $this->mine[0];
        $before = $this->balance($id);
        $reference = $this->startPayment($id, 10);
        $this->get("/pay/demo/{$reference}")->assertOk()->assertSee(__('payments.demo.title', [], 'es'));
        $this->post("/pay/demo/{$reference}", ['decision' => 'APPROVED'])->assertRedirect(route('portal.payment', $reference));

        $this->get(route('portal.payment', $reference))->assertSee(__('portal.payment_status.APPROVED', [], 'es'));
        $this->assertSame($before + 10, $this->balance($id));
    }

    public function test_demo_payment_rejected_credits_nothing(): void
    {
        $id = $this->mine[0];
        $before = $this->balance($id);
        $reference = $this->startPayment($id, 10);
        $this->post("/pay/demo/{$reference}", ['decision' => 'REJECTED']);

        $this->get(route('portal.payment', $reference))->assertSee(__('portal.payment_status.REJECTED', [], 'es'));
        $this->assertSame($before, $this->balance($id));
    }

    public function test_a_repeated_webhook_is_processed_once(): void
    {
        $id = $this->mine[0];
        $before = $this->balance($id);
        $reference = $this->startPayment($id, 5);
        $payment = GatewayPayment::query()->where('reference', $reference)->firstOrFail();
        [$body, $signature] = app(DemoGateway::class)->buildWebhook($payment, 'APPROVED');

        $send = fn () => $this->call('POST', '/webhooks/demo', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_DEMO_SIGNATURE' => $signature], $body);
        $send()->assertOk()->assertJson(['result' => 'processed']);
        $send()->assertOk()->assertJson(['result' => 'duplicate']);
        $this->assertSame($before + 5, $this->balance($id));
    }

    public function test_a_webhook_with_a_bad_signature_is_stored_but_not_processed(): void
    {
        $id = $this->mine[0];
        $before = $this->balance($id);
        $payment = GatewayPayment::query()->where('reference', $this->startPayment($id, 5))->firstOrFail();
        [$body] = app(DemoGateway::class)->buildWebhook($payment, 'APPROVED');

        $this->call('POST', '/webhooks/demo', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_DEMO_SIGNATURE' => 'forged'], $body)
            ->assertStatus(401);
        $this->assertSame($before, $this->balance($id));
    }

    public function test_minimum_purchase_is_enforced(): void
    {
        DB::statement('RESET ROLE');
        DB::table('schools')->where('code', 'DEMO')->update(['min_top_up_units' => 5]);
        DB::statement('SET LOCAL ROLE comedor_app');
        $this->post("/portal/students/{$this->mine[0]}/buy", ['quantity' => 2])->assertSessionHasErrors('quantity');
    }
}
