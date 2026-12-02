<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Throwable;

/**
 * Business errors raised by the database carry a CODE as message (INSUFFICIENT_BALANCE...) and
 * their parameters as JSON in DETAIL, under SQLSTATE class "CE". This class extracts them and
 * translates them with lang/{locale}/errors.php. The database never returns prose.
 */
final class DatabaseError
{
    /** The error code (e.g. ALREADY_CONSUMED_TODAY), or null if it is not a business error. */
    public static function code(Throwable $e): ?string
    {
        $info = self::errorInfo($e);
        if ($info === null || ! str_starts_with((string) $info[0], 'CE')) {
            return null;
        }

        return preg_match('/ERROR:\s+([A-Z][A-Z0-9_]+)\s*$/m', (string) $info[2], $m) ? $m[1] : null;
    }

    /** @return array<string, mixed> parameters from DETAIL (JSON), dates formatted for display. */
    public static function params(Throwable $e): array
    {
        $info = self::errorInfo($e);
        if ($info === null || ! preg_match('/DETAIL:\s+(\{.*\})\s*$/m', (string) $info[2], $m)) {
            return [];
        }
        $params = json_decode($m[1], true) ?: [];
        if (isset($params['date'])) {
            $params['date'] = SchoolTime::formatDate($params['date']);
        }

        return $params;
    }

    /** Translated message for people, or null if it is not a business error. */
    public static function message(Throwable $e): ?string
    {
        $code = self::code($e);

        return $code === null ? null : __("errors.{$code}", self::params($e));
    }

    /** @return array{0:string,1:mixed,2:string}|null */
    private static function errorInfo(Throwable $e): ?array
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if (($current instanceof QueryException || $current instanceof \PDOException) && ! empty($current->errorInfo)) {
                return $current->errorInfo;
            }
        }

        return null;
    }
}
