<?php

namespace App\Services\TopUps;

use App\Models\Student;
use App\Models\TopUp;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Treasury top-ups. The top-up is inserted PENDING (the database fills today's price and enforces
 * the state machine). CASH is credited at once with fn_approve_top_up when the user may approve.
 * TRANSFER always stays PENDING (with its bank reference and optional proof) until treasury checks
 * the bank and approves or rejects it.
 */
class TopUpService
{
    public function createAtTreasury(Student $student, int $quantity, string $channel, ?string $notes,
        ?string $transferReference = null, ?UploadedFile $receipt = null): TopUp
    {
        $path = $receipt && $channel === 'TRANSFER'
            ? $receipt->storeAs('transfer-receipts/'.$student->school_id, Str::uuid().'.'.$receipt->extension(), 'local')
            : null;

        try {
            return DB::transaction(function () use ($student, $quantity, $channel, $notes, $transferReference, $path) {
                $topUp = TopUp::query()->create([
                    'school_id' => $student->school_id,
                    'account_id' => $student->account->id,
                    'channel' => $channel,
                    'quantity_units' => $quantity,
                    'transfer_reference' => $channel === 'TRANSFER' ? trim((string) $transferReference) : null,
                    'receipt_path' => $path,
                    'received_by' => auth()->id(),
                    'notes' => $notes,
                ]);
                if ($channel === 'CASH' && Gate::allows('top_ups.approve')) {
                    $this->approve($topUp);
                }

                return $topUp->fresh();
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);   // no orphan files
            }
            throw $e;
        }
    }

    /** Idempotent: the key is derived from the top-up, so approving twice returns the same PURCHASE. */
    public function approve(TopUp $topUp): object
    {
        return DB::transaction(function () use ($topUp) {
            if ($topUp->status === 'PENDING' && $topUp->channel === 'TRANSFER') {
                $topUp->update(['reviewed_by' => auth()->id(), 'reviewed_at' => now()]);
            }

            return DB::selectOne('SELECT * FROM fn_approve_top_up(?, ?)', [$topUp->id, 'top-up:'.$topUp->id]);
        });
    }

    public function reject(TopUp $topUp, string $reason): void
    {
        DB::transaction(fn () => $topUp->update([
            'status' => 'REJECTED', 'rejection_reason' => $reason, 'reviewed_by' => auth()->id(), 'reviewed_at' => now(),
        ]));
    }
}
