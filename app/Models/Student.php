<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['school_id', 'student_code', 'first_names', 'last_names', 'grade_name', 'active', 'created_by', 'updated_by'])]
class Student extends Model
{
    protected $table = 'students';

    protected function casts(): array
    {
        return ['active' => 'boolean', 'deleted_at' => 'datetime'];
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_names.' '.$this->last_names);
    }

    public function account()
    {
        return $this->hasOne(Account::class);
    }

    public function guardians()
    {
        return $this->belongsToMany(Guardian::class, 'student_guardians')
            ->withPivot(['relationship', 'is_primary', 'receives_alerts', 'active']);
    }

    public function movements()
    {
        return $this->hasMany(AccountMovement::class)->orderByDesc('account_sequence');
    }

    public function activeQrToken()
    {
        return $this->hasOne(StudentQrToken::class)->whereNull('revoked_at');
    }

    /** Adds balance_units and is_low_balance (v_account_balances, RLS-aware view). */
    public function scopeWithBalance(Builder $query): Builder
    {
        return $query->leftJoin('v_account_balances as b', 'b.student_id', '=', 'students.id')
            ->select('students.*', 'b.balance_units', 'b.is_low_balance', 'b.account_id');
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereNull('students.deleted_at');
    }

    /** Natural order of grades: 1°, 2°, ... 11° */
    public static function gradeSortKey(?string $grade): int
    {
        return (int) preg_replace('/\D/', '', (string) $grade);
    }
}
