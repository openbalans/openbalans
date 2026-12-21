<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

/**
 * RefreshDatabase, but it empties the ledger after each test instead of rolling back a transaction: SQL Server ends the
 * whole transaction when a trigger refuses a statement. The ways around the triggers used here are listed in ADR-0002.
 */
trait RefreshesLedger
{
    use RefreshDatabase;

    public function beginDatabaseTransaction(): void
    {
        $name = config()->string('database.default');

        $this->beforeApplicationDestroyed(function () use ($name): void {
            if ($this->usingInMemoryDatabase($name)) {
                // It lives as long as its connection, and migrate:fresh makes a new one.
                RefreshDatabaseState::$inMemoryConnections[$name] = DB::connection($name)->getPdo();
            } else {
                // A failed test may leave a transaction open.
                DB::purge($name);
            }

            $connection = DB::connection($name);
            array_map($connection->unprepared(...), $this->statementsToEmptyLedger($connection));
        });
    }

    /** @return list<string> */
    private function statementsToEmptyLedger(Connection $connection): array
    {
        $tables = [
            'action_log', 'journal_lines', 'journal_sequences', 'journal_entries', 'periods', 'fiscal_years', 'journals', 'account_rgs_mappings', 'accounts',
            'administrations',
        ];

        return match ($connection->getDriverName()) {
            'pgsql' => [
                'set session_replication_role = replica',
                'truncate '.implode(', ', $tables).' cascade',
                'set session_replication_role = origin',
            ],
            'sqlsrv' => [
                ...array_map(fn (string $table): string => "disable trigger all on {$table}", $tables),
                ...array_map(fn (string $table): string => "delete from {$table}", $tables),
                ...array_map(fn (string $table): string => "enable trigger all on {$table}", $tables),
            ],
            'sqlite' => [
                ...$connection->table('sqlite_master')->where('type', 'trigger')->pluck('name')->map(fn (string $name): string => "drop trigger {$name}"),
                ...array_map(fn (string $table): string => "delete from {$table}", $tables),
                ...$connection->table('sqlite_master')->where('type', 'trigger')->pluck('sql'),
            ],
            default => [
                'set foreign_key_checks = 0',
                ...array_map(fn (string $table): string => "truncate table {$table}", $tables),
                'set foreign_key_checks = 1',
            ],
        };
    }
}
