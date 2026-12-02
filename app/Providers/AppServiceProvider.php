<?php

namespace App\Providers;

use App\Auth\DatabaseUserProvider;
use App\Database\PostgresConnection;
use App\Models\User;
use App\Support\CurrentSchool;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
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

        // created_by / updated_by are filled by ONE global listener, not by each controller
        // (conventions §4). The list of columns of each table is cached.
        $columns = [];
        $has = function (Model $model, string $column) use (&$columns): bool {
            $table = $model->getTable();
            $columns[$table] ??= Schema::getColumnListing($table);

            return in_array($column, $columns[$table], true);
        };
        Event::listen('eloquent.creating: *', function (string $event, array $data) use ($has) {
            $model = $data[0];
            foreach (['created_by', 'updated_by'] as $column) {
                if (auth()->id() && $has($model, $column) && ! $model->getAttribute($column)) {
                    $model->setAttribute($column, auth()->id());
                }
            }
        });
        Event::listen('eloquent.updating: *', function (string $event, array $data) use ($has) {
            $model = $data[0];
            if (auth()->id() && $has($model, 'updated_by') && ! $model->isDirty('updated_by')) {
                $model->setAttribute('updated_by', auth()->id());
            }
        });

        // Permissions: the code asks for a permission code (`can:pos.access`, @can, $user->can()),
        // never for a role. platform_admin passes everything (the only role check in the code).
        // Codes come from the permissions table: adding a permission is an INSERT.
        Gate::before(function (User $user, string $ability) {
            if ($user->isPlatformAdmin()) {
                return true;
            }

            return $user->permissionCodes()->contains($ability) ? true : null;
        });
        // Any reversal permission; WHICH movements may be reversed is decided by fn_reverse_movement.
        Gate::define('movements.reverse_some', fn (User $user) => $user->permissionCodes()
            ->intersect(['movements.reverse', 'movements.reverse_own_today'])->isNotEmpty());
    }
}
