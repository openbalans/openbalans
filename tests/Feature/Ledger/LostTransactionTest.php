<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Output;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Models\LoggedAction;
use Openbalans\Platform\Runner\Permissions;
use Openbalans\Platform\Transaction;
use Symfony\Component\Process\Process;
use Tests\Support\Actions\FixedPermissions;
use Tests\Support\Actions\NoteInput;
use Tests\Support\Actions\Probe;
use Tests\Support\LedgerRows;
use Tests\Support\RefreshesLedger;

pest()->use(RefreshesLedger::class);

$isSqlite = fn (): bool => LedgerRows::driver() === 'sqlite';

// Each time the caller catches the error of the lost transaction and carries on.
$carriesOn = function (Closure $loses): void {
    $inside = [];

    expect(function () use ($loses, &$inside): void {
        Transaction::run(function () use ($loses, &$inside): void {
            LedgerRows::february();

            foreach ([$loses, fn (): int => LedgerRows::period(['starts_on' => '2026-03-01', 'ends_on' => '2026-03-31'])] as $work) {
                try {
                    Transaction::run($work);
                } catch (Throwable $exception) {
                    $inside[] = $exception->getMessage();
                }
            }
        });
    })->toThrow(RuntimeException::class, 'rolled back');

    expect($inside)->toHaveCount(2)
        ->and($inside[0])->toMatch('/(?i)deadlock|gone away|terminat|kill|communication link|connection/')
        ->and($inside[1])->toContain('rolled back')
        ->and(DB::transactionLevel())->toBe(0)
        ->and(DB::table('periods')->count())->toBe(0);

    // The next one works as usual.
    Transaction::run(fn (): int => Transaction::run(fn (): int => LedgerRows::february()));
    expect(DB::table('periods')->count())->toBe(1);
};

it('commits nothing after a lost connection inside', function () use ($carriesOn): void {
    $administration = LedgerRows::administration();
    config(['database.connections.other' => config('database.connections.'.config()->string('database.default'))]);
    [$id, $kill] = match (LedgerRows::driver()) {
        'pgsql' => ['select pg_backend_pid()', 'select pg_terminate_backend(%d)'],
        'sqlsrv' => ['select @@spid', 'kill %d'],
        default => ['select connection_id()', 'kill %d'],
    };

    $carriesOn(function () use ($administration, $id, $kill): void {
        DB::connection('other')->unprepared(sprintf($kill, DB::scalar($id)));
        usleep(200_000);
        LedgerRows::period(['administration_id' => $administration]);
    });
})->skip($isSqlite, 'SQLite has no connection to lose.');

// Gives the work that ends in a deadlock, which this connection loses, and what to do when it is over.
$deadlock = function (): array {
    [$first, $second] = [LedgerRows::administration(), LedgerRows::administration(2)];
    $touch = fn (int $administration): int => DB::table('administrations')->where('id', $administration)->update(['updated_at' => '2026-01-01 00:00:00']);

    DB::unprepared(match (LedgerRows::driver()) {
        'pgsql' => "set deadlock_timeout = '100ms'",
        'sqlsrv' => 'set deadlock_priority low',
        default => 'set innodb_lock_wait_timeout = 10',
    });

    // It locks the second administration, says so and then waits for the first. MySQL and MariaDB undo the smallest change.
    $other = new Process([PHP_BINARY, '-r', <<<'PHP'
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $db = Illuminate\Support\Facades\DB::connection();
        if ($db->getDriverName() === 'pgsql') {
            $db->unprepared("set deadlock_timeout = '20s'");
        }
        $db->beginTransaction();
        $db->table('administrations')->insert(array_fill(0, 50, ['name' => 'Other']));
        $db->table('administrations')->where('id', $argv[2])->update(['updated_at' => '2026-01-02 00:00:00']);
        echo 'locked';
        $db->table('administrations')->where('id', $argv[1])->update(['updated_at' => '2026-01-02 00:00:00']);
        $db->rollBack();
        PHP, (string) $first, (string) $second], base_path(), timeout: 30);

    return [
        function () use ($other, $touch, $first, $second): void {
            $touch($first);
            $other->start();
            $other->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'locked'));
            $touch($second);
        },
        function () use ($other): void {
            expect($other->wait())->toBe(0);
        },
    ];
};

$oneWriter = 'SQLite has one writer at a time.';

it('commits nothing after a deadlock inside', function () use ($carriesOn, $deadlock): void {
    [$loses, $ends] = $deadlock();

    $carriesOn($loses);
    $ends();
})->skip($isSqlite, $oneWriter);

it('does not report success when a caught deadlock was the last thing that happened', function (bool $isNestedAfter) use ($deadlock): void {
    [$loses, $ends] = $deadlock();

    expect(fn (): mixed => Transaction::run(function () use ($loses, $isNestedAfter): void {
        LedgerRows::february();
        rescue($loses, report: false);

        if ($isNestedAfter) {
            rescue(fn (): mixed => Transaction::run(fn (): int => LedgerRows::period()), report: false);
        }
    }))->toThrow(RuntimeException::class, 'rolled back')
        ->and(DB::transactionLevel())->toBe(0)
        ->and(DB::table('periods')->count())->toBe(0);
    $ends();
})->with(['nothing after it' => false, 'a nested transaction after it' => true])->skip($isSqlite, $oneWriter);

it('never logs success when an action hides a deadlock (AUD-1)', function () use ($deadlock): void {
    $administration = LedgerRows::administration();
    [$loses, $ends] = $deadlock();
    app()->instance(Permissions::class, new FixedPermissions(Permission::cases()));
    app()->instance('probe', function (Changes $changes) use ($loses): void {
        $changes->of('note', 1);
        LedgerRows::february();
        rescue($loses, report: false);
    });

    expect(fn () => app(Entrance::class)->enter(EntryPoint::Screen, new Requester(RequesterKind::User, '1'), $administration,
        fn () => app(Runner::class)->run(Probe::class, ['id' => 1])))->toThrow(RuntimeException::class, 'rolled back')
        ->and(DB::table('action_log')->pluck('result')->all())->toBe(['failed'])
        ->and(DB::table('periods')->count())->toBe(0);
    $ends();
})->skip($isSqlite, $oneWriter);

it('stores a write once when an action hides a deadlock of a nested one and is tried again (QUE-1)', function () use ($deadlock): void {
    $administration = LedgerRows::administration();
    [$loses, $ends] = $deadlock();
    $tries = 0;
    app()->instance(Permissions::class, new FixedPermissions(Permission::cases()));
    app()->instance('probe', function (Changes $changes, Runner $runner, NoteInput $input) use ($loses, &$tries): void {
        $changes->of('note', $input->id);

        if ($input->id === 2) {
            if ($tries++ === 0) {
                $loses();
            }

            return;
        }

        rescue(fn (): Output => $runner->run(Probe::class, ['id' => 2]), report: false);
        // Stands for any administration data. The log is the only such table here.
        LoggedAction::query()->create(['call_id' => Str::uuid()->toString(), 'correlation_id' => Str::uuid()->toString(), 'action' => 'plain.write', 'result' => 'succeeded', 'occurred_at' => now()]);
    });

    app(Entrance::class)->enter(EntryPoint::Screen, new Requester(RequesterKind::User, '1'), $administration,
        fn () => app(Runner::class)->run(Probe::class, ['id' => 1]));

    expect($tries)->toBe(2)->and(DB::table('action_log')->where('action', 'plain.write')->count())->toBe(1);
    $ends();
})->skip($isSqlite, $oneWriter);
