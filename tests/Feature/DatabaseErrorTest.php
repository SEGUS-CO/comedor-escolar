<?php

namespace Tests\Feature;

use App\Support\DatabaseError;
use App\Support\SchoolTime;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The database raises codes (never prose); the application translates them.
 * Uses the demo seed loaded by scripts/test-db.sh (it only records meals BEFORE today).
 */
class DatabaseErrorTest extends TestCase
{
    use DatabaseTransactions;

    private function consume(string $studentCode, string $key): void
    {
        $id = DB::table('students')->where('student_code', $studentCode)->value('id');
        DB::select('SELECT * FROM fn_register_meal_consumption(?, ?)', [$id, $key]);
    }

    private function catch(callable $fn): QueryException
    {
        DB::statement('SAVEPOINT expect_error');
        try {
            $fn();
        } catch (QueryException $e) {
            DB::statement('ROLLBACK TO SAVEPOINT expect_error');

            return $e;
        }
        $this->fail('Expected a database error.');
    }

    public function test_already_consumed_today_is_a_code_translated_per_locale(): void
    {
        $this->actAsApplicationRole('DEMO', 'till@demo.comedor.test');
        $this->consume('D0004', 'phpunit-key-0001');
        $e = $this->catch(fn () => $this->consume('D0004', 'phpunit-key-0002'));
        $today = SchoolTime::today()->format(SchoolTime::DATE_FORMAT);

        $this->assertSame('ALREADY_CONSUMED_TODAY', DatabaseError::code($e));
        $this->assertSame(['date' => $today], DatabaseError::params($e));

        app()->setLocale('en');
        $this->assertSame("The student already had lunch on {$today}.", DatabaseError::message($e));
        app()->setLocale('es');
        $this->assertSame("El alumno ya registró su almuerzo del {$today}.", DatabaseError::message($e));
    }

    public function test_insufficient_balance_carries_the_balance(): void
    {
        $this->actAsApplicationRole('DEMO', 'till@demo.comedor.test');
        $e = $this->catch(fn () => $this->consume('D0020', 'phpunit-key-0003'));   // D0020 has 0 meals

        $this->assertSame('INSUFFICIENT_BALANCE', DatabaseError::code($e));
        app()->setLocale('es');
        $this->assertSame('Saldo insuficiente: al alumno le quedan 0 almuerzo(s).', DatabaseError::message($e));
    }

    public function test_money_functions_require_a_user(): void
    {
        $this->actAsApplicationRole('DEMO');
        $e = $this->catch(fn () => $this->consume('D0004', 'phpunit-key-0004'));

        $this->assertSame('NO_USER_CONTEXT', DatabaseError::code($e));
        app()->setLocale('en');
        $this->assertSame('No user is identified for this operation.', DatabaseError::message($e));
    }

    public function test_the_application_cannot_write_the_ledger_directly(): void
    {
        $this->actAsApplicationRole('DEMO', 'till@demo.comedor.test');
        $e = $this->catch(fn () => DB::table('account_movements')->insert([
            'school_id' => 1, 'account_id' => 1, 'student_id' => 1, 'movement_type' => 'ADJUSTMENT',
            'quantity_units' => 100, 'unit_price_minor' => 1, 'balance_after_units' => 0, 'account_sequence' => 0,
            'idempotency_key' => 'phpunit-direct-0001', 'reason' => 'should never be allowed',
        ]));

        $this->assertSame('42501', $e->getCode());          // permission denied
        $this->assertNull(DatabaseError::code($e));       // not a business error
    }

    public function test_invalid_qr_token(): void
    {
        $this->actAsApplicationRole('DEMO', 'till@demo.comedor.test');
        $e = $this->catch(fn () => DB::select('SELECT fn_resolve_qr_token(?)', ['not-a-real-token']));

        $this->assertSame('INVALID_TOKEN', DatabaseError::code($e));
    }

    public function test_ordinary_database_errors_are_not_business_errors(): void
    {
        $this->actAsApplicationRole();
        $e = $this->catch(fn () => DB::select('SELECT 1/0'));

        $this->assertNull(DatabaseError::code($e));
        $this->assertNull(DatabaseError::message($e));
    }

    public function test_every_code_raised_by_the_schema_has_a_translation(): void
    {
        $sql = implode("\n", array_map('file_get_contents', glob(base_path('db/migrations/*.sql'))));
        preg_match_all("/MESSAGE = '([A-Z_]+)'/", $sql, $m);
        $codes = array_unique($m[1]);

        $this->assertGreaterThan(25, count($codes));
        foreach (['en', 'es'] as $locale) {
            foreach ($codes as $code) {
                $this->assertNotSame("errors.{$code}", __("errors.{$code}", [], $locale), "Missing {$locale} translation for {$code}");
            }
        }
    }
}
