<?php

namespace App\Console\Commands;

use App\Support\DatabaseContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Sets a user's password from the server console. The password is TYPED (hidden, twice): it never goes
 * into a file, the shell history or the repository. Used for the demo accounts and, later, the first admin.
 *
 * Runs as comedor_app, like the web: it acts as the user themselves (app.user_id), which is what the
 * users RLS policy allows for changing one's own password; the audit trail records user_login "cli".
 */
#[Signature('user:set-password {email : Email of an existing user}')]
#[Description('Set a user password, typed at a hidden prompt (nothing is stored in files or history).')]
class SetUserPassword extends Command
{
    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $user = DB::selectOne('SELECT id, active FROM fn_auth_find_user_by_email(?)', [$email]);
        if ($user === null) {
            $this->error(__('user_password.not_found', ['email' => $email]));

            return self::FAILURE;
        }

        $password = (string) $this->secret(__('user_password.ask', ['email' => $email]));
        $validator = Validator::make(['password' => $password], ['password' => ['required', Password::defaults()]]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first('password'));

            return self::FAILURE;
        }
        if ((string) $this->secret(__('user_password.confirm')) !== $password) {
            $this->error(__('user_password.mismatch'));

            return self::FAILURE;
        }

        DB::transaction(function () use ($user, $password) {
            DatabaseContext::setUser((int) $user->id);
            DatabaseContext::setAudit('cli', null, 'artisan user:set-password');
            DB::update('UPDATE users SET password = ?, remember_token = NULL, updated_at = now(), updated_by = ? WHERE id = ?',
                [Hash::make($password), $user->id, $user->id]);
        });
        DatabaseContext::reset();

        $this->info(__('user_password.done', ['email' => $email]).($user->active ? '' : ' '.__('user_password.inactive')));

        return self::SUCCESS;
    }
}
