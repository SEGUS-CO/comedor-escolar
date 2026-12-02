<?php

namespace Tests;

use App\Models\School;
use App\Support\CurrentSchool;
use App\Support\Money;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /**
     * Run the rest of the test as comedor_app (the real application role: RLS applies, no direct
     * writes to the ledger), optionally inside a school and as a user.
     *
     * Must be called inside the test transaction (DatabaseTransactions), so it is undone with it.
     * The test runner connects as a superuser only to be able to do this: ids are looked up BEFORE
     * switching role, because under RLS nothing is visible without a context.
     */
    protected function actAsApplicationRole(?string $schoolCode = null, ?string $userEmail = null): ?School
    {
        if (! str_contains((string) DB::connection()->getDatabaseName(), 'test')) {
            $this->fail('Database tests must run against a throwaway *test* database: use `composer test`.');
        }

        DB::statement('RESET ROLE');   // re-entrant: look the ids up as the connecting superuser

        $schoolId = $schoolCode === null ? null : DB::table('schools')->where('code', $schoolCode)->value('id');
        $userId = $userEmail === null ? null : DB::table('users')->where('email', $userEmail)->value('id');
        if (($schoolCode !== null && $schoolId === null) || ($userEmail !== null && $userId === null)) {
            $this->fail("Unknown school [{$schoolCode}] or user [{$userEmail}] in the demo seed.");
        }

        DB::select("SELECT set_config('app.school_id', ?, true), set_config('app.user_id', ?, true)",
            [(string) $schoolId, (string) $userId]);
        DB::statement('SET LOCAL ROLE comedor_app');

        $school = $schoolId === null ? null : School::query()->findOrFail($schoolId);
        app(CurrentSchool::class)->set($school);

        return $school;
    }

    protected function tearDown(): void
    {
        Money::flushCache();
        parent::tearDown();
    }
}
