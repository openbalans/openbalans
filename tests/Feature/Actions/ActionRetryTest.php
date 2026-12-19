<?php

declare(strict_types=1);

use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\OutcomeUnknown;
use Openbalans\Contracts\Actions\Output;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Probes\InstallationProbe;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Models\LoggedAction;
use Openbalans\Platform\Runner\Permissions;
use Openbalans\Platform\Transaction;
use Tests\Support\Actions\BrokenConnection;
use Tests\Support\Actions\CreateNote;
use Tests\Support\Actions\FixedPermissions;
use Tests\Support\Actions\Probe;

require_once __DIR__.'/../../Support/Installation/probes.php';

// A database file of its own, because only a real outermost transaction is tried again.
beforeEach(function (): void {
    $this->file = sys_get_temp_dir().'/openbalans-'.Str::uuid().'.sqlite';
    touch($this->file);
    config(['database.connections.retry' => [...config('database.connections.sqlite'), 'url' => null, 'database' => $this->file], 'database.default' => 'retry']);
    Artisan::call('migrate', ['--path' => [base_path('packages/platform/database/migrations'), base_path('tests/Support/Administrations/migrations')], '--realpath' => true]);
    DB::table('administrations')->insert(['name' => 'Bakkerij A']);
    app()->instance(Permissions::class, new FixedPermissions(Permission::cases()));

    $this->run = function (Closure $work): mixed {
        app()->instance('probe', $work);

        return app(Entrance::class)->enter(EntryPoint::Screen, new Requester(RequesterKind::User, '1'), 1, fn () => app(Runner::class)->run(Probe::class, ['id' => 1]));
    };
});

afterEach(function (): void {
    DB::purge('retry');
    File::delete($this->file);
});

it('logs once and starts jobs once when the transaction is tried again (QUE-1)', function (bool $nestedRefusal): void {
    $tries = $jobs = 0;

    ($this->run)(function (Changes $changes, Runner $runner) use (&$tries, &$jobs, $nestedRefusal): void {
        $changes->of('note', 1);
        $runner->run(CreateNote::class, ['body' => 'nested']);
        dispatch(function () use (&$jobs): void {
            $jobs++;
        });

        if ($nestedRefusal) {
            rescue(fn (): Output => $runner->run(CreateNote::class, []), report: false);
        }

        if (++$tries < 3) {
            throw new PDOException('database is locked');
        }
    });

    expect($tries)->toBe(3)
        ->and(DB::table('action_log')->pluck('action')->all())->toEqualCanonicalizing(['notes.create', 'notes.probe', ...($nestedRefusal ? ['notes.create'] : [])])
        ->and(DB::table('notes')->count())->toBe(1);
})->with([false, true]);

it('logs one failure when trying again does not help', function (): void {
    expect(fn () => ($this->run)(fn (): never => throw new PDOException('database is locked')))->toThrow(PDOException::class)
        ->and(DB::table('action_log')->pluck('result')->all())->toBe(['failed']);
});

it('returns the output when something fails after the commit, because the change stays', function (Closure $register): void {
    Exceptions::fake();

    $output = ($this->run)(function (Changes $changes, Runner $runner) use ($register): void {
        $changes->of('note', 1);
        $register($runner, fn () => DB::afterCommit(fn (): never => throw new RuntimeException('The queue is down.')));
    });

    expect($output->body)->toBe('probed')->and(DB::table('action_log')->pluck('result')->unique()->all())->toBe(['succeeded']);
    Exceptions::assertReported(RuntimeException::class);
})->with([
    'in the action' => [fn (Runner $runner, Closure $fail) => $fail()],
    'in a nested transaction' => [fn (Runner $runner, Closure $fail): mixed => Transaction::run($fail)],
    'in a nested action' => [function (Runner $runner, Closure $fail): void {
        $outer = app('probe');
        app()->instance('probe', function (Changes $changes) use ($fail): void {
            $changes->of('note', 2);
            $fail();
        });
        $runner->run(Probe::class, ['id' => 2]);
        app()->instance('probe', $outer);
    }],
]);

