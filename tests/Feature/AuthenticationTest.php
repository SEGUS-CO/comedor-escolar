<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DatabaseContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * `users` is under RLS: without a context the application role sees no user at all. Login and
 * password reset must still work (App\Auth\DatabaseUserProvider + fn_auth_find_user_by_email).
 */
class AuthenticationTest extends TestCase
{
    use DatabaseTransactions;

    private const EMAIL = 'till@demo.comedor.test';

    protected function setUp(): void
    {
        parent::setUp();
        // As the test superuser, give the demo cashier a password (seeds never contain passwords).
        DB::table('users')->where('email', self::EMAIL)->update(['password' => Hash::make('correct horse battery')]);
        $this->actAsApplicationRole();   // no school, no user
    }

    public function test_users_are_invisible_without_context(): void
    {
        $this->assertSame(0, User::query()->count());
    }

    public function test_login_works_without_any_context(): void
    {
        $this->assertTrue(Auth::attempt(['email' => 'TILL@demo.comedor.test', 'password' => 'correct horse battery']));

        $user = Auth::user();
        $this->assertSame(self::EMAIL, $user->email);
        $this->assertSame('Demo Till', $user->name);       // full row loaded once the user is known
        $this->assertSame((string) $user->id, DB::selectOne("SELECT current_setting('app.user_id') AS v")->v);
    }

    public function test_wrong_password_and_unknown_email_fail(): void
    {
        $this->assertFalse(Auth::attempt(['email' => self::EMAIL, 'password' => 'wrong']));
        $this->assertFalse(Auth::attempt(['email' => 'nobody@demo.comedor.test', 'password' => 'x']));
        $this->assertSame('', DB::selectOne("SELECT current_setting('app.user_id', true) AS v")->v ?? '');
    }

    public function test_inactive_users_cannot_log_in(): void
    {
        DB::statement('RESET ROLE');
        DB::table('users')->where('email', self::EMAIL)->update(['active' => false]);
        DB::statement('SET LOCAL ROLE comedor_app');

        $this->assertFalse(Auth::attempt(['email' => self::EMAIL, 'password' => 'correct horse battery']));
    }

    public function test_session_user_is_resolved_by_id(): void
    {
        $id = DB::selectOne('SELECT id FROM fn_auth_find_user_by_email(?)', [self::EMAIL])->id;
        DatabaseContext::reset();

        $user = Auth::getProvider()->retrieveById($id);

        $this->assertSame(self::EMAIL, $user?->email);
    }

    public function test_password_reset_finds_the_user_by_email_without_context(): void
    {
        $user = Password::broker()->getUser(['email' => self::EMAIL]);

        $this->assertNotNull($user);
        $this->assertSame(self::EMAIL, $user->getEmailForPasswordReset());
    }
}
