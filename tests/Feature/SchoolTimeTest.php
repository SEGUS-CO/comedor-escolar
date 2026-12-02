<?php

namespace Tests\Feature;

use App\Models\School;
use App\Support\CurrentSchool;
use App\Support\SchoolTime;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class SchoolTimeTest extends TestCase
{
    public function test_formats_an_utc_instant_in_the_current_school_time_zone(): void
    {
        app(CurrentSchool::class)->set(new School(['timezone' => 'America/Bogota']));

        $this->assertSame('01/12/2026 12:30', SchoolTime::format('2026-12-01 17:30:00+00'));
        $this->assertSame('01/12/2026 12:30', SchoolTime::format(CarbonImmutable::parse('2026-12-01 17:30', 'UTC')));
        // A Carbon in any other zone is the same instant
        $this->assertSame('01/12/2026 12:30', SchoolTime::format(CarbonImmutable::parse('2026-12-01 18:30', 'Europe/Madrid')));
    }

    public function test_crosses_midnight_correctly(): void
    {
        app(CurrentSchool::class)->set(new School(['timezone' => 'America/Bogota']));

        // 02:00 UTC on Dec 2nd is still Dec 1st in Bogotá
        $this->assertSame('01/12/2026 21:00', SchoolTime::format('2026-12-02 02:00:00'));
    }

    public function test_each_school_sees_its_own_local_time(): void
    {
        app(CurrentSchool::class)->set(new School(['timezone' => 'Europe/Madrid']));

        $this->assertSame('01/12/2026 18:30', SchoolTime::format('2026-12-01 17:30:00+00'));
    }

    public function test_falls_back_to_display_timezone_without_school(): void
    {
        config(['app.display_timezone' => 'America/Mexico_City']);

        $this->assertSame('01/12/2026 11:30', SchoolTime::format('2026-12-01 17:30:00+00'));
    }

    public function test_calendar_dates_are_not_shifted(): void
    {
        app(CurrentSchool::class)->set(new School(['timezone' => 'Pacific/Auckland']));

        $this->assertSame('01/12/2026', SchoolTime::formatDate('2026-12-01'));
    }

    public function test_null_is_an_empty_string(): void
    {
        $this->assertSame('', SchoolTime::format(null));
        $this->assertSame('', SchoolTime::formatDate(null));
    }
}
