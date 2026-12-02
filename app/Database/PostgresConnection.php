<?php

namespace App\Database;

use Illuminate\Database\PostgresConnection as BaseConnection;

/**
 * pgsql connection using the grammar that keeps date offsets.
 * Registered in AppServiceProvider::register() with Connection::resolverFor('pgsql', ...).
 */
class PostgresConnection extends BaseConnection
{
    protected function getDefaultQueryGrammar()
    {
        return new PostgresGrammar($this);
    }
}
