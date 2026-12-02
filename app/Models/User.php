<?php

namespace App\Models;

use App\Support\CurrentSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

#[Fillable(['name', 'email', 'password', 'locale', 'active', 'created_by', 'updated_by'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use Notifiable;

    protected $table = 'users';

    /** @var array<int|string, Collection<int, string>> permission codes per school, cached per request */
    private array $permissionCache = [];

    private ?bool $platformAdmin = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
        ];
    }

    /** Permission codes this user holds in the current school (platform roles included). */
    public function permissionCodes(): Collection
    {
        $schoolId = app(CurrentSchool::class)->id();

        return $this->permissionCache[$schoolId ?? 'none'] ??= collect(DB::select(
            'SELECT DISTINCT p.code
               FROM user_roles ur
               JOIN roles r             ON r.id = ur.role_id AND r.active
               JOIN role_permissions rp ON rp.role_id = r.id
               JOIN permissions p       ON p.id = rp.permission_id AND p.active
              WHERE ur.user_id = ? AND ur.revoked_at IS NULL
                AND (ur.school_id IS NULL OR ur.school_id = ?)',
            [$this->id, $schoolId]
        ))->pluck('code');
    }

    public function isPlatformAdmin(): bool
    {
        return $this->platformAdmin ??= (bool) DB::selectOne('SELECT fn_current_user_is_platform_admin() AS v')->v;
    }

    /** Role codes in the current school (for display only: the code asks for permissions). */
    public function roleCodes(): Collection
    {
        return collect(DB::select(
            'SELECT r.code FROM user_roles ur JOIN roles r ON r.id = ur.role_id
              WHERE ur.user_id = ? AND ur.revoked_at IS NULL AND (ur.school_id IS NULL OR ur.school_id = ?)',
            [$this->id, app(CurrentSchool::class)->id()]
        ))->pluck('code');
    }

    /** Ids of the schools where this user holds an active role (own rows are always visible). */
    public function schoolIds(): Collection
    {
        return collect(DB::select(
            'SELECT DISTINCT school_id FROM user_roles WHERE user_id = ? AND revoked_at IS NULL AND school_id IS NOT NULL ORDER BY school_id',
            [$this->id]
        ))->pluck('school_id');
    }

    public function guardianProfiles()
    {
        return $this->hasMany(Guardian::class, 'user_id');
    }
}