it('says that the outcome is unknown when it cannot find out whether the change was committed', function (): void {
    Exceptions::fake();
    $thrown = null;

    try {
        ($this->run)(function (Changes $changes): void {
            $changes->of('note', 1);
            DB::afterCommit(function (): never {
                LoggedAction::addGlobalScope('broken', fn (): never => throw new LogicException('The database is gone.'));

                throw new RuntimeException('The queue is down.');
            });
        });
    } catch (OutcomeUnknown $thrown) {
    }

    $row = DB::table('action_log')->sole();
    expect($row->result)->toBe('succeeded')
        ->and($thrown?->callId)->toBe($row->call_id)
        ->and($thrown?->getMessage())->toContain('unknown')->toContain('notes.probe')->toContain($row->call_id)->not->toContain('queue is down');
    Exceptions::assertReported(LogicException::class);
    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'The queue is down.');
});

it('finds out from the security log whether a change outside an administration was committed', function (): void {
    Exceptions::fake();
    $tries = 0;
    app()->instance('probe', function (Changes $changes) use (&$tries): void {
        $changes->of('installation', 1);
        DB::afterCommit(fn (): never => throw new RuntimeException('The queue is down.'));

        if (++$tries < 3) {
            throw new PDOException('database is locked');
        }
    });
    $run = fn () => app(Entrance::class)->enterInstallation(EntryPoint::Screen, new Requester(RequesterKind::User, '1'), fn () => app(Runner::class)->run(InstallationProbe::class, ['id' => 1]));

    expect($run()->body)->toBe('probed')->and(DB::table('security_log')->pluck('result')->all())->toBe(['succeeded']);

    Event::listen(TransactionCommitting::class, fn (): never => throw new PDOException('MySQL server has gone away'));
    expect($run)->toThrow(OutcomeUnknown::class)->and(DB::table('security_log')->count())->toBe(1);
});

it('never logs success outside an administration after the connection was lost and the action went on (AUD-1)', function (): void {
    app()->instance('probe', function (Changes $changes): void {
        $changes->of('installation', 1);
        rescue(fn (): mixed => Transaction::run(function (): never {
            DB::connection()->setPdo(null);

            throw new PDOException('server has gone away');
        }), report: false);
    });

    expect(fn () => app(Entrance::class)->enterInstallation(EntryPoint::Screen, new Requester(RequesterKind::User, '1'), fn () => app(Runner::class)->run(InstallationProbe::class, ['id' => 1])))->toThrow(Exception::class)
        ->and(DB::table('security_log')->pluck('result')->all())->toBe(['failed']);
});

it('asks the connection that writes whether the change was committed', function (): void {
    Exceptions::fake();
    $empty = $this->file.'-replica';
    touch($empty);
    DB::purge('retry');
    config(['database.connections.retry.read' => ['database' => $empty], 'database.connections.retry.write' => ['database' => $this->file]]);

    try {
        $output = ($this->run)(function (Changes $changes): void {
            $changes->of('note', 1);
            DB::afterCommit(fn (): never => throw new RuntimeException('The queue is down.'));
        });
    } finally {
        File::delete($empty);
    }

    expect($output->body)->toBe('probed');
});

it('does not take its own uncommitted log entry for a commit when the rollback fails too', function (): void {
    Exceptions::fake();
    DB::connection()->setPdo(new BrokenConnection('sqlite:'.$this->file, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]));

    expect(fn () => ($this->run)(fn (Changes $changes): Changes => $changes->of('note', 1)))->toThrow(RuntimeException::class, 'The disk is full.')
        ->and(DB::table('action_log')->pluck('result')->all())->toBe(['failed']);
    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'The rollback failed.');
});

it('never logs success after the connection was lost inside the action and it went on (AUD-1)', function (Closure $start): void {
    $lose = function (): never {
        DB::connection()->setPdo(null);

        throw new PDOException('server has gone away');
    };

    $run = fn () => ($this->run)(function (Changes $changes, Runner $runner) use ($start, $lose): void {
        $changes->of('note', 1);
        $runner->run(CreateNote::class, ['body' => 'before']);
        rescue(fn () => $start($lose, $runner), report: false);
    });

    expect($run)->toThrow(Exception::class)
        ->and(DB::table('action_log')->pluck('result')->unique()->all())->toBe(['failed'])
        ->and(DB::table('notes')->count())->toBe(0);
})->with([
    'in a transaction' => [fn (Closure $lose): mixed => Transaction::run($lose)],
    'in a transaction of Laravel' => [fn (Closure $lose): mixed => DB::transaction($lose)],
    'in a nested action' => [function (Closure $lose, Runner $runner): void {
        app()->instance('probe', $lose);
        $runner->run(Probe::class, ['id' => 2]);
    }],
]);

