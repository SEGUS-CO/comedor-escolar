<?php

namespace App\Services\TopUps;

use App\Models\Student;
use App\Models\TopUp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Treasury top-ups. The top-up is inserted PENDING (the database fills today's price and enforces
 * the state machine) and, if the user may approve, credited at once with fn_approve_top_up.
 */
class TopUpService
{
    public function createAtTreasury(Student $student, int $quantity, string $channel, ?string $notes): TopUp
    {
        return DB::transaction(function () use ($student, $quantity, $channel, $notes) {
            $topUp = TopUp::query()->create([
                'school_id' => $student->school_id,
                'account_id' => $student->account->id,
                'channel' => $channel,
                'quantity_units' => $quantity,
                'received_by' => auth()->id(),
                'notes' => $notes,
            ]);
            if (Gate::allows('top_ups.approve')) {
                $this->approve($topUp);
            }

            return $topUp->fresh();
        });
    }

    /** Idempotent: the key is derived from the top-up, so approving twice returns the same PURCHASE. */
    public function approve(TopUp $topUp): object
    {
        return DB::transaction(fn () => DB::selectOne('SELECT * FROM fn_approve_top_up(?, ?)', [$topUp->id, 'top-up:'.$topUp->id]));
    }
}
