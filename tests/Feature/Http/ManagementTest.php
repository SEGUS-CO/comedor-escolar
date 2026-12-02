<?php

namespace Tests\Feature\Http;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class ManagementTest extends HttpTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->user('admin@demo.comedor.test'));
    }

    public function test_school_admin_creates_a_user_through_the_database_function(): void
    {
        $this->post('/settings/users', ['name' => 'Second Till', 'email' => 'Till2@Demo.Comedor.Test', 'role' => 'cashier'])->assertRedirect();
        $this->get('/settings/users')->assertSee('till2@demo.comedor.test');
        $this->post('/settings/users', ['name' => 'Second Till', 'email' => 'till2@demo.comedor.test', 'role' => 'cashier'])
            ->assertSessionHas('error_message', __('errors.ROLE_ALREADY_ASSIGNED', [], 'es'));
    }

    public function test_overlapping_price_is_refused_and_a_future_price_closes_the_current_one(): void
    {
        $this->post('/settings/prices', ['price' => '13.000', 'valid_from' => '2020-01-01'])
            ->assertSessionHas('error_message', __('settings.price_overlap', [], 'es'));
        $this->post('/settings/prices', ['price' => '13.000', 'valid_from' => '2030-01-01'])->assertSessionHas('status_message');
        $this->assertSame(['2030-01-01', null, 1300000], $this->lookup(fn () => [
            DB::table('meal_prices')->whereNull('valid_until')->value('valid_from'),
            DB::table('meal_prices')->where('valid_from', '2030-01-01')->value('valid_until'),
            (int) DB::table('meal_prices')->where('valid_from', '2030-01-01')->value('price_minor'),
        ]));
    }

    public function test_currency_cannot_change_once_money_exists(): void
    {
        $this->put('/settings/regional', ['currency_code' => 'USD', 'default_locale' => 'es', 'timezone' => 'America/Bogota',
            'low_balance_threshold_units' => 3, 'min_top_up_units' => 1])
            ->assertSessionHas('error_message', __('errors.CURRENCY_LOCKED', [], 'es'));
    }

    public function test_reports_and_excel_export(): void
    {
        $this->get('/reports?type=balances')->assertOk()->assertSee('D0020');
        $response = $this->get('/reports/export?type=balances');
        $response->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith('PK', $response->streamedContent());   // xlsx = zip
    }

    public function test_import_preview_blocks_errors_and_imports_valid_files(): void
    {
        $bad = UploadedFile::fake()->createWithContent('bad.csv', "código;nombres;apellidos;grado\nZ001;ana;;3°\n");
        $this->post('/students/import/preview', ['file' => $bad])->assertOk()->assertDontSee('name="token"', false);

        $good = UploadedFile::fake()->createWithContent('good.csv', "code,first_names,last_names,grade\nZ001,ana  maría,ruiz,3°\nD0002,Changed,Name,Tercero\n");
        $html = $this->post('/students/import/preview', ['file' => $good])->assertOk()->getContent();
        preg_match('/name="token" value="([^"]+)"/', $html, $m);
        $this->post('/students/import', ['token' => $m[1]])->assertRedirect(route('students.index'));

        $this->assertSame(['Ana María', 'Changed'], $this->lookup(fn () => [
            DB::table('students')->where('student_code', 'Z001')->value('first_names'),
            DB::table('students')->where('student_code', 'D0002')->value('first_names'),
        ]));
    }

    public function test_adjustment_is_idempotent_and_refund_needs_balance(): void
    {
        $id = (int) $this->lookup(fn () => DB::table('students')->where('student_code', 'D0002')->value('id'));
        $form = ['kind' => 'ADD', 'quantity' => 2, 'reason' => 'Missing meals', 'key' => $this->key()];
        $this->post("/students/{$id}/adjustments", $form)->assertRedirect();
        $this->post("/students/{$id}/adjustments", $form)->assertRedirect();
        $this->assertSame(1, $this->lookup(fn () => DB::table('account_movements')->where('student_id', $id)->where('movement_type', 'ADJUSTMENT')->count()));

        $this->post("/students/{$id}/adjustments", ['kind' => 'REFUND', 'quantity' => 500, 'reason' => 'Too much', 'key' => $this->key()])
            ->assertSessionHas('error_message', __('errors.INSUFFICIENT_BALANCE', ['balance' => 20, 'quantity' => -500], 'es'));
    }
}
