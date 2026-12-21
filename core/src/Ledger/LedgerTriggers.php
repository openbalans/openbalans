<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger;

use Closure;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Finder\SplFileInfo;
use Throwable;

use function array_column;
use function array_filter;
use function array_map;
use function array_values;
use function explode;
use function implode;
use function in_array;
use function preg_match_all;
use function rescue;
use function str_replace;

/** The triggers that protect final entries and closed periods, see ADR-0002. For migrations and checks only. */
final class LedgerTriggers
{
    private const array PARTS = ['create', 'create-entries', 'create-lines', 'create-books'];

    /** Starts by dropping them, so a migration that failed halfway can run again. */
    public static function create(): void
    {
        self::drop();
        array_map(self::run(...), self::PARTS);
    }

    /** Creates and drops a harmless trigger first, so a missing privilege shows while the others still stand. */
    public static function drop(): void
    {
        self::run('probe');
        self::run('drop');
    }

    /**
     * Every migration that changes a ledger table or administrations does it in here: SQLite rebuilds the table, which
     * loses its triggers, or stops halfway because a trigger on another table needs it.
     * Nothing protects the ledger meanwhile, so only run it in maintenance mode.
     *
     * @param  Closure(): void  $change
     */
    public static function without(Closure $change): void
    {
        self::drop();

        try {
            $change();
        } catch (Throwable $exception) {
            // Restoring fails too in a transaction that PostgreSQL has given up. The first error is the one that matters.
            rescue(self::create(...));

            throw $exception;
        }

        self::create();
    }

    /**
     * Compares names only, not what the triggers do.
     *
     * @return list<string> the triggers that are not there or switched off
     */
    public static function missing(): array
    {
        preg_match_all('/^create trigger (\w+)/m', implode("\n", array_map(self::sql(...), self::PARTS)), $expected);

        $installed = array_column(DB::select(self::sql('list')), 'name');

        return array_values(array_filter($expected[1], fn (string $name): bool => ! in_array($name, $installed, true)));
    }

    // One statement at a time: SQL Server takes one trigger per batch, and MySQL hides errors after the first statement.
    private static function run(string $file): void
    {
        foreach (explode("\n-- next\n", self::sql($file)) as $statement) {
            DB::statement($statement);
        }
    }

    /** MariaDB uses the files of MySQL. A database without a directory fails here. */
    private static function sql(string $file): string
    {
        $driver = str_replace('mariadb', 'mysql', DB::connection()->getDriverName());
        $path = __DIR__.'/../../database/triggers/'.$driver.'/'.$file.'.sql';

        return new SplFileInfo($path, $path, $path)->getContents();
    }
}
