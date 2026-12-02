<?php

namespace Tests\Feature\Http;

class PosTest extends HttpTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->user('till@demo.comedor.test'));
    }

    private function scan(array $body)
    {
        return $this->postJson('/pos/scan', $body + ['key' => $this->key()]);
    }

    public function test_a_valid_qr_records_the_meal(): void
    {
        $this->scan(['token' => 'demo-qr-0002'])->assertOk()
            ->assertJson(['status' => 'ok', 'title' => __('pos.titles.OK', [], 'es'), 'balance' => 17, 'served_today' => 1])
            ->assertJsonPath('student.code', 'D0002');
    }

    public function test_low_balance_is_flagged_and_the_guardian_alerted_once(): void
    {
        $this->scan(['token' => 'demo-qr-0003'])->assertJson(['status' => 'low', 'balance' => 2]);
        $this->assertSame(1, \DB::table('low_balance_alerts')->count());
    }

    public function test_no_balance(): void
    {
        $this->scan(['token' => 'demo-qr-0020'])->assertJson(['status' => 'error', 'code' => 'INSUFFICIENT_BALANCE',
            'title' => __('pos.titles.INSUFFICIENT_BALANCE', [], 'es')]);
    }

    public function test_already_had_lunch_today(): void
    {
        $this->scan(['token' => 'demo-qr-0004'])->assertJson(['status' => 'ok']);
        $this->scan(['token' => 'demo-qr-0004'])->assertJson(['status' => 'error', 'code' => 'ALREADY_CONSUMED_TODAY']);
    }

    public function test_invalid_qr(): void
    {
        $this->scan(['token' => 'not-a-token'])->assertJson(['status' => 'error', 'code' => 'INVALID_TOKEN',
            'message' => __('errors.INVALID_TOKEN', [], 'es')]);
    }

    public function test_a_retry_with_the_same_key_never_charges_twice(): void
    {
        $key = $this->key();
        $first = $this->postJson('/pos/scan', ['token' => 'demo-qr-0005', 'key' => $key])->json();
        $retry = $this->postJson('/pos/scan', ['token' => 'demo-qr-0005', 'key' => $key])->json();

        $this->assertFalse($first['was_duplicate']);
        $this->assertTrue($retry['was_duplicate']);
        $this->assertSame($first['movement_id'], $retry['movement_id']);
        $this->assertSame($first['balance'], $retry['balance']);
        $this->assertSame(1, $retry['served_today']);
    }

    public function test_manual_search_and_reverse_last(): void
    {
        $found = $this->getJson('/pos/search?q=D0006')->assertOk()->json();
        $this->assertSame('D0006', $found[0]['code']);

        $meal = $this->scan(['student_id' => $found[0]['id']])->assertJson(['status' => 'low'])->json();
        $this->postJson('/pos/reverse', ['movement_id' => $meal['movement_id'], 'reason' => 'Charged by mistake', 'key' => $this->key()])
            ->assertJson(['status' => 'reversed', 'balance' => 3, 'served_today' => 0]);
    }

    public function test_requests_without_key_are_rejected(): void
    {
        $this->postJson('/pos/scan', ['token' => 'demo-qr-0002'])->assertUnprocessable();
    }
}
