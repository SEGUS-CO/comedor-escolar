<?php

namespace Tests\Feature\Http;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * HTTP flows against the demo seed of comedor_test (db/seeds/demo.sql), as comedor_app.
 * Accounts: admin@demo.comedor.test (school_admin), till@demo.comedor.test (cashier),
 * guardian01..17@demo.comedor.test (guardian). Every test runs in a rolled-back transaction.
 */
abstract class HttpTestCase extends TestCase
{
    use DatabaseTransactions;

    protected const PASSWORD = 'test-password-123';

    protected function setUp(): void
    {
        parent::setUp();
        // As the test superuser: seeds never contain passwords.
        DB::table('users')->where('email', 'like', '%@demo.comedor.test')->update(['password' => Hash::make(self::PASSWORD)]);
        $this->actAsApplicationRole();   // no context: every request sets its own (middleware)
    }

    /** The user model, read without context (the provider resolves it like a login does). */
    protected function user(string $email): User
    {
        $id = DB::selectOne('SELECT id FROM fn_auth_find_user_by_email(?)', [$email])->id;
        DB::select("SELECT set_config('app.user_id', ?, false)", [(string) $id]);
        $user = User::query()->findOrFail($id);
        DB::select("SELECT set_config('app.user_id', '', false)");

        return $user;
    }

    /** Reads as the test superuser (no RLS), then goes back to acting as the application. */
    protected function lookup(callable $query): mixed
    {
        DB::statement('RESET ROLE');
        try {
            return $query();
        } finally {
            DB::statement('SET LOCAL ROLE comedor_app');
        }
    }

    protected function key(): string
    {
        return (string) Str::uuid();
    }
}
