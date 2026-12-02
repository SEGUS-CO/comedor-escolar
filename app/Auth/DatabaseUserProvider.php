<?php

namespace App\Auth;

use App\Support\DatabaseContext;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

/**
 * Eloquent user provider adapted to Row Level Security on `users`.
 *
 * - Login and password reset happen before any context exists, when `users` is invisible to the
 *   application role. They resolve the email with fn_auth_find_user_by_email (SECURITY DEFINER,
 *   returns only id, password hash and active flag).
 * - Once the password is verified, or when the session already identifies the user, the provider
 *   sets app.user_id so the user's own row becomes visible, and loads the full model.
 */
class DatabaseUserProvider extends EloquentUserProvider
{
    public function retrieveById($identifier)
    {
        DatabaseContext::setUser((int) $identifier);

        return parent::retrieveById($identifier);
    }

    public function retrieveByToken($identifier, #[\SensitiveParameter] $token)
    {
        DatabaseContext::setUser((int) $identifier);

        return parent::retrieveByToken($identifier, $token);
    }

    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials)
    {
        $email = $credentials['email'] ?? null;
        if (! is_string($email) || trim($email) === '') {
            return null;
        }

        $row = DB::selectOne('SELECT id, password, active FROM fn_auth_find_user_by_email(?)', [$email]);
        if ($row === null || ! $row->active) {
            return null;
        }

        // Only what the function returns, plus the email the caller already knows (password reset
        // mails it). setRawAttributes: the hash is stored as is, without the "hashed" cast.
        $user = $this->createModel();
        $user->setRawAttributes([
            'id' => $row->id,
            'email' => mb_strtolower(trim($email)),
            'password' => $row->password,
            'active' => $row->active,
        ], true);
        $user->exists = true;

        return $user;
    }

    public function validateCredentials(Authenticatable $user, #[\SensitiveParameter] array $credentials)
    {
        if (! parent::validateCredentials($user, $credentials)) {
            return false;
        }

        // The person proved who they are: from now on the database acts as this user.
        DatabaseContext::setUser((int) $user->getAuthIdentifier());
        $user->refresh();

        return true;
    }
}
