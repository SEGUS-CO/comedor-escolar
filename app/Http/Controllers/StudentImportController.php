<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Support\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use Throwable;

/**
 * Student import from CSV or Excel: upload -> preview with per-row validation -> confirm.
 * Nothing is saved until the preview has no errors and the user confirms.
 * Columns (header row, Spanish or English): código/code, nombres/first_names, apellidos/last_names, grado/grade.
 */
class StudentImportController extends Controller
{
    private const MAX_ROWS = 2000;

    private const HEADERS = [
        'code' => ['code', 'codigo', 'código', 'student_code'],
        'first_names' => ['first_names', 'nombres', 'nombre'],
        'last_names' => ['last_names', 'apellidos', 'apellido'],
        'grade' => ['grade', 'grado', 'grade_name'],
    ];

    public function create(): View
    {
        return view('students.import', ['rows' => null]);
    }

    public function preview(Request $request): View|RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:csv,txt,xlsx,xls']], [], ['file' => __('import.file')]);
        try {
            $raw = $this->read($request->file('file')->getRealPath(), $request->file('file')->getClientOriginalExtension());
        } catch (Throwable) {
            return back()->with('error_message', __('import.unreadable'));
        }

        $map = $this->mapHeaders(array_shift($raw) ?? []);
        if (count($map) < 4) {
            return back()->with('error_message', __('import.missing_columns'));
        }
        $existing = Student::query()->pluck('id', 'student_code');
        $seen = [];
        $rows = [];
        foreach (array_slice($raw, 0, self::MAX_ROWS) as $i => $cells) {
            $value = fn ($field) => trim((string) ($cells[$map[$field]] ?? ''));
            if (implode('', array_map('trim', array_map('strval', $cells))) === '') {
                continue;
            }
            $norm = fn (string $v) => mb_convert_case(preg_replace('/\s+/', ' ', $v), MB_CASE_TITLE, 'UTF-8');
            $row = ['line' => $i + 2, 'code' => Str::upper($value('code')), 'first_names' => $norm($value('first_names')),
                'last_names' => $norm($value('last_names')), 'grade' => $value('grade'), 'errors' => []];
            foreach (['code', 'first_names', 'last_names', 'grade'] as $f) {
                if ($row[$f] === '') {
                    $row['errors'][] = __('import.required', ['field' => __('import.columns.'.$f)]);
                }
            }
            if ($row['code'] !== '' && ! preg_match('/^[A-Z0-9_-]{1,30}$/', $row['code'])) {
                $row['errors'][] = __('import.bad_code');
            }
            if (isset($seen[$row['code']])) {
                $row['errors'][] = __('import.duplicate', ['line' => $seen[$row['code']]]);
            }
            $seen[$row['code']] = $row['line'];
            $row['action'] = $existing->has($row['code']) ? 'update' : 'create';
            $rows[] = $row;
        }

        $token = (string) Str::uuid();
        session()->put('student_import.'.$token, $rows);

        return view('students.import', ['rows' => $rows, 'token' => $token,
            'errors_count' => collect($rows)->filter(fn ($r) => $r['errors'])->count(), 'truncated' => count($raw) > self::MAX_ROWS]);
    }

    public function store(Request $request): RedirectResponse
    {
        $token = (string) $request->validate(['token' => ['required', 'uuid']])['token'];
        $rows = session()->pull('student_import.'.$token);
        if (! $rows || collect($rows)->contains(fn ($r) => $r['errors'])) {
            return redirect()->route('students.import')->with('error_message', __('import.expired'));
        }
        $schoolId = app(CurrentSchool::class)->id();
        [$created, $updated] = DB::transaction(function () use ($rows, $schoolId) {
            $created = $updated = 0;
            foreach ($rows as $r) {
                $student = Student::query()->where('student_code', $r['code'])->first();
                $attributes = ['first_names' => $r['first_names'], 'last_names' => $r['last_names'], 'grade_name' => $r['grade']];
                if ($student) {
                    $student->update($attributes);
                    $updated++;
                } else {
                    Student::query()->create($attributes + ['school_id' => $schoolId, 'student_code' => $r['code'], 'active' => true]);
                    $created++;
                }
            }

            return [$created, $updated];
        });

        return redirect()->route('students.index')->with('status_message', __('import.done', ['created' => $created, 'updated' => $updated]));
    }

    private function read(string $path, string $extension): array
    {
        if (in_array(strtolower($extension), ['csv', 'txt'], true)) {
            $reader = new Csv;
            $firstLine = (string) fgets(fopen($path, 'r'));
            $reader->setDelimiter(substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',');
            $reader->setInputEncoding(mb_check_encoding((string) file_get_contents($path), 'UTF-8') ? 'UTF-8' : 'Windows-1252');
        } else {
            $reader = IOFactory::createReaderForFile($path);
        }
        $reader->setReadDataOnly(true);

        return $reader->load($path)->getActiveSheet()->toArray(null, false, false, false);
    }

    private function mapHeaders(array $header): array
    {
        $map = [];
        foreach ($header as $index => $name) {
            $name = Str::lower(trim((string) $name));
            foreach (self::HEADERS as $field => $aliases) {
                if (in_array($name, $aliases, true)) {
                    $map[$field] = $index;
                }
            }
        }

        return $map;
    }
}
