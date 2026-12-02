<?php

namespace App\Models;

use App\Support\SchoolTime;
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

    /**
     * Date to show for the movement: the meal day for a consumption, the top-up date for a purchase
     * (the ledger stamps created_at itself), otherwise when it was recorded. Always via SchoolTime.
     */
    public function displayDate(): string
    {
        return match (true) {
            $this->movement_type === 'CONSUMPTION' => SchoolTime::formatDate($this->consumed_on),
            $this->movement_type === 'PURCHASE' && $this->topUp !== null => SchoolTime::format($this->topUp->created_at),
            default => SchoolTime::format($this->created_at),
        };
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