it('tries everything again after a lock in a nested action, also when the outer action hides it', function (bool $isHidden): void {
    $tries = 0;
    LoggedAction::creating(function (LoggedAction $row) use (&$tries): void {
        if ($row->action === 'notes.create' && ++$tries === 1) {
            throw new PDOException('database is locked');
        }
    });

    ($this->run)(function (Changes $changes, Runner $runner) use ($isHidden): void {
        $changes->of('note', 1);
        $create = fn (): Output => $runner->run(CreateNote::class, ['body' => 'nested']);
        $isHidden ? rescue($create, report: false) : $create();
    });

    expect($tries)->toBe(2)
        ->and(DB::table('action_log')->pluck('result', 'action')->all())->toBe(['notes.create' => 'succeeded', 'notes.probe' => 'succeeded'])
        ->and(DB::table('action_log')->count())->toBe(2)
        ->and(DB::table('notes')->count())->toBe(1);
})->with(['passed on' => [false], 'hidden' => [true]]);

it('calls the outcome unknown when the connection is lost during the commit, because the server may still finish it (QUE-1)', function (): void {
    Exceptions::fake();
    Event::listen(TransactionCommitting::class, fn (): never => throw new PDOException('MySQL server has gone away'));

    expect(fn () => ($this->run)(fn (Changes $changes): Changes => $changes->of('note', 1)))->toThrow(OutcomeUnknown::class)
        ->and(DB::table('action_log')->count())->toBe(0);
    Exceptions::assertReported(PDOException::class);
});

it('logs a failure when the commit itself fails', function (): void {
    Event::listen(TransactionCommitting::class, function (): void {
        Event::forget(TransactionCommitting::class);

        throw new RuntimeException('The disk is full.');
    });

    expect(fn () => ($this->run)(fn (Changes $changes): Changes => $changes->of('note', 1)))->toThrow(RuntimeException::class, 'The disk is full.')
        ->and(DB::table('action_log')->pluck('result')->all())->toBe(['failed']);
});

it('tries again when the log entry hits a lock', function (): void {
    $tries = 0;
    LoggedAction::creating(function () use (&$tries): void {
        if (++$tries < 3) {
            throw new PDOException('database is locked');
        }
    });

    expect(($this->run)(fn (Changes $changes): Changes => $changes->of('note', 1))->body)->toBe('probed')->and($tries)->toBe(3);
});

it('runs an action of a job after the commit as a call of its own', function (): void {
    ($this->run)(function (Changes $changes): void {
        $changes->of('note', 1);
        DB::afterCommit(fn () => app(Runner::class)->run(CreateNote::class, ['body' => 'later']));
    });

    expect(DB::table('action_log')->pluck('action')->all())->toBe(['notes.probe', 'notes.create'])
        ->and(DB::table('notes')->pluck('body')->all())->toBe(['later']);
});

it('sends jobs after the commit on every queue outside the database (QUE-1)', function (?string $queueConnection, bool $isOutside): void {
    $previous = $_SERVER['DB_QUEUE_CONNECTION'] ?? null;
    $_SERVER['DB_QUEUE_CONNECTION'] = $queueConnection;

    try {
        $connections = array_filter((require config_path('queue.php'))['connections']);
    } finally {
        $_SERVER['DB_QUEUE_CONNECTION'] = $previous;
    }

    foreach ($connections as $name => $connection) {
        expect($connection['after_commit'])->toBe($name !== 'database' || $isOutside, $name);
    }
})->with([
    'default connection' => [null, false],
    'empty' => ['', false],
    'same connection' => [fn (): string => env('DB_CONNECTION', 'sqlite'), false],
    'other connection' => ['elsewhere', true],
]);
