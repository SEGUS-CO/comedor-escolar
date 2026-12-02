<?php

namespace App\Database;

use Illuminate\Database\Query\Grammars\PostgresGrammar as BaseGrammar;

/**
 * Sends dates to PostgreSQL WITH their offset (2026-12-01 12:30:00-05:00).
 *
 * Laravel's default format ('Y-m-d H:i:s') drops the Carbon's time zone: a Bogotá time reached a
 * UTC session as if it were UTC and ended up 5 hours off (reproduced in Phase 0). With the offset,
 * Postgres converts correctly whatever the zone of the Carbon or of the session.
 * See docs/ARCHITECTURE.md, "Time and time zones".
 */
class PostgresGrammar extends BaseGrammar
{
    public function getDateFormat()
    {
        return 'Y-m-d H:i:sP';
    }
}
