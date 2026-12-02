<?php

namespace App\Services\Reports;

use App\Support\CurrentSchool;
use App\Support\Money;
use App\Support\SchoolTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Reports for the current school (every query runs under RLS). Each report returns typed columns,
 * so the screen formats with Money/SchoolTime and Excel gets real numbers and dates.
 * Column types: text, date (calendar day), datetime (instant), int, money (minor units).
 */
class ReportService
{
    public const TYPES = ['consumptions', 'top_ups', 'balances', 'movements'];

    /** @return array{columns: array<string, string>, rows: list<array<string, mixed>>} */
    public function run(string $type, string $from, string $to): array
    {
        $tz = SchoolTime::timezone();

        return match ($type) {
            'consumptions' => $this->result(['date' => 'date', 'code' => 'text', 'student' => 'text', 'grade' => 'text', 'value' => 'money'], DB::select(
                "SELECT m.consumed_on AS date, s.student_code AS code, s.first_names || ' ' || s.last_names AS student, s.grade_name AS grade,
                        m.unit_price_minor AS value
                   FROM account_movements m JOIN students s ON s.id = m.student_id
                  WHERE m.movement_type = 'CONSUMPTION' AND m.consumed_on BETWEEN ? AND ?
                    AND NOT EXISTS (SELECT 1 FROM account_movements r WHERE r.reverses_movement_id = m.id)
                  ORDER BY m.consumed_on, s.last_names", [$from, $to])),
            'top_ups' => $this->result(['date' => 'datetime', 'number' => 'text', 'code' => 'text', 'student' => 'text', 'channel' => 'text',
                'status' => 'text', 'meals' => 'int', 'total' => 'money'], array_map(fn ($r) => [
                    'channel' => __('app.top_up_channels.'.$r->channel), 'status' => __('app.statuses.'.$r->status),
                ] + (array) $r, DB::select(
                    "SELECT t.created_at AS date, lpad(t.id::text, 6, '0') AS number, s.student_code AS code,
                            s.first_names || ' ' || s.last_names AS student, t.channel, t.status, t.quantity_units AS meals, t.total_amount_minor AS total
                       FROM top_ups t JOIN accounts a ON a.id = t.account_id JOIN students s ON s.id = a.student_id
                      WHERE (t.created_at AT TIME ZONE ?)::date BETWEEN ? AND ? ORDER BY t.created_at", [$tz, $from, $to]))),
            'balances' => $this->result(['code' => 'text', 'student' => 'text', 'grade' => 'text', 'meals' => 'int', 'low' => 'text'], array_map(fn ($r) => [
                'low' => $r->low ? __('reports.yes') : __('reports.no'),
            ] + (array) $r, DB::select(
                "SELECT s.student_code AS code, s.first_names || ' ' || s.last_names AS student, s.grade_name AS grade,
                            b.balance_units AS meals, b.is_low_balance AS low
                       FROM v_account_balances b JOIN students s ON s.id = b.student_id
                      WHERE s.deleted_at IS NULL ORDER BY s.last_names, s.first_names"))),
            'movements' => $this->result(['date' => 'datetime', 'type' => 'text', 'code' => 'text', 'student' => 'text', 'meals' => 'int',
                'total' => 'money', 'balance' => 'int', 'reason' => 'text', 'user' => 'text'], array_map(fn ($r) => [
                    'type' => __('app.movement_types.'.$r->type),
                ] + (array) $r, DB::select(
                    "SELECT m.created_at AS date, m.movement_type AS type, s.student_code AS code, s.first_names || ' ' || s.last_names AS student,
                            m.quantity_units AS meals, m.total_amount_minor AS total, m.balance_after_units AS balance, m.reason,
                            u.name AS user
                       FROM account_movements m JOIN students s ON s.id = m.student_id LEFT JOIN users u ON u.id = m.created_by
                      WHERE (m.created_at AT TIME ZONE ?)::date BETWEEN ? AND ? ORDER BY m.created_at, m.id", [$tz, $from, $to]))),
        };
    }

    /** Value for the screen. */
    public function display(mixed $value, string $type): string
    {
        $currency = app(CurrentSchool::class)->get()->currency_code;

        return match (true) {
            $value === null => '',
            $type === 'money' => Money::format((int) $value, $currency),
            $type === 'date' => SchoolTime::formatDate($value),
            $type === 'datetime' => SchoolTime::format($value),
            default => (string) $value,
        };
    }

    /** XLSX: frozen header, auto-filter, numbers as numbers, dates as Excel dates, codes as text. */
    public function spreadsheet(string $type, array $report): Spreadsheet
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle(mb_substr(__('reports.types.'.$type), 0, 31));
        $currency = app(CurrentSchool::class)->get()->currency_code;
        $money = Money::currency($currency);
        $moneyFormat = $money->display_decimals > 0 ? '#,##0.'.str_repeat('0', $money->display_decimals) : '#,##0';

        $col = 1;
        foreach (array_keys($report['columns']) as $key) {
            $sheet->setCellValue([$col++, 1], __('reports.columns.'.$key));
        }
        $rowIndex = 2;
        foreach ($report['rows'] as $row) {
            $col = 1;
            foreach ($report['columns'] as $key => $kind) {
                $value = $row[$key] ?? null;
                $cell = [$col, $rowIndex];
                match ($kind) {
                    'money' => $sheet->setCellValue($cell, $value === null ? null : $value / (10 ** $money->minor_unit)),
                    'int' => $sheet->setCellValue($cell, $value === null ? null : (int) $value),
                    'date' => $sheet->setCellValue($cell, $value ? ExcelDate::PHPToExcel(CarbonImmutable::parse($value)->startOfDay()) : null),
                    'datetime' => $sheet->setCellValue($cell, $value ? ExcelDate::PHPToExcel(SchoolTime::toSchoolTime($value)) : null),
                    default => $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING),
                };
                $format = match ($kind) {
                    'money' => $moneyFormat, 'int' => '#,##0', 'date' => 'dd/mm/yyyy', 'datetime' => 'dd/mm/yyyy hh:mm', default => null,
                };
                if ($format) {
                    $sheet->getStyle($cell)->getNumberFormat()->setFormatCode($format);
                }
                $col++;
            }
            $rowIndex++;
        }

        $lastColumn = Coordinate::stringFromColumnIndex(count($report['columns']));
        $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:{$lastColumn}".max(1, $rowIndex - 1));
        foreach (range(1, count($report['columns'])) as $i) {
            $sheet->getColumnDimensionByColumn($i)->setAutoSize(true);
        }

        return $book;
    }

    private function result(array $columns, array $rows): array
    {
        return ['columns' => $columns, 'rows' => array_map(fn ($r) => (array) $r, $rows)];
    }
}
