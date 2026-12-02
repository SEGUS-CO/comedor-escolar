<?php

namespace App\Services\Dashboard;

use App\Support\SchoolTime;
use Illuminate\Support\Facades\DB;

/** Read-only figures for the dashboard. Every query runs under RLS (current school only). */
class DashboardService
{
    public function metrics(): array
    {
        $today = SchoolTime::today();
        $tz = SchoolTime::timezone();
        $weekStart = $today->startOfWeek();

        $meals = fn (string $from, string $to) => (int) DB::selectOne(
            "SELECT count(*) AS n FROM account_movements m
              WHERE m.movement_type = 'CONSUMPTION' AND m.consumed_on BETWEEN ? AND ?
                AND NOT EXISTS (SELECT 1 FROM account_movements r WHERE r.reverses_movement_id = m.id)",
            [$from, $to])->n;

        $topUpsToday = collect(DB::select(
            "SELECT channel, currency_code, count(*) AS n, sum(quantity_units) AS units, sum(total_amount_minor) AS amount
               FROM top_ups WHERE status = 'APPROVED' AND (created_at AT TIME ZONE ?)::date = ?
              GROUP BY channel, currency_code ORDER BY channel", [$tz, $today->toDateString()]));

        $perDay = collect(DB::select(
            "SELECT m.consumed_on AS day, count(*) AS n FROM account_movements m
              WHERE m.movement_type = 'CONSUMPTION' AND m.consumed_on > ?
                AND NOT EXISTS (SELECT 1 FROM account_movements r WHERE r.reverses_movement_id = m.id)
              GROUP BY m.consumed_on ORDER BY m.consumed_on", [$today->subDays(22)->toDateString()]));

        $outstanding = DB::selectOne(
            'SELECT coalesce(sum(b.balance_units), 0) AS units, count(*) FILTER (WHERE b.is_low_balance) AS low,
                    count(*) FILTER (WHERE b.balance_units = 0) AS zero, count(*) AS students
               FROM v_account_balances b JOIN students s ON s.id = b.student_id AND s.active AND s.deleted_at IS NULL');

        $lowList = DB::select(
            "SELECT s.id, s.first_names || ' ' || s.last_names AS name, s.grade_name, s.student_code, b.balance_units
               FROM v_account_balances b JOIN students s ON s.id = b.student_id AND s.active AND s.deleted_at IS NULL
              WHERE b.is_low_balance ORDER BY b.balance_units, s.last_names LIMIT 12");

        return [
            'mealsToday' => $meals($today->toDateString(), $today->toDateString()),
            'mealsWeek' => $meals($weekStart->toDateString(), $today->toDateString()),
            'topUpsToday' => $topUpsToday,
            'incomeToday' => (int) $topUpsToday->sum('amount'),
            'chart' => [
                'labels' => $perDay->map(fn ($r) => SchoolTime::formatDate($r->day))->all(),
                'values' => $perDay->map(fn ($r) => (int) $r->n)->all(),
            ],
            'outstanding' => $outstanding,
            'lowList' => $lowList,
        ];
    }
}
