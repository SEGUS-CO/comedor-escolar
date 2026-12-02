<?php

namespace App\Jobs;

use App\Mail\LowBalanceAlert;
use App\Models\School;
use App\Models\Student;
use App\Support\CurrentSchool;
use App\Support\DatabaseContext;
use App\Support\SchoolTime;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Low-balance e-mail to the guardians of a student (ARCHITECTURE §11).
 * At most ONE per student and day: the unique row in low_balance_alerts decides, in the database.
 * Runs on the queue worker, outside any request, so it sets the database context itself.
 */
class SendLowBalanceAlert implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $schoolId, public int $studentId, public int $balance) {}

    /** Called after a meal leaves the student at or below the threshold. */
    public static function dispatchForStudent(int $studentId, int $balance): void
    {
        $schoolId = app(CurrentSchool::class)->id();
        if ($schoolId === null) {
            return;
        }
        $inserted = DB::affectingStatement(
            'INSERT INTO low_balance_alerts (school_id, student_id, alert_date, balance_units)
             VALUES (?, ?, ?, ?) ON CONFLICT (student_id, alert_date) DO NOTHING',
            [$schoolId, $studentId, SchoolTime::today()->toDateString(), $balance]
        );
        if ($inserted === 1) {
            self::dispatch($schoolId, $studentId, $balance)->afterCommit();
        }
    }

    public function handle(): void
    {
        DatabaseContext::setSchool($this->schoolId);
        $school = School::query()->findOrFail($this->schoolId);
        app(CurrentSchool::class)->set($school);

        $student = Student::query()->findOrFail($this->studentId);
        $guardians = $student->guardians()
            ->wherePivot('active', true)->wherePivot('receives_alerts', true)
            ->whereNotNull('guardians.email')->get();

        foreach ($guardians as $guardian) {
            $locale = DB::selectOne('SELECT locale FROM users WHERE id = ?', [$guardian->user_id])?->locale ?? $school->default_locale;
            Mail::to($guardian->email)->locale($locale)
                ->send(new LowBalanceAlert($school, $student, $guardian->full_name, $this->balance));
        }
    }
}
