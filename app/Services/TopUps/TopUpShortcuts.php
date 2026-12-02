<?php

namespace App\Services\TopUps;

use App\Models\School;
use Carbon\CarbonInterface;

/**
 * Quick-pick quantities of the top-up screens, configurable per school (schools.top_up_shortcuts).
 * An entry is {"label": "...", "units": N} or {"label": "...", "kind": "REST_OF_MONTH"}; the latter is
 * the number of school days left in the month, counted Monday to Friday from today (inclusive),
 * without public holidays (docs/ASSUMPTIONS.md).
 */
class TopUpShortcuts
{
    public const REST_OF_MONTH = 'REST_OF_MONTH';

    public const MAX = 8;

    /** @return list<array{label: string, units: int}> */
    public static function forSchool(School $school, CarbonInterface $today): array
    {
        $result = [];
        foreach (self::configured($school) as $entry) {
            $units = ($entry['kind'] ?? null) === self::REST_OF_MONTH ? self::weekdaysLeftInMonth($today) : (int) ($entry['units'] ?? 0);
            if ($units < 1) {
                continue;   // e.g. "rest of the month" on the last weekend of the month
            }
            $label = trim((string) ($entry['label'] ?? ''));
            $result[] = ['label' => $label === '' ? (string) $units : $label.' ('.$units.')', 'units' => $units];
        }

        return $result;
    }

    /**
     * The school's list, or the defaults (labels translated) when it has none.
     *
     * @return list<array{label?: string, units?: int, kind?: string}>
     */
    public static function configured(School $school): array
    {
        $list = $school->top_up_shortcuts;
        if (is_string($list)) {
            $list = json_decode($list, true);
        }

        return is_array($list) && $list !== [] ? array_values($list) : [
            ['units' => 1], ['units' => 5], ['units' => 10], ['units' => 20],
            ['label' => __('top_ups.shortcuts.rest_of_month'), 'kind' => self::REST_OF_MONTH],
            ['label' => __('top_ups.shortcuts.school_year'), 'units' => (int) config('comedor.school_year_meals')],
        ];
    }

    /** Monday-to-Friday days from $today (inclusive) to the end of its month. */
    public static function weekdaysLeftInMonth(CarbonInterface $today): int
    {
        $days = 0;
        for ($d = $today->copy()->startOfDay(), $end = $today->copy()->endOfMonth(); $d->lte($end); $d = $d->addDay()) {
            $days += $d->isWeekday() ? 1 : 0;
        }

        return $days;
    }
}
