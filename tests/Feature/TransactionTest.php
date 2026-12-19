<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Openbalans\Platform\Transaction;
use Symfony\Component\Process\Process;

// A database file of its own, without the transaction that RefreshDatabase puts around a test.
beforeEach(function (): void {
    $this->file = sys_get_temp_dir().'/openbalans-'.Str::uuid().'.sqlite';
    touch($this->file);

    foreach (['first', 'second'] as $name) {
        config(["database.connections.{$name}" => [...config('database.connections.sqlite'), 'url' => null, 'database' => $this->file]]);
    }

    config(['database.default' => 'first']);
    DB::statement('create table counters (value integer)');
    DB::table('counters')->insert(['value' => 0]);
});

afterEach(function (): void {
    DB::purge('first');
    DB::purge('second');
    File::delete($this->file);
});

it('tries the outermost transaction again after a lock', function (): void {
    $tries = 0;

    $result = Transaction::run(function () use (&$tries): string {
        DB::table('counters')->increment('value');

        return ++$tries < 3 ? throw new PDOException('database is locked') : 'done';
    }, 3);

    expect($result)->toBe('done')->and($tries)->toBe(3)->and(DB::table('counters')->value('value'))->toBe(1);
});

it('does not try again by default, or for another error', function (int $attempts, string $message): void {
    $tries = 0;

    expect(function () use (&$tries, $attempts, $message): void {
        Transaction::run(function () use (&$tries, $message): never {
            $tries++;

            throw new PDOException($message);
        }, $attempts);
    })->toThrow(PDOException::class, $message)->and($tries)->toBe(1);
})->with([
    'default' => [1, 'database is locked'],
    'other error' => [3, 'disk is full'],
]);

// What a deadlock and a lost connection leave behind in Laravel, without a server.
it('refuses further work and the commit after a lost transaction inside', function (Closure $loses): void {
    $inside = [];

    expect(function () use ($loses, &$inside): void {
        Transaction::run(function () use ($loses, &$inside): void {
            DB::table('counters')->increment('value');

            foreach ([$loses, fn (): int => DB::table('counters')->increment('value', 10)] as $work) {
                try {
                    Transaction::run($work);
                } catch (Throwable $exception) {
                    $inside[] = $exception->getMessage();
                }
            }
        }, 3);
    })->toThrow(RuntimeException::class, 'rolled back');

    expect($inside[0])->toMatch('/deadlock detected|gone away/')
        ->and($inside[1])->toContain('rolled back')
        ->and(DB::transactionLevel())->toBe(0)
        ->and(DB::table('counters')->value('value'))->toBe(0);

    Transaction::run(fn (): int => Transaction::run(fn (): int => DB::table('counters')->increment('value')));
    expect(DB::table('counters')->value('value'))->toBe(1);
})->with([
    'deadlock' => [fn (): never => throw new PDOException('deadlock detected')],
    'lost connection' => [function (): never {
        DB::connection()->setPdo(null);

        throw new PDOException('server has gone away');
    }],
]);

it('refuses further work and the commit when Laravel itself lost the transaction inside', function (): void {
    $further = null;

    expect(function () use (&$further): void {
        Transaction::run(function () use (&$further): void {
            DB::table('counters')->increment('value');
            rescue(fn () => DB::transaction(function (): never {
                DB::connection()->setPdo(null);

                throw new PDOException('server has gone away');
            }), report: false);
            rescue(fn (): mixed => Transaction::run(fn (): int => DB::table('counters')->increment('value', 10)), function (Throwable $exception) use (&$further): void {
                $further = $exception->getMessage();
            }, report: false);
        });
    })->toThrow(RuntimeException::class, 'rolled back')
        ->and((string) $further)->toContain('rolled back')
        ->and(DB::table('counters')->value('value'))->toBe(0);
});

it('reports why the work failed when the rollback finds that the connection is gone', function (): void {
    Exceptions::fake();
    DB::connection()->setPdo(new class('sqlite:'.$this->file, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]) extends PDO
    {
        public function rollBack(): never
        {
            throw new PDOException('server has gone away');
        }
    });

    expect(fn (): mixed => Transaction::run(fn (): never => throw new RuntimeException('The work failed.')))->toThrow(RuntimeException::class, 'The work failed.')
        ->and(DB::transactionLevel())->toBe(0);
    Exceptions::assertNotReported(Error::class);
});

it('refuses a second SQLite writer before it has read anything', function (): void {
    DB::connection('second')->statement('pragma busy_timeout = 50');

    DB::connection('first')->transaction(function (): void {
        $hasStarted = false;

        expect(function () use (&$hasStarted): void {
            DB::connection('second')->transaction(function () use (&$hasStarted): void {
                $hasStarted = true;
            });
        })->toThrow(PDOException::class, 'database is locked')->and($hasStarted)->toBeFalse();

        DB::connection('first')->table('counters')->increment('value');
    });

    DB::connection('second')->transaction(fn () => DB::connection('second')->table('counters')->increment('value'));

    expect(DB::table('counters')->value('value'))->toBe(2);
});

it('lets a second SQLite writer wait, so no change is lost', function (): void {
    $writer = new Process([PHP_BINARY, '-r', <<<'PHP'
        $db = new PDO('sqlite:'.$argv[1]);
        $db->exec('begin immediate');
        $value = $db->query('select value from counters')->fetchColumn();
        echo 'locked';
        usleep(300_000);
        $db->exec('update counters set value = '.($value + 1));
        $db->exec('commit');
        PHP, $this->file]);
    $writer->start();
    $writer->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'locked'));

    DB::transaction(function (): void {
        $value = (int) DB::table('counters')->value('value');
        DB::table('counters')->update(['value' => $value + 1]);
    });

    expect($writer->wait())->toBe(0)->and(DB::table('counters')->value('value'))->toBe(2);
});
