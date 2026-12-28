<?php

declare(strict_types=1);

namespace Openbalans\Core;

use Illuminate\Database\Connectors\SqlServerConnector as LaravelConnector;
use PDO;

final class SqlServerConnector extends LaravelConnector
{
    /**
     * Laravel prepares the statement, and SQL Server forgets a SET from a prepared statement when it ends. Without the
     * level a pooled session keeps that of whoever used it before, and a stricter one makes other postings wait (ADR-0002).
     *
     * @param  PDO  $connection
     * @param  array<string, mixed>  $config
     */
    #[\Override]
    protected function configureIsolationLevel($connection, array $config): void
    {
        $level = $config['isolation_level'] ?? null;

        if (is_string($level)) {
            $connection->exec("set transaction isolation level {$level}");
        }
    }
}
