<?php

namespace Tests\Unit;

use App\Models\School;
use App\Services\TopUps\TopUpShortcuts;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class TopUpShortcutsTest extends TestCase
{
    public function test_school_days_left_in_the_month_count_monday_to_friday_from_today(): void
    {
        $this->assertSame(22, TopUpShortcuts::weekdaysLeftInMonth(CarbonImmutable::parse('2026-12-02')));   // Wednesday
        $this->assertSame(4, TopUpShortcuts::weekdaysLeftInMonth(CarbonImmutable::parse('2026-12-26')));    // Saturday
        $this->assertSame(0, TopUpShortcuts::weekdaysLeftInMonth(CarbonImmutable::parse('2027-01-30')));    // last weekend
        $this->assertSame(1, TopUpShortcuts::weekdaysLeftInMonth(CarbonImmutable::parse('2026-12-31')));    // Thursday
    }

    public function test_configured_list_with_rest_of_month(): void
    {
        $school = new School(['top_up_shortcuts' => [
            ['label' => 'Semana', 'units' => 5],
            ['label' => 'Lo que queda del mes', 'kind' => TopUpShortcuts::REST_OF_MONTH],
            ['units' => 40],
        ]]);
        $this->assertSame([
            ['label' => 'Semana (5)', 'units' => 5],
            ['label' => 'Lo que queda del mes (22)', 'units' => 22],
            ['label' => '40', 'units' => 40],
        ], TopUpShortcuts::forSchool($school, CarbonImmutable::parse('2026-12-02')));

        // "rest of the month" disappears when no school day is left
        $this->assertCount(2, TopUpShortcuts::forSchool($school, CarbonImmutable::parse('2027-01-30')));
    }

    public function test_defaults_when_the_school_has_none(): void
    {
        $units = array_column(TopUpShortcuts::forSchool(new School, CarbonImmutable::parse('2026-12-02')), 'units');
        $this->assertSame([1, 5, 10, 20, 22, 200], $units);
    }
}
