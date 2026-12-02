<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Services\Qr\QrTokenService;
use App\Support\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StudentController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'grade' => ['nullable', 'string', 'max:30'],
            'balance' => ['nullable', Rule::in(['all', 'low', 'zero'])],
        ]);

        $query = Student::query()->withBalance()->visible();
        if ($term = trim($filters['q'] ?? '')) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $query->where(fn ($q) => $q->where('students.student_code', 'ILIKE', $like)
                ->orWhereRaw("(students.first_names || ' ' || students.last_names) ILIKE ?", [$like]));
        }
        if ($grade = $filters['grade'] ?? null) {
            $query->where('students.grade_name', $grade);
        }
        match ($filters['balance'] ?? 'all') {
            'low' => $query->where('b.is_low_balance', true),
            'zero' => $query->where('b.balance_units', 0),
            default => null,
        };

        return view('students.index', [
            'students' => $query->orderBy('students.last_names')->orderBy('students.first_names')->paginate(25)->withQueryString(),
            'grades' => $this->grades(),
            'filters' => $filters,
        ]);
    }

    public function show(Student $student): View
    {
        $student = Student::query()->withBalance()->findOrFail($student->id);

        return view('students.show', [
            'student' => $student,
            'guardians' => $student->guardians()->orderByPivot('is_primary', 'desc')->get(),
            'movements' => $student->movements()->with('topUp')->paginate(15),
            'qr' => app(QrTokenService::class)->activeTokens([$student->id])->first(),
        ]);
    }

    public function create(): View
    {
        return view('students.form', ['student' => new Student(['active' => true]), 'grades' => $this->grades()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $student = Student::query()->create($this->validated($request) + [
            'school_id' => app(CurrentSchool::class)->id(),
        ]);

        return redirect()->route('students.show', $student)->with('status_message', __('students.created'));
    }

    public function edit(Student $student): View
    {
        return view('students.form', ['student' => $student, 'grades' => $this->grades()]);
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        $student->update($this->validated($request, $student));

        return redirect()->route('students.show', $student)->with('status_message', __('students.updated'));
    }

    private function validated(Request $request, ?Student $student = null): array
    {
        $data = $request->validate([
            'student_code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('students', 'student_code')->where('school_id', app(CurrentSchool::class)->id())->ignore($student?->id)],
            'first_names' => ['required', 'string', 'max:100'],
            'last_names' => ['required', 'string', 'max:100'],
            'grade_name' => ['required', 'string', 'max:30'],
            'active' => ['sometimes', 'boolean'],
        ], [], [
            'student_code' => __('students.fields.code'), 'first_names' => __('students.fields.first_names'),
            'last_names' => __('students.fields.last_names'), 'grade_name' => __('students.fields.grade'),
        ]);
        $normalize = fn (string $v) => mb_convert_case(trim(preg_replace('/\s+/', ' ', $v)), MB_CASE_TITLE, 'UTF-8');

        return [
            'student_code' => strtoupper($data['student_code']),
            'first_names' => $normalize($data['first_names']),
            'last_names' => $normalize($data['last_names']),
            'grade_name' => trim($data['grade_name']),
            'active' => $request->boolean('active', $student === null || $student->active),
        ];
    }

    /** Grades in use, in natural order (1°, 2°, ... 11°). */
    private function grades(): array
    {
        return collect(DB::select('SELECT DISTINCT grade_name FROM students WHERE grade_name IS NOT NULL'))
            ->pluck('grade_name')->sortBy(fn ($g) => Student::gradeSortKey($g))->values()->all();
    }
}
