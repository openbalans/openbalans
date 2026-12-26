<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\Connection;
use LogicException;

/** Empties every table that has rows, around the triggers and foreign keys. The ways around the triggers are listed in ADR-0002. */
final class EmptyTables
{
    /** The row of the installation comes from its migration. */
    private const array KEPT = ['migrations', 'installation'];

    public static function in(Connection $connection): void
    {
        $schema = $connection->getSchemaBuilder();
        $tables = array_values(array_diff(array_column($schema->getTables($schema->getCurrentSchemaListing()), 'name'), self::KEPT));
        $filled = self::filled($connection, $tables);

        if ($filled !== []) {
            [$off, $empty, $on] = self::statements($connection, $filled);
            array_map($connection->unprepared(...), $off);

            // Otherwise a failure halfway leaves the triggers and foreign keys off for every later test.
            try {
                array_map($connection->unprepared(...), $empty);
            } finally {
                array_map($connection->unprepared(...), $on);
            }
        }

        if ($connection->table('installation')->count() !== 1) {
            throw new LogicException('A test changed the row of the installation.');
        }
    }

    /**
     * In one query, because most tables are empty already.
     *
     * @param  list<string>  $tables
     * @return list<string>
     */
    private static function filled(Connection $connection, array $tables): array
    {
        $query = $connection->query();

        foreach ($tables as $key => $table) {
            $query->selectSub($connection->table($table)->selectRaw('1')->limit(1), "t{$key}");
        }

        $hasRows = $tables === [] ? [] : (array) $query->first();

        return array_values(array_filter($tables, fn (int $key): bool => isset($hasRows["t{$key}"]), ARRAY_FILTER_USE_KEY));
    }

    /**
     * What turns the triggers and foreign keys off, what empties the tables and what turns them back on.
     *
     * @param  list<string>  $tables
     * @return array{list<string>, list<string>, list<string>}
     */
    private static function statements(Connection $connection, array $tables): array
    {
        $wrapped = array_map($connection->getQueryGrammar()->wrapTable(...), $tables);

        return match ($connection->getDriverName()) {
            'pgsql' => [
                ['set session_replication_role = replica'],
                ['truncate '.implode(', ', $wrapped).' cascade'],
                ['set session_replication_role = origin'],
            ],
            'sqlsrv' => [
                array_map(fn (string $table): string => "disable trigger all on {$table}; alter table {$table} nocheck constraint all", $wrapped),
                array_map(fn (string $table): string => "delete from {$table}", $wrapped),
                array_map(fn (string $table): string => "alter table {$table} with check check constraint all; enable trigger all on {$table}", $wrapped),
            ],
            'sqlite' => self::sqliteStatements($connection, $tables, $wrapped),
            default => [
                ['set foreign_key_checks = 0'],
                array_map(fn (string $table): string => "truncate table {$table}", $wrapped),
                ['set foreign_key_checks = 1'],
            ],
        };
    }

    /**
     * SQLite cannot turn a trigger off, so it drops and recreates the triggers of these tables.
     *
     * @param  list<string>  $tables
     * @param  list<string>  $wrapped
     * @return array{list<string>, list<string>, list<string>}
     */
    private static function sqliteStatements(Connection $connection, array $tables, array $wrapped): array
    {
        $triggers = $connection->table('sqlite_master')->where('type', 'trigger')->whereIn('tbl_name', $tables)->get(['name', 'sql']);
        $foreignKeys = (int) $connection->scalar('pragma foreign_keys');

        return [
            ['pragma foreign_keys = off', ...$triggers->map(fn (object $trigger): string => 'drop trigger '.$connection->getQueryGrammar()->wrap($trigger->name))],
            array_map(fn (string $table): string => "delete from {$table}", $wrapped),
            [...$triggers->pluck('sql'), "pragma foreign_keys = {$foreignKeys}"],
        ];
    }
}
