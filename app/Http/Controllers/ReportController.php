<?php

namespace App\Http\Controllers;

use App\Services\Reports\ReportService;
use App\Support\SchoolTime;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports) {}

    public function index(Request $request): View
    {
        [$type, $from, $to] = $this->params($request);
        $report = $this->reports->run($type, $from, $to);

        return view('reports.index', ['type' => $type, 'from' => $from, 'to' => $to, 'report' => $report,
            'preview' => array_slice($report['rows'], 0, 100), 'service' => $this->reports]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$type, $from, $to] = $this->params($request);
        $book = $this->reports->spreadsheet($type, $this->reports->run($type, $from, $to));
        $name = __('reports.file', ['type' => __('reports.types.'.$type), 'from' => $from, 'to' => $to]).'.xlsx';

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), $name,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function params(Request $request): array
    {
        $today = SchoolTime::today();
        $data = $request->validate([
            'type' => ['nullable', Rule::in(ReportService::TYPES)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return [$data['type'] ?? 'consumptions', $data['from'] ?? $today->subDays(6)->toDateString(), $data['to'] ?? $today->toDateString()];
    }
}
