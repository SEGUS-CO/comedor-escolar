<?php

namespace Tests\Feature\Http;

use App\Services\Qr\QrTokenService;
use Illuminate\Support\Facades\DB;

/** Reprint (same token, qr_tokens.print) versus reissue (new token, qr_tokens.manage). */
class QrStickersTest extends HttpTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->user('admin@demo.comedor.test'));
    }

    private function studentId(string $code): int
    {
        return (int) $this->lookup(fn () => DB::table('students')->where('student_code', $code)->value('id'));
    }

    /** @return object{hash:string, token:?string, count:int} the active token, read as superuser */
    private function active(int $studentId): object
    {
        return $this->lookup(fn () => (object) [
            'hash' => DB::selectOne("SELECT encode(token_hash, 'hex') AS h FROM student_qr_tokens WHERE student_id = ? AND revoked_at IS NULL", [$studentId])?->h,
            'token' => app(QrTokenService::class)->activeTokens([$studentId])->first()?->token,
            'count' => DB::table('student_qr_tokens')->where('student_id', $studentId)->count(),
        ]);
    }

    private function reissue(int $id): void
    {
        $this->post("/students/{$id}/qr", ['reason' => 'Lost planner', 'confirm' => 1])->assertRedirect("/students/{$id}")
            ->assertSessionHas('status_message', __('qr.reissued', [], 'es'));
    }

    public function test_reprint_does_not_change_the_token_or_its_hash(): void
    {
        $id = $this->studentId('D0002');
        $this->reissue($id);
        $before = $this->active($id);
        $this->assertNotNull($before->token);

        foreach ([1, 2] as $_) {
            $html = $this->post('/qr/stickers', ['students' => [$id]])->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'class="sticker"'));
        }
        $after = $this->active($id);
        $this->assertSame($before->hash, $after->hash);
        $this->assertSame($before->token, $after->token);
        $this->assertSame($before->count, $after->count);   // no token was created or revoked
        $this->postJson('/pos/scan', ['token' => $after->token, 'key' => $this->key()])->assertJson(['status' => 'ok']);
    }

    public function test_reissue_invalidates_the_previous_token(): void
    {
        $id = $this->studentId('D0002');
        $this->post("/students/{$id}/qr", ['reason' => 'Stolen'])->assertSessionHasErrors('confirm');   // confirmation required
        $this->reissue($id);
        $first = $this->active($id);
        $this->reissue($id);
        $second = $this->active($id);

        $this->assertNotSame($first->hash, $second->hash);
        $this->postJson('/pos/scan', ['token' => 'demo-qr-0002', 'key' => $this->key()])->assertJson(['code' => 'INVALID_TOKEN']);
        $this->postJson('/pos/scan', ['token' => $first->token, 'key' => $this->key()])->assertJson(['code' => 'INVALID_TOKEN']);
        $this->postJson('/pos/scan', ['token' => $second->token, 'key' => $this->key()])->assertJson(['status' => 'ok']);
        $this->assertStringStartsWith(QrTokenService::REISSUE_PREFIX, $this->lookup(fn () => DB::table('student_qr_tokens')
            ->where('student_id', $id)->whereNotNull('revoked_at')->orderByDesc('id')->value('revocation_reason')));
    }

    public function test_a_token_issued_before_the_ciphertext_must_be_reissued_to_print(): void
    {
        $id = $this->studentId('D0002');   // the test seed stores only the hash of demo-qr-0002
        $html = $this->post('/qr/stickers', ['students' => [$id]])->assertOk()->getContent();
        $this->assertSame(0, substr_count($html, 'class="sticker"'));
        $this->assertStringContainsString(e(__('qr.stickers.needs_reissue', [], 'es')), $html);
        $this->get("/students/{$id}")->assertSee(__('students.qr.needs_reissue', [], 'es'));
        // nothing was invalidated
        $this->postJson('/pos/scan', ['token' => 'demo-qr-0002', 'key' => $this->key()])->assertJson(['status' => 'ok']);
    }

    public function test_printing_issues_a_first_token_only_to_students_without_one(): void
    {
        $id = $this->studentId('D0006');
        $this->delete("/students/{$id}/qr", ['reason' => 'Left the school'])->assertRedirect();
        $html = $this->post('/qr/stickers', ['students' => [$id]])->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'class="sticker"'));
        $this->assertNotNull($this->active($id)->token);
    }

    public function test_selection_and_start_position(): void
    {
        $a = $this->studentId('D0002');
        $b = $this->studentId('D0006');
        $this->reissue($a);
        $this->reissue($b);
        $this->get('/qr/stickers?'.http_build_query(['students' => [$a, $b]]))->assertOk()
            ->assertSee(trans_choice('qr.stickers.selected', 2, ['count' => 2], 'es'));

        $html = $this->post('/qr/stickers', ['students' => [$a, $b], 'start_row' => 2, 'start_column' => 3])->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'class="sticker"'));
        $this->assertSame(5, substr_count($html, '<div></div>'));   // row 1 (3) + two cells of row 2 skipped
        $this->post('/qr/stickers', ['students' => [$a], 'start_row' => 99])->assertSessionHasErrors('start_row');
    }

    public function test_reissuing_a_whole_grade_needs_a_double_confirmation(): void
    {
        $this->get('/qr/reissue?grade=Tercero')->assertOk()->assertSee(__('qr.reissue.stops_working', [], 'es'))
            ->assertSee('D0002')->assertSee('D0006');
        $this->post('/qr/reissue', ['grade' => 'Tercero', 'reason' => 'Planners stolen', 'confirm' => 1])
            ->assertSessionHasErrors('confirm_grade');
        $this->post('/qr/reissue', ['grade' => 'Tercero', 'reason' => 'Planners stolen', 'confirm' => 1, 'confirm_grade' => 'Cuarto'])
            ->assertSessionHasErrors('confirm_grade');

        $this->post('/qr/reissue', ['grade' => 'Tercero', 'reason' => 'Planners stolen', 'confirm' => 1, 'confirm_grade' => 'Tercero'])
            ->assertRedirect()->assertSessionHas('status_message', trans_choice('qr.reissued_many', 2, ['count' => 2], 'es'));
        $this->postJson('/pos/scan', ['token' => 'demo-qr-0002', 'key' => $this->key()])->assertJson(['code' => 'INVALID_TOKEN']);
        $this->assertNotNull($this->active($this->studentId('D0006'))->token);
    }

    public function test_reissuing_a_selection_needs_one_confirmation(): void
    {
        $a = $this->studentId('D0002');
        $this->post('/qr/reissue', ['students' => [$a], 'reason' => 'Lost'])->assertSessionHasErrors(['reason', 'confirm']);
        $this->post('/qr/reissue', ['students' => [$a], 'reason' => 'Lost planner', 'confirm' => 1])->assertRedirect();
        $this->postJson('/pos/scan', ['token' => 'demo-qr-0002', 'key' => $this->key()])->assertJson(['code' => 'INVALID_TOKEN']);
    }

    public function test_a_user_who_may_only_print_cannot_reissue(): void
    {
        $id = $this->studentId('D0002');
        $this->reissue($id);
        $hash = $this->active($id)->hash;

        // Give cashiers qr_tokens.print (only inside this test's transaction).
        $this->lookup(fn () => DB::insert("INSERT INTO role_permissions (role_id, permission_id)
            SELECT r.id, p.id FROM roles r, permissions p WHERE r.code = 'cashier' AND p.code = 'qr_tokens.print'"));
        $this->actingAs($this->user('till@demo.comedor.test'));

        $this->post('/qr/stickers', ['students' => [$id]])->assertOk();
        $this->post("/students/{$id}/qr", ['reason' => 'Lost planner', 'confirm' => 1])->assertForbidden();
        $this->get('/qr/reissue?grade=Tercero')->assertForbidden();
        $this->post('/qr/reissue', ['students' => [$id], 'reason' => 'Lost planner', 'confirm' => 1])->assertForbidden();
        $this->delete("/students/{$id}/qr", ['reason' => 'Lost planner'])->assertForbidden();
        $this->assertSame($hash, $this->active($id)->hash);
    }

    public function test_without_print_permission_the_sheet_is_forbidden(): void
    {
        $this->actingAs($this->user('till@demo.comedor.test'));
        $this->get('/qr/stickers')->assertForbidden();
        $this->post('/qr/stickers', ['grade' => 'Tercero'])->assertForbidden();
    }
}
