<?php

namespace Tests\Feature\Http;

use App\Support\Money;
use Illuminate\Support\Facades\DB;

class StudentsQrTopUpsTest extends HttpTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->user('admin@demo.comedor.test'));
    }

    private function studentId(string $code): int
    {
        return (int) $this->getJson('/pos/search?q='.$code)->json('0.id');
    }

    public function test_student_list_filters_and_profile(): void
    {
        $this->get('/students?balance=zero')->assertOk()->assertSee('D0020')->assertDontSee('D0002');
        $this->get('/students/'.$this->studentId('D0002'))->assertOk()->assertSee(__('students.movements', [], 'es'));
    }

    public function test_create_student_opens_its_account(): void
    {
        $this->post('/students', ['student_code' => 'n100', 'first_names' => '  ana   lucía ', 'last_names' => 'pérez',
            'grade_name' => '5°', 'active' => 1])->assertRedirect();
        $student = DB::selectOne("SELECT s.first_names, s.student_code, a.id AS account FROM students s JOIN accounts a ON a.student_id = s.id WHERE s.student_code = 'N100'");
        $this->assertSame('Ana Lucía', $student->first_names);
        $this->assertNotNull($student->account);
    }

    public function test_issue_shows_the_token_once_then_revoke(): void
    {
        $id = $this->studentId('D0002');
        $this->post("/students/{$id}/qr")->assertRedirect()->assertSessionHas('issued_qr_token');
        $token = session('issued_qr_token');
        $this->get("/students/{$id}")->assertSee(__('students.qr.shown_once', [], 'es'));
        $this->get("/students/{$id}")->assertDontSee(__('students.qr.shown_once', [], 'es'));

        // the new token works at the POS; the demo one does not any more
        $this->postJson('/pos/scan', ['token' => 'demo-qr-0002', 'key' => $this->key()])->assertJson(['code' => 'INVALID_TOKEN']);
        $this->postJson('/pos/scan', ['token' => $token, 'key' => $this->key()])->assertJson(['status' => 'ok']);

        $this->delete("/students/{$id}/qr", ['reason' => 'Lost planner'])->assertRedirect();
        $this->postJson('/pos/scan', ['token' => $token, 'key' => $this->key()])->assertJson(['code' => 'INVALID_TOKEN']);
    }

    public function test_sticker_sheet_issues_new_codes_for_the_grade(): void
    {
        $html = $this->post('/qr/stickers', ['grade' => 'Tercero', 'confirm' => 1])->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'class="sticker"'));   // D0002 and D0006 are in Tercero
        $this->post('/qr/stickers', ['grade' => 'Tercero'])->assertSessionHasErrors('confirm');
    }

    public function test_cash_top_up_is_approved_and_credited_once(): void
    {
        $id = $this->studentId('D0020');
        $account = DB::table('accounts')->where('student_id', $id)->value('id');
        $before = DB::table('top_ups')->where('account_id', $account)->where('status', 'APPROVED')->count();
        $form = ['student_id' => $id, 'quantity' => 10, 'channel' => 'CASH', 'form_key' => $this->key()];
        $receipt = $this->post('/top-ups', $form)->assertRedirect()->headers->get('Location');
        $this->post('/top-ups', $form)->assertRedirect($receipt);   // double submit: same receipt

        $this->get($receipt)->assertOk()->assertSee(__('app.statuses.APPROVED', [], 'es'));
        $this->assertSame($before + 1, DB::table('top_ups')->where('account_id', $account)->where('status', 'APPROVED')->count());
        $this->assertSame(10, (int) DB::table('v_account_balances')->where('student_id', $id)->value('balance_units'));
        $this->get($receipt.'.pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_quote_is_formatted_by_money(): void
    {
        $this->getJson('/top-ups/quote?quantity=10')->assertJson(['total' => Money::format(10 * 1200000, 'COP', 'es_CO')]);
    }
}
