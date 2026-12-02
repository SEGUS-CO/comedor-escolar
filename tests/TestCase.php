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
     * Run the rest of the test as comedor_app (the real application role: RLS applies, no DELETE on
     * business tables). Must be called inside the test transaction (DatabaseTransactions), so it is
     * undone with it. The test runner connects as a superuser only to be able to do this.
     */
    protected function actAsApplicationRole(): void
    {
        if (! str_contains((string) DB::connection()->getDatabaseName(), 'test')) {
            $this->fail('Database tests must run against a throwaway *test* database: use `composer test`.');
        }
        DB::statement('SET LOCAL ROLE comedor_app');
    }

    /** Select a school for this "request": PHP side (CurrentSchool) and database side (app.school_id). */
    protected function useSchool(string $code): School
    {
        $school = School::query()->where('code', $code)->firstOrFail();
        app(CurrentSchool::class)->set($school);
        DB::select("SELECT set_config('app.school_id', ?, true)", [(string) $school->id]);

        return $school;
    }

    protected function tearDown(): void
    {
        Money::flushCache();
        parent::tearDown();
    }
}
