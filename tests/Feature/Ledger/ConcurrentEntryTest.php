<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\LedgerRows;
use Tests\Support\RefreshesLedger;

pest()->use(RefreshesLedger::class);

// Two connections that take turns. Waiting for a lock fails quickly, which shows that the lock is there.
beforeEach(function (): void {
    $default = config()->string('database.default');

    // Two connections never share an in-memory database, so SQLite uses a copy in a file here.
    if (config("database.connections.{$default}.database") === ':memory:') {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'ledger');
        DB::statement("vacuum into '{$this->file}'");
        config([
            'database.connections.file' => [...config()->array("database.connections.{$default}"), 'database' => $this->file, 'journal_mode' => 'wal'],
            'database.default' => $default = 'file',
        ]);
    }

    config(['database.connections.other' => config("database.connections.{$default}")]);

    foreach ([DB::connection(), DB::connection('other')] as $connection) {
        $connection->unprepared(match ($connection->getDriverName()) {
            'sqlite' => 'pragma busy_timeout = 100',
            'pgsql' => "set lock_timeout = '300ms'",
            'sqlsrv' => 'set lock_timeout 300',
            default => 'set innodb_lock_wait_timeout = 1',
        });
    }
});

afterEach(function (): void {
    DB::connection('other')->disconnect();

    if (isset($this->file)) {
        array_map(unlink(...), (array) glob($this->file.'*'));
    }
});

$begin = function (string $isolation): void {
    $other = DB::connection('other');
    $set = "set transaction isolation level {$isolation}";

    // PostgreSQL wants it inside the transaction, the others before. SQLite only has serializable.
    if (in_array($other->getDriverName(), ['mysql', 'mariadb', 'sqlsrv'], true)) {
        $other->unprepared($set);
    }
    $other->beginTransaction();
    if ($other->getDriverName() === 'pgsql') {
        $other->unprepared($set);
    }

    // The first query fixes what a repeatable read sees. Another table, because a serializable read would lock it.
    $other->table('migrations')->count();
};

$isSqlite = fn (): bool => LedgerRows::driver() === 'sqlite';
$oneWriter = 'SQLite has one writer at a time, and a transaction takes its turn at the start.';

// MariaDB itself refuses to read a row that changed after the transaction started.
$stale = ['mariadb' => 'LED-|Record has changed since last read'];

$waits = function (Closure $attempt): void {
    try {
        $attempt();
    } catch (QueryException $exception) {
        // The messages of SQLite, PostgreSQL, MySQL with MariaDB, and SQL Server.
        expect((string) $exception->getPrevious()?->getMessage())
            ->toMatch('/database is locked|due to lock timeout|Lock wait timeout exceeded|Lock request time out/');

        return;
    }
    test()->fail('The second connection did not wait.');
};

$addLine = fn (int $entry, ?string $connection = null): bool => DB::connection($connection)->table('journal_lines')->insert(LedgerRows::line($entry));

it('does not finalize while another connection adds a line (LED-1)', function () use ($waits, $addLine): void {
    $entry = LedgerRows::draft(LedgerRows::period());

    DB::beginTransaction();
    $addLine($entry);
    $waits(fn (): int => LedgerRows::finalize($entry, connection: 'other'));
    DB::commit();

    LedgerRows::assertRefused(fn (): int => LedgerRows::finalize($entry, connection: 'other'), 'LED-1:');
});

it('does not add a line while another connection finalizes (LED-2)', function () use ($waits, $addLine): void {
    $entry = LedgerRows::draft(LedgerRows::period());

    DB::beginTransaction();
    LedgerRows::finalize($entry);
    $waits(fn (): bool => $addLine($entry, 'other'));
    DB::commit();

    LedgerRows::assertRefused(fn (): bool => $addLine($entry, 'other'), 'LED-2:');
});

it('sees lines that were added after its own transaction started (LED-1)', function (string $isolation, array $line) use ($begin, $stale): void {
    $entry = LedgerRows::draft(LedgerRows::period());

    $begin($isolation);
    DB::table('journal_lines')->insert(LedgerRows::line($entry, $line));

    LedgerRows::assertRefused(fn (): int => LedgerRows::finalize($entry, connection: 'other'), 'LED-1:', $stale);
    DB::purge('other');
    expect(DB::table('journal_entries')->value('status'))->toBe('draft');
})->with(['read committed', 'repeatable read', 'serializable'])->with([
    'amount' => [[1, 'USD', 0]],
    'base amount' => [[0, 'USD', 1]],
])->skip($isSqlite, $oneWriter);

it('does not move the dates of a period that got an entry in the meantime (LED-8)', function (string $isolation) use ($begin, $stale): void {
    $period = LedgerRows::period();

    $begin($isolation);
    LedgerRows::final($period);

    LedgerRows::assertRefused(fn () => DB::connection('other')->table('periods')->where('id', $period)->update(['ends_on' => '2026-01-10']), 'LED-8:', $stale);
})->with(['read committed', 'repeatable read', 'serializable'])->skip($isSqlite, $oneWriter);

it('does not close a period while another connection finalizes in it (LED-8)', function () use ($waits): void {
    $period = LedgerRows::period();
    $entry = LedgerRows::draft($period);
    $close = fn (): int => DB::connection('other')->table('periods')->where('id', $period)->update(['closed_at' => '2026-02-01 12:00:00']);

    DB::beginTransaction();
    LedgerRows::finalize($entry);
    $waits($close);
    DB::commit();

    expect($close())->toBe(1);
});

