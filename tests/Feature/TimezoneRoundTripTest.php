<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * T27: an instant must survive the trip PHP -> PostgreSQL -> PHP unchanged, whatever the zone of
 * the Carbon. Guards against the 5-hour shift fixed by App\Database\PostgresGrammar.
 */
class TimezoneRoundTripTest extends TestCase
{
    use DatabaseTransactions;

    public function test_connection_runs_as_application_role_in_utc(): void
    {
        $this->actAsApplicationRole();
        $row = DB::selectOne("SELECT current_user AS u, current_setting('TimeZone') AS tz");

        $this->assertSame('comedor_app', $row->u);
        $this->assertSame('UTC', $row->tz);
        $this->assertSame('UTC', config('app.timezone'));
    }

    public static function zones(): array
    {
        return [['America/Bogota'], ['UTC'], ['Europe/Madrid'], ['Asia/Tokyo']];
    }

    #[DataProvider('zones')]
    public function test_instant_round_trips_without_shift(string $zone): void
    {
        $this->actAsApplicationRole();
        DB::statement('CREATE TEMP TABLE tz_round_trip (at TIMESTAMPTZ) ON COMMIT DROP');

        $instant = CarbonImmutable::parse('2026-12-01 12:30:00', 'America/Bogota')->setTimezone($zone);
        DB::table('tz_round_trip')->insert(['at' => $instant]);

        $this->assertSame('2026-12-01 17:30:00+00', DB::selectOne('SELECT at::text AS a FROM tz_round_trip')->a);
        $this->assertTrue(CarbonImmutable::parse(DB::table('tz_round_trip')->value('at'))->equalTo($instant));
    }
}
