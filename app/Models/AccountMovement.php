<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccountMovement extends Model
{
    protected $table = 'account_movements';

    protected $guarded = ['id'];

    /** Rows are created only by the money functions; Eloquent never writes them. */
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['consumed_on' => 'date', 'created_at' => 'datetime'];
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function topUp()
    {
        return $this->belongsTo(TopUp::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
