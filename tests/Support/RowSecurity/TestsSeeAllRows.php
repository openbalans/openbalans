<?php

declare(strict_types=1);

namespace Tests\Support\RowSecurity;

use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Foundation\Application;
use LogicException;
use PDO;
use PDOException;
use WeakMap;

/**
 * Statements that a test makes itself see and write every row, as they did before row-level security. Those of the core and
 * the extensions do not: they get only what the policies of ADR-0020 allow. Only the test database has the policy for this.
 * It keeps track of the setting the way RowSecurity does, because asking for every statement makes the tests twice as slow.
 */
final class TestsSeeAllRows
{
    /** @var WeakMap<PDO, string> */
    private WeakMap $session;

    /** @var WeakMap<PDO, string> */
    private WeakMap $transaction;

    private function __construct(private readonly string $root, private readonly string $vendor)
    {
        $this->session = new WeakMap;
        $this->transaction = new WeakMap;
    }

    public static function watch(Application $app): void
    {
        $app->make('migrator')->path(__DIR__.'/migrations');
        $observer = new self($app->basePath().DIRECTORY_SEPARATOR, $app->basePath('vendor').DIRECTORY_SEPARATOR);
        $events = $app->make('events');
        $events->listen(ConnectionEstablished::class, fn (ConnectionEstablished $event) => $observer->add($event->connection));
        $events->listen(TransactionBeginning::class, fn (TransactionBeginning $event) => $event->connection->transactionLevel() === 1 ? $observer->forget($event->connection, null) : null);
        $events->listen(TransactionRolledBack::class, fn (TransactionRolledBack $event) => $observer->forget($event->connection, '?'));

        foreach ($app->make('db')->getConnections() as $connection) {
            $observer->add($connection);
        }
    }

    private function add(Connection $connection): void
    {
        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        $connection->beforeExecuting(function (string $query, array $bindings, Connection $connection): void {
            if ($connection->pretending() || preg_match('/^\s*set\s+transaction\b/i', $query) === 1) {
                return;
            }

            $pdo = $connection->getPdo();

            if ($pdo instanceof PDO) {
                $this->set($pdo, $this->isTest() ? 'on' : '');
            }
        });
    }

    private function forget(Connection $connection, ?string $value): void
    {
        $pdo = $connection->getRawPdo();

        if (! $pdo instanceof PDO) {
            return;
        }

        if ($value === null) {
            unset($this->transaction[$pdo]);
        } else {
            $this->transaction[$pdo] = $value;
        }
    }

    private function set(PDO $pdo, string $value): void
    {
        $isLocal = $pdo->inTransaction();

        if (($isLocal ? ($this->transaction[$pdo] ?? $this->session[$pdo] ?? null) : ($this->session[$pdo] ?? null)) === $value) {
            return;
        }

        try {
            $pdo->prepare('select set_config(?, ?, ?)')->execute(['openbalans.observer', $value, $isLocal ? 'true' : 'false']);
        } catch (PDOException) {
            // Only in a transaction that PostgreSQL gave up, or without a connection: the statement fails the same way.
            return;
        }

        if ($isLocal) {
            $this->transaction[$pdo] = $value;
        } else {
            $this->session[$pdo] = $value;
        }
    }

    /** Whether the code that asked for the statement is a test, rather than the core, an extension or Laravel on their behalf. */
    private function isTest(): bool
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $file = $frame['file'] ?? '';

            if ($file === '' || $file === __FILE__ || str_starts_with($file, $this->vendor)) {
                continue;
            }

            if (str_starts_with($file, $this->root.'tests'.DIRECTORY_SEPARATOR)) {
                return true;
            }

            // The application around the core has only the migrations of Laravel itself.
            foreach (['core', 'database', 'extensions', 'storage'.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'views'] as $directory) {
                if (str_starts_with($file, $this->root.$directory.DIRECTORY_SEPARATOR)) {
                    return false;
                }
            }

            throw new LogicException("Statements from {$file} are neither from a test nor from the core or an extension.");
        }

        return false;
    }
}
