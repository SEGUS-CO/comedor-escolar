<?php

namespace Tests\Feature;

use App\Support\DatabaseError;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The database raises codes (never prose); the application translates them.
 * Uses the demo seed loaded by scripts/test-db.sh.
 */
class DatabaseErrorTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAsApplicationRole();
        $this->useSchool('DEMO');
    }

    private function consume(string $studentCode, string $key): void
    {
        $id = DB::table('students')->where('student_code', $studentCode)->value('id');
        // A fixed future date: the demo seed only records meals before "today".
        DB::select('SELECT * FROM fn_register_meal_consumption(?, ?, NULL, ?)', [$id, $key, '2027-03-01 17:30:00+00']);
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
        $this->consume('D0004', 'phpunit-key-0001');
        $e = $this->catch(fn () => $this->consume('D0004', 'phpunit-key-0002'));

        $this->assertSame('ALREADY_CONSUMED_TODAY', DatabaseError::code($e));
        $this->assertSame(['date' => '01/03/2027'], DatabaseError::params($e));

        app()->setLocale('en');
        $this->assertSame('The student already had lunch on 01/03/2027.', DatabaseError::message($e));
        app()->setLocale('es');
        $this->assertSame('El alumno ya registró su almuerzo del 01/03/2027.', DatabaseError::message($e));
    }

    public function test_insufficient_balance_carries_the_balance(): void
    {
        $e = $this->catch(fn () => $this->consume('D0020', 'phpunit-key-0003'));   // D0020 has 0 meals

        $this->assertSame('INSUFFICIENT_BALANCE', DatabaseError::code($e));
        app()->setLocale('es');
        $this->assertSame('Saldo insuficiente: al alumno le quedan 0 almuerzo(s).', DatabaseError::message($e));
    }

    public function test_invalid_qr_token(): void
    {
        $e = $this->catch(fn () => DB::select('SELECT fn_resolve_qr_token(?)', ['not-a-real-token']));

        $this->assertSame('INVALID_TOKEN', DatabaseError::code($e));
    }

    public function test_ordinary_database_errors_are_not_business_errors(): void
    {
        $e = $this->catch(fn () => DB::select('SELECT 1/0'));

        $this->assertNull(DatabaseError::code($e));
        $this->assertNull(DatabaseError::message($e));
    }

    public function test_every_code_raised_by_the_schema_has_a_translation(): void
    {
        $sql = file_get_contents(base_path('db/migrations/20261201000001_base-model.sql'));
        preg_match_all("/MESSAGE = '([A-Z_]+)'/", $sql, $m);
        $codes = array_unique($m[1]);

        $this->assertNotEmpty($codes);
        foreach (['en', 'es'] as $locale) {
            foreach ($codes as $code) {
                $this->assertNotSame("errors.{$code}", __("errors.{$code}", [], $locale), "Missing {$locale} translation for {$code}");
            }
        }
    }
}
