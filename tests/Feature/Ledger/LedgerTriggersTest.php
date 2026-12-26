<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Openbalans\Core\Ledger\LedgerTriggers;
use Tests\Support\LedgerRows;
use Tests\Support\RefreshesLedger;

pest()->use(RefreshesLedger::class);

$stillRefuses = function (): void {
    LedgerRows::assertRefused(fn () => DB::table('journal_entries')->update(['description' => 'Other']), 'LED-2:');
    LedgerRows::assertRefused(fn () => DB::table('journal_lines')->update(['description' => 'Other']), 'LED-2:');
    LedgerRows::assertRefused(fn () => DB::table('periods')->update(['ends_on' => '2026-01-30']), 'LED-8:');
    expect(LedgerTriggers::missing())->toBe([]);
};

it('changes the ledger tables without losing a trigger or a row (DB-2)', function () use ($stillRefuses): void {
    LedgerRows::final(LedgerRows::period());
    $resize = fn (int $length): Closure => function () use ($length): void {
        Schema::table('journal_entries', fn (Blueprint $table) => $table->string('description', $length)->change());
        Schema::table('journal_lines', fn (Blueprint $table) => $table->string('description', $length)->nullable()->change());
        Schema::table('periods', fn (Blueprint $table) => $table->dateTime('closed_at')->nullable()->change());
        Schema::table('periods', fn (Blueprint $table) => $table->dropForeign(['administration_id']));
        Schema::table('periods', fn (Blueprint $table) => $table->foreign('administration_id')->references('id')->on('administrations'));
    };

    LedgerTriggers::without($resize(300));
    $stillRefuses();
    LedgerTriggers::without($resize(255));
    $stillRefuses();

    expect(DB::table('journal_entries')->count())->toBe(1)->and(DB::table('journal_lines')->count())->toBe(2);
});

it('puts the triggers back when the change fails (DB-2)', function () use ($stillRefuses): void {
    LedgerRows::final(LedgerRows::period());

    expect(fn () => LedgerTriggers::without(fn (): never => throw new RuntimeException('Failed halfway.')))->toThrow(RuntimeException::class);
    $stillRefuses();
});

it('reports why the change failed, also when the triggers cannot come back yet (DB-2)', function () use ($stillRefuses): void {
    LedgerRows::final(LedgerRows::period());

    // After the first error PostgreSQL refuses everything else in the transaction. Undoing it restores the triggers.
    expect(fn () => DB::transaction(function (): void {
        LedgerTriggers::without(fn () => DB::statement('select * from nowhere'));
    }))->toThrow(QueryException::class, 'select * from nowhere');
    $stillRefuses();
});

it('keeps the triggers when it may not create new ones (DB-2)', function () use ($stillRefuses): void {
    LedgerRows::final(LedgerRows::period());
    $isRefused = true;
    DB::beforeExecuting(function (string $query) use (&$isRefused): void {
        throw_if($isRefused && str_contains($query, 'create trigger'), RuntimeException::class, 'permission denied');
    });

    expect(fn () => LedgerTriggers::without(fn (): null => null))->toThrow(RuntimeException::class, 'permission denied');
    $isRefused = false;
    $stillRefuses();
});

it('installs the triggers again over a migration that failed halfway (DB-2)', function () use ($stillRefuses): void {
    LedgerRows::final(LedgerRows::period());

    LedgerTriggers::create();
    $stillRefuses();
});

it('removes and restores the triggers with their migration (DB-2)', function () use ($stillRefuses): void {
    $migration = require base_path('core/database/migrations/ledger/2026_12_19_000002_guard_final_entries.php');
    LedgerRows::final(LedgerRows::period());

    $migration->down();
    expect(DB::table('journal_entries')->update(['description' => 'Other']))->toBe(1);
    $migration->up();
    $stillRefuses();
});

it('rebuilds a database that holds final entries (DB-2)', function (string $command): void {
    LedgerRows::final(LedgerRows::period());
    // Other tests may have added these tables, and expect them to stay.
    $this->app->make('migrator')->path(base_path('tests/Support/Administrations/migrations'));

    $this->artisan($command)->assertSuccessful();

    expect(DB::table('journal_entries')->count())->toBe(0)->and(LedgerTriggers::missing())->toBe([]);
})->with(['migrate:refresh', 'migrate:fresh']);

it('reports triggers that are gone, by name (DB-2)', function (): void {
    expect(Artisan::call('ledger:check-triggers'))->toBe(0)
        ->and(Artisan::output())->toContain('Every trigger is in place.');

    // Neither the first nor the last, and the others stay.
    $gone = match (LedgerRows::driver()) {
        'pgsql', 'sqlsrv' => ['journal_entries_guard', 'journal_lines_guard'],
        default => ['journal_entries_update', 'journal_lines_update'],
    };
    foreach ($gone as $trigger) {
        DB::unprepared("drop trigger {$trigger}".(LedgerRows::driver() === 'pgsql' ? ' on '.Str::beforeLast($trigger, '_') : ''));
    }

    expect(LedgerTriggers::missing())->toBe($gone)
        ->and(Artisan::call('ledger:check-triggers'))->toBe(1)
        ->and(Str::squish(Artisan::output()))->toContain("ERROR Missing or switched off: {$gone[0]}, {$gone[1]}.");

    LedgerTriggers::create();
    expect(LedgerTriggers::missing())->toBe([]);
});

// Without connecting, so every database is checked on each of them.
$queries = function (string $driver): array {
    config(['database.connections.pretended' => ['driver' => $driver, 'database' => 'none', 'prefix' => '']]);
    DB::purge('pretended');
    $default = config('database.default');
    DB::setDefaultConnection('pretended');

    try {
        return array_column(DB::connection()->pretend(fn () => LedgerTriggers::create()), 'query');
    } finally {
        DB::setDefaultConnection($default);
    }
};

it('has triggers for every supported database, and one set for MySQL and MariaDB (DB-2)', function () use ($queries): void {
    $sets = array_map($queries, ['pgsql' => 'pgsql', 'mysql' => 'mysql', 'sqlsrv' => 'sqlsrv', 'sqlite' => 'sqlite']);

    foreach ($sets as $set) {
        expect(implode("\n", $set))->toContain('drop ', 'create trigger', 'LED-1:', 'LED-2:', 'LED-8:');
    }
    expect($queries('mariadb'))->toBe($sets['mysql'])->and(array_unique($sets, SORT_REGULAR))->toHaveCount(4);
});

it('fails on a database without triggers (DB-2)', function () use ($queries): void {
    DB::extend('unknown', fn (array $config): SQLiteConnection => new SQLiteConnection(fn (): never => throw new LogicException, 'none', '', $config));

    expect(fn (): array => $queries('unknown'))->toThrow(RuntimeException::class, 'unknown');
});

it('reports a trigger that is switched off (DB-2)', function (): void {
    [$table, $trigger] = ['journal_lines', 'journal_lines_guard'];
    $isPostgres = LedgerRows::driver() === 'pgsql';

    DB::unprepared($isPostgres ? "alter table {$table} disable trigger {$trigger}" : "disable trigger {$trigger} on {$table}");
    expect(LedgerTriggers::missing())->toBe([$trigger]);
    DB::unprepared($isPostgres ? "alter table {$table} enable trigger {$trigger}" : "enable trigger {$trigger} on {$table}");
    expect(LedgerTriggers::missing())->toBe([]);
})->skip(fn (): bool => ! in_array(LedgerRows::driver(), ['pgsql', 'sqlsrv'], true), 'The other databases can only drop a trigger.');
