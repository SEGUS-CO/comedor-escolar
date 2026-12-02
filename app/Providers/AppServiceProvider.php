<?php

namespace App\Providers;

use App\Auth\DatabaseUserProvider;
use App\Database\PostgresConnection;
use App\Models\User;
use App\Support\CurrentSchool;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Dates are sent to PostgreSQL with their UTC offset (see App\Database\PostgresGrammar).
        Connection::resolverFor('pgsql', fn ($pdo, $database, $prefix, $config) => new PostgresConnection($pdo, $database, $prefix, $config));

        // The school of the current request (one instance per request).
        $this->app->scoped(CurrentSchool::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Users are under RLS: login resolves them through fn_auth_find_user_by_email.
        Auth::provider('rls-eloquent', fn ($app, array $config) => new DatabaseUserProvider($app['hash'], $config['model']));

        // Permissions: the code asks for a permission code (`can:pos.access`, @can, $user->can()),
        // never for a role. platform_admin passes everything (the only role check in the code).
        // Codes come from the permissions table: adding a permission is an INSERT.
        Gate::before(function (User $user, string $ability) {
            if ($user->isPlatformAdmin()) {
                return true;
            }

            return $user->permissionCodes()->contains($ability) ? true : null;
        });
    }
}
