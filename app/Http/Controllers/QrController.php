<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Services\Qr\QrTokenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Issue, revoke and print QR codes. The clear token is shown once, when it is issued. */
class QrController extends Controller
{
    public function __construct(private QrTokenService $qr) {}

    public function issue(Student $student): RedirectResponse
    {
        $token = $this->qr->issue($student);

        // Flashed for ONE response (the student page shows and prints it); never stored.
        return redirect()->route('students.show', $student)
            ->with('issued_qr_token', $token)->with('status_message', __('qr.issued'));
    }

    public function revoke(Request $request, Student $student): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:200']])['reason'];
        $this->qr->revokeActive($student, $reason);

        return redirect()->route('students.show', $student)->with('status_message', __('qr.revoked'));
    }

    public function stickers(): View
    {
        $grades = collect(DB::select(
            'SELECT grade_name, count(*) AS n FROM students WHERE deleted_at IS NULL AND active GROUP BY grade_name'
        ))->sortBy(fn ($g) => Student::gradeSortKey($g->grade_name))->values();

        return view('qr.stickers-form', ['grades' => $grades]);
    }

    /** Issues NEW tokens for the chosen students (old stickers stop working) and renders the sheet. */
    public function printStickers(Request $request): View
    {
        $data = $request->validate([
            'grade' => ['nullable', 'string', 'max:30'],
            'confirm' => ['accepted'],
        ], [], ['confirm' => __('qr.stickers.confirm_label')]);

        $students = Student::query()->visible()->where('active', true)
            ->when($data['grade'] ?? null, fn ($q, $g) => $q->where('grade_name', $g))
            ->get()->sortBy([fn ($a, $b) => Student::gradeSortKey($a->grade_name) <=> Student::gradeSortKey($b->grade_name),
                fn ($a, $b) => strcmp($a->last_names, $b->last_names)])->values();

        $stickers = $this->qr->issueMany($students)->map(fn ($s) => $s + ['svg' => $this->qr->svg($s['token'], 150)]);

        return view('qr.stickers-print', ['stickers' => $stickers, 'grade' => $data['grade'] ?? null]);
    }
}
