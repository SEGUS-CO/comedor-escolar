<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * The request context the database relies on (RLS policies, money functions, audit trail):
 * app.school_id and app.user_id. See docs/DATABASE.md, "Session context".
 *
 * Values are session-level (not transaction-local) because Laravel does not wrap a request in a
 * transaction; ResetDatabaseContext clears them at the start of every request so a reused
 * connection never carries over the previous request's school or user.
 */
final class DatabaseContext
{
    public static function setSchool(?int $schoolId): void
    {
        self::set('app.school_id', $schoolId);
    }

    public static function setUser(?int $userId): void
    {
        self::set('app.user_id', $userId);
    }

    /** Who and from where, for the audit trigger (audit_log.user_login, ip_address, user_agent). */
    public static function setAudit(?string $login, ?string $ip, ?string $userAgent): void
    {
        DB::select(
            "SELECT set_config('app.user_login', ?, false), set_config('app.ip_address', ?, false),
                    set_config('app.user_agent', ?, false)",
            [(string) $login, (string) $ip, mb_substr((string) $userAgent, 0, 500)]
        );
    }

    public static function reset(): void
    {
        DB::select(
            "SELECT set_config('app.school_id', '', false), set_config('app.user_id', '', false),
                    set_config('app.user_login', '', false), set_config('app.ip_address', '', false),
                    set_config('app.user_agent', '', false)"
        );
    }

    private static function set(string $name, ?int $value): void
    {
        DB::select('SELECT set_config(?, ?, false)', [$name, $value === null ? '' : (string) $value]);
    }
}
