<?php

namespace App\Services\Pos;

use App\Jobs\SendLowBalanceAlert;
use App\Models\AccountMovement;
use App\Models\Student;
use App\Support\CurrentSchool;
use App\Support\DatabaseError;
use App\Support\SchoolTime;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Point-of-sale operations. Every write goes through the database money functions
 * (fn_register_meal_consumption, fn_reverse_movement): this class only translates their results.
 */
class MealService
{
    /**
     * Registers a meal for a scanned QR token or a student picked by hand.
     *
     * @return array{status:string, code:?string, title:string, message:string, student:?array,
     *               balance:?int, movement_id:?int, was_duplicate:bool, served_today:int}
     */
    public function register(?string $token, ?int $studentId, string $idempotencyKey): array
    {
        try {
            // A savepoint when already inside a transaction: a business error must not poison it.
            [$studentId, $row] = DB::transaction(function () use ($token, $studentId, $idempotencyKey) {
                if ($token !== null && $token !== '') {
                    $studentId = (int) DB::selectOne('SELECT fn_resolve_qr_token(?) AS id', [trim($token)])->id;
                }

                return [$studentId, DB::selectOne('SELECT * FROM fn_register_meal_consumption(?, ?)', [$studentId, $idempotencyKey])];
            });
        } catch (QueryException $e) {
            $code = DatabaseError::code($e);
            if ($code === null) {
                throw $e;
            }

            return $this->result('error', $code, __('pos.titles.'.$code) === 'pos.titles.'.$code ? __('pos.titles.ERROR') : __('pos.titles.'.$code),
                (string) DatabaseError::message($e), $studentId ? $this->student($studentId) : null, null, null, false);
        }

        $student = $this->student($studentId);
        $balance = (int) $row->balance_after_units;
        $threshold = (int) app(CurrentSchool::class)->get()?->low_balance_threshold_units;
        $low = $balance <= $threshold;

        if ($low && ! $row->was_duplicate) {
            SendLowBalanceAlert::dispatchForStudent((int) $studentId, $balance);
        }

        return $this->result($low ? 'low' : 'ok', null,
            __($low ? 'pos.titles.LOW' : 'pos.titles.OK'),
            trans_choice($low ? 'pos.remaining_low' : 'pos.remaining', $balance, ['count' => $balance]),
            $student, $balance, (int) $row->movement_id, (bool) $row->was_duplicate);
    }

    /** Reverses a meal recorded by mistake (permission movements.reverse, checked by the route). */
    public function reverse(int $movementId, string $reason, string $idempotencyKey): array
    {
        $movement = AccountMovement::query()->where('movement_type', 'CONSUMPTION')->find($movementId);
        if ($movement === null) {
            return $this->result('error', 'MOVEMENT_NOT_FOUND', __('pos.titles.ERROR'), __('errors.MOVEMENT_NOT_FOUND'), null, null, null, false);
        }
        try {
            $row = DB::transaction(fn () => DB::selectOne('SELECT * FROM fn_reverse_movement(?, ?, ?)', [$movementId, $reason, $idempotencyKey]));
        } catch (QueryException $e) {
            $code = DatabaseError::code($e) ?? throw $e;

            return $this->result('error', $code, __('pos.titles.ERROR'), (string) DatabaseError::message($e),
                $this->student($movement->student_id), null, null, false);
        }

        return $this->result('reversed', null, __('pos.titles.REVERSED'),
            trans_choice('pos.remaining', (int) $row->balance_after_units, ['count' => (int) $row->balance_after_units]),
            $this->student($movement->student_id), (int) $row->balance_after_units, (int) $row->movement_id, (bool) $row->was_duplicate);
    }

    /** Meals served today (school's calendar day), reversed ones excluded. */
    public function servedToday(): int
    {
        return (int) DB::selectOne(
            "SELECT count(*) AS n FROM account_movements m
              WHERE m.movement_type = 'CONSUMPTION' AND m.consumed_on = ?
                AND NOT EXISTS (SELECT 1 FROM account_movements r WHERE r.reverses_movement_id = m.id)",
            [SchoolTime::today()->toDateString()]
        )->n;
    }

    /** Manual lookup by name or code (backup for a missing card). */
    public function search(string $term, int $limit = 8): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return [];
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return Student::query()->withBalance()->visible()->where('students.active', true)
            ->where(fn ($q) => $q->where('students.student_code', 'ILIKE', $like)
                ->orWhereRaw("(students.first_names || ' ' || students.last_names) ILIKE ?", [$like]))
            ->orderBy('students.last_names')->limit($limit)->get()
            ->map(fn (Student $s) => [
                'id' => $s->id, 'name' => $s->full_name, 'code' => $s->student_code,
                'grade' => $s->grade_name, 'balance' => (int) $s->balance_units,
            ])->all();
    }

    private function student(int $id): ?array
    {
        $s = Student::query()->withBalance()->find($id);

        return $s ? ['id' => $s->id, 'name' => $s->full_name, 'grade' => $s->grade_name,
            'code' => $s->student_code, 'balance' => (int) $s->balance_units] : null;
    }

    private function result(string $status, ?string $code, string $title, string $message, ?array $student,
        ?int $balance, ?int $movementId, bool $duplicate): array
    {
        return [
            'status' => $status, 'code' => $code, 'title' => $title, 'message' => $message,
            'student' => $student, 'balance' => $balance ?? $student['balance'] ?? null,
            'movement_id' => $movementId, 'was_duplicate' => $duplicate, 'served_today' => $this->servedToday(),
        ];
    }
}