it('does not finalize while another connection closes the period (LED-8)', function () use ($waits): void {
    $period = LedgerRows::period();
    $entry = LedgerRows::draft($period);

    DB::beginTransaction();
    DB::table('periods')->where('id', $period)->update(['closed_at' => '2026-02-01 12:00:00']);
    $waits(fn (): int => LedgerRows::finalize($entry, connection: 'other'));
    DB::commit();

    LedgerRows::assertRefused(fn (): int => LedgerRows::finalize($entry, connection: 'other'), 'LED-8:');
});

it('lets two connections finalize in the same period', function (): void {
    $period = LedgerRows::period();
    // Each in its own journal, because the numbers of one journal follow each other (LED-7).
    [$one, $two] = [LedgerRows::draft($period), LedgerRows::draft($period, values: ['journal_id' => LedgerRows::journal(code: 'VRK')])];

    DB::beginTransaction();
    LedgerRows::finalize($one);
    expect(LedgerRows::finalize($two, connection: 'other'))->toBe(1);
    DB::commit();
})->skip($isSqlite, $oneWriter);

it('does not change the books while another connection finalizes an entry in them (LED-2)', function (Closure $change) use ($waits): void {
    $entry = LedgerRows::draft(LedgerRows::period());

    DB::beginTransaction();
    LedgerRows::finalize($entry);
    $waits(fn (): int => $change(DB::connection('other')));
    DB::commit();
})->with([
    'block the account' => [fn (Connection $other): int => $other->table('accounts')->update(['blocked_at' => '2026-02-01 12:00:00'])],
    'change its code' => [fn (Connection $other): int => $other->table('accounts')->update(['code' => '4501'])],
    'remove its RGS code' => [fn (Connection $other): int => $other->table('account_rgs_mappings')->delete()],
    'block the journal' => [fn (Connection $other): int => $other->table('journals')->update(['blocked_at' => '2026-02-01 12:00:00'])],
]);

it('does not finalize while another connection changes the books (LED-2)', function (string $table) use ($waits): void {
    $entry = LedgerRows::draft(LedgerRows::period());

    DB::beginTransaction();
    $table === 'account_rgs_mappings' ? DB::table($table)->delete() : DB::table($table)->update(['blocked_at' => '2026-02-01 12:00:00']);
    $waits(fn (): int => LedgerRows::finalize($entry, ['number' => 1], 'other'));
    DB::commit();

    LedgerRows::assertRefused(fn (): int => LedgerRows::finalize($entry), 'LED-2:');
})->with(['accounts', 'account_rgs_mappings', 'journals']);

it('lets another administration add lines while the newest entry is being finalized', function (): void {
    $newest = LedgerRows::draft(LedgerRows::period());
    $administration = LedgerRows::administration(2);
    $period = LedgerRows::period(['administration_id' => $administration]);
    LedgerRows::journal($administration);
    LedgerRows::account($administration);

    DB::beginTransaction();
    LedgerRows::finalize($newest);
    $entry = LedgerRows::draft($period, values: ['administration_id' => $administration], connection: 'other');
    expect(LedgerRows::finalize($entry, connection: 'other'))->toBe(1);
    DB::commit();
})->skip($isSqlite, $oneWriter);

it('does not add two overlapping periods at the same time (LED-8)', function () use ($waits): void {
    LedgerRows::administration();

    DB::beginTransaction();
    LedgerRows::period();
    $waits(fn (): int => LedgerRows::period(['starts_on' => '2026-01-31', 'ends_on' => '2026-02-28'], 'other'));
    DB::commit();

    LedgerRows::assertRefused(fn (): int => LedgerRows::period(['starts_on' => '2026-01-31', 'ends_on' => '2026-02-28'], 'other'), 'LED-8:');
});

it('sees a period that was added after its own transaction started (LED-8)', function (string $isolation) use ($begin, $stale): void {
    LedgerRows::administration();

    $begin($isolation);
    LedgerRows::period();

    LedgerRows::assertRefused(fn (): int => LedgerRows::period(['ends_on' => '2026-01-01'], 'other'), 'LED-8:', $stale);
})->with(['read committed', 'repeatable read', 'serializable'])->skip($isSqlite, $oneWriter);

it('sees current rows from a snapshot on SQL Server (LED-1, LED-2, LED-8)', function (): void {
    DB::unprepared('alter database current set allow_snapshot_isolation on');
    $period = LedgerRows::period();
    [$closing, $changing, $finalizing] = [LedgerRows::february(), LedgerRows::draft($period), LedgerRows::draft($period)];
    $late = LedgerRows::draft($closing, values: ['entry_date' => '2026-02-01']);
    $other = DB::connection('other');

    // One at a time, because a refusal ends the snapshot.
    foreach ([
        'LED-8:' => [fn () => DB::table('periods')->where('id', $closing)->update(['closed_at' => '2026-03-01 12:00:00']), fn (): int => LedgerRows::finalize($late, connection: 'other')],
        'LED-1:' => [fn () => DB::table('journal_lines')->insert(LedgerRows::line($changing)), fn (): int => LedgerRows::finalize($changing, connection: 'other')],
        'LED-2:' => [fn (): int => LedgerRows::finalize($finalizing), fn () => $other->table('journal_lines')->insert(LedgerRows::line($finalizing))],
    ] as $reason => [$change, $attempt]) {
        $other->unprepared('set transaction isolation level snapshot');
        $other->beginTransaction();
        $other->table('journal_lines')->count();
        $change();
        LedgerRows::assertRefused($attempt, $reason.'|Snapshot isolation transaction aborted');
        $other->rollBack();
    }
})->skip(fn (): bool => LedgerRows::driver() !== 'sqlsrv', 'Only SQL Server has this level.');
