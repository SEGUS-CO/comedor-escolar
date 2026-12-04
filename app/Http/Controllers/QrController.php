<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Services\Qr\QrTokenService;
use App\Support\Branding;
use App\Support\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * QR stickers. PRINT (qr_tokens.print) prints the current token again and invalidates nothing.
 * REISSUE (qr_tokens.manage) is for loss or theft: the current stickers stop working.
 */
class QrController extends Controller
{
    /** Letter sheet: 3 columns x 7 rows of 3.1 cm stickers. */
    public const COLUMNS = 3;

    public const ROWS = 7;

    public function __construct(private QrTokenService $qr) {}

    // ── One student ──

    /** First token of a student, or reissue (reason + confirmation) when one is active. */
    public function issue(Request $request, Student $student): RedirectResponse
    {
        if ($student->activeQrToken === null) {
            $this->qr->issue($student);

            return redirect()->route('students.show', $student)->with('status_message', __('qr.issued_first'));
        }
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:150'],
            'confirm' => ['accepted'],
        ], [], ['reason' => __('qr.reissue.reason'), 'confirm' => __('qr.reissue.confirm_label')]);
        $this->qr->reissue($student, $data['reason']);

        return redirect()->route('students.show', $student)->with('status_message', __('qr.reissued'));
    }

    public function revoke(Request $request, Student $student): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:200']])['reason'];
        $this->qr->revokeActive($student, $reason);

        return redirect()->route('students.show', $student)->with('status_message', __('qr.revoked'));
    }

    // ── Print (same token) ──

    public function stickers(Request $request): View
    {
        $selected = $this->selectedStudents($request, false);

        return view('qr.stickers-form', [
            'grades' => $this->grades(),
            'selected' => $selected,
            'grade' => $request->string('grade')->toString() ?: null,
            'columns' => self::COLUMNS,
            'rows' => self::ROWS,
        ]);
    }

    /** Renders the sheet with the CURRENT tokens. Nothing is invalidated. */
    public function printStickers(Request $request): View
    {
        $data = $request->validate([
            'start_row' => ['nullable', 'integer', 'min:1', 'max:'.self::ROWS],
            'start_column' => ['nullable', 'integer', 'min:1', 'max:'.self::COLUMNS],
        ]);
        $students = $this->selectedStudents($request, true);
        ['stickers' => $stickers, 'needsReissue' => $needsReissue] = $this->qr->forPrinting($students);

        $branding = Branding::forSchool(app(CurrentSchool::class)->get());
        $logoMode = $branding->logoUrl() ? app(CurrentSchool::class)->get()->sticker_logo : 'NONE';

        $skip = ((int) ($data['start_row'] ?? 1) - 1) * self::COLUMNS + (int) ($data['start_column'] ?? 1) - 1;
        $cells = collect(array_fill(0, $skip, null))
            ->concat($stickers->map(fn ($s) => $s + ['svg' => $this->qr->svg($s['token'], 150, $logoMode === 'QR_CENTER')]));

        return view('qr.stickers-print', [
            'pages' => $cells->chunk(self::COLUMNS * self::ROWS),
            'count' => $stickers->count(),
            'needsReissue' => $needsReissue,
            'branding' => $branding,
            'logoMode' => $logoMode,
            'logoRatio' => QrTokenService::LOGO_RATIO,
        ]);
    }

    // ── Reissue (loss or theft) ──

    /** Confirmation page: lists exactly which stickers will stop working. */
    public function confirmReissue(Request $request): View|RedirectResponse
    {
        $students = $this->selectedStudents($request, false);
        if ($students->isEmpty()) {
            return redirect()->route('students.index')->with('error_message', __('qr.none_selected'));
        }

        return view('qr.reissue', [
            'students' => $students,
            'active' => $this->qr->activeTokens($students->pluck('id')->all()),
            'grade' => $request->filled('students') ? null : ($request->string('grade')->toString() ?: null),
        ]);
    }

    public function reissue(Request $request): RedirectResponse
    {
        $byGrade = ! $request->filled('students');
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:150'],
            'confirm' => ['accepted'],
            // A whole grade needs a second confirmation: typing the grade name.
            'confirm_grade' => $byGrade ? ['required', 'string', Rule::in([$request->string('grade')->toString()])] : ['nullable'],
        ], [], ['reason' => __('qr.reissue.reason'), 'confirm' => __('qr.reissue.confirm_label'),
            'confirm_grade' => __('qr.reissue.confirm_grade_label')]);

        $students = $this->selectedStudents($request, true);
        $count = $this->qr->reissueMany($students, $data['reason']);

        return redirect()->route('qr.stickers', ['students' => $students->pluck('id')->all()])
            ->with('status_message', trans_choice('qr.reissued_many', $count, ['count' => $count]));
    }

    // ── Helpers ──

    /**
     * Active students chosen by id (students[]) or by grade, sorted by grade then name.
     *
     * @return Collection<int, Student>
     */
    private function selectedStudents(Request $request, bool $required): Collection
    {
        $data = $request->validate([
            'students' => ['nullable', 'array', 'max:500'],
            'students.*' => ['integer'],
            'grade' => ['nullable', 'string', 'max:30'],
        ]);
        $ids = array_map('intval', $data['students'] ?? []);
        $grade = $data['grade'] ?? null;
        if ($ids === [] && $grade === null && ! $required) {
            return collect();
        }

        return Student::query()->visible()->where('active', true)
            ->when($ids !== [], fn ($q) => $q->whereIn('id', $ids), fn ($q) => $q->when($grade, fn ($q2) => $q2->where('grade_name', $grade)))
            ->get()->sortBy([fn ($a, $b) => Student::gradeSortKey($a->grade_name) <=> Student::gradeSortKey($b->grade_name),
                fn ($a, $b) => strcmp($a->last_names, $b->last_names)])->values();
    }

    private function grades(): Collection
    {
        return collect(DB::select(
            'SELECT grade_name, count(*) AS n FROM students WHERE deleted_at IS NULL AND active GROUP BY grade_name'
        ))->sortBy(fn ($g) => Student::gradeSortKey($g->grade_name))->values();
    }
}
