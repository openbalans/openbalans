<?php

declare(strict_types=1);

namespace Openbalans\Core\Administrations;

use Closure;
use Illuminate\Contracts\Database\LostConnectionDetector;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\QueryException;
use PDO;
use PDOException;
use WeakMap;

/**
 * Tells PostgreSQL which administration a statement works for, so its row-level security can refuse the rest (ADR-0020).
 * Before every statement, on every session that is connected, and when a session connects. Inside a transaction once for
 * that transaction, which a rollback or a pooler cannot keep, and again when it changes; outside one for the session, only
 * when it differs.
 */
final class RowSecurity
{
    /** @var WeakMap<Connection, true> */
    private WeakMap $watched;

    /** @var WeakMap<Closure, true> the connectors that set it on a new session */
    private WeakMap $connectors;

    /** @var WeakMap<PDO, string> what each session has */
    private WeakMap $session;

    /** @var WeakMap<PDO, string> what the open transaction of each session has, once set in it */
    private WeakMap $transaction;

    public function __construct(private readonly Dispatcher $events, private readonly DatabaseManager $databases)
    {
        $this->watched = new WeakMap;
        $this->connectors = new WeakMap;
        $this->session = new WeakMap;
        $this->transaction = new WeakMap;
    }

    public function listen(): void
    {
        $this->events->listen(ConnectionEstablished::class, fn (ConnectionEstablished $event) => $this->watch($event->connection));
        $this->events->listen(TransactionBeginning::class, fn (TransactionBeginning $event) => $this->forget($event->connection, 1));
        $this->events->listen(TransactionCommitted::class, fn (TransactionCommitted $event) => $this->forget($event->connection, 0));
        // Also a rollback to a savepoint, which brings back a value that is not known here.
        $this->events->listen(TransactionRolledBack::class, fn (TransactionRolledBack $event) => $this->forget($event->connection, null));

        foreach ($this->databases->getConnections() as $connection) {
            $this->watch($connection);
        }
    }

    /** Whether the login of the database ignores the policies, as a superuser or with BYPASSRLS. */
    public function isIgnored(): bool
    {
        $connection = $this->databases->connection();

        return $connection->getDriverName() === 'pgsql'
            && (bool) $connection->scalar('select rolsuper or rolbypassrls from pg_roles where rolname = current_user');
    }

    /** Again after a lost connection, with the new sessions that Laravel uses to repeat the statement. */
    private function watch(Connection $connection): void
    {
        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        $this->connectWith($connection);

        if (isset($this->watched[$connection])) {
            return;
        }

        $this->watched[$connection] = true;
        $connection->beforeExecuting(function (string $query, array $bindings, Connection $connection): void {
            // That has to be the first statement of its transaction, and it reads no rows.
            if (! $connection->pretending() && preg_match('/^\s*set\s+transaction\b/i', $query) !== 1) {
                $this->apply($connection);
            }
        });
    }

    /** A session that is not connected yet gets the setting when it connects, so a replica that nobody reads stays closed. */
    private function connectWith(Connection $connection): void
    {
        $write = $connection->getRawPdo();
        $read = $connection->getRawReadPdo();
        $connector = $this->connector($connection, $write);

        if ($connector instanceof Closure) {
            $connection->setPdo($connector);
        }

        if ($read === $write) {
            $connection->setReadPdo($connector ?? $read);
        } elseif (($readConnector = $this->connector($connection, $read)) instanceof Closure) {
            $connection->setReadPdo($readConnector);
        }
    }

    private function connector(Connection $connection, mixed $connect): ?Closure
    {
        if (! $connect instanceof Closure || isset($this->connectors[$connect])) {
            return null;
        }

        $connector = function () use ($connect, $connection): mixed {
            $pdo = $connect();

            if ($pdo instanceof PDO && ! $connection->pretending()) {
                $this->set($connection, $pdo);
            }

            return $pdo;
        };
        $this->connectors[$connector] = true;

        return $connector;
    }

    /** @param  int|null  $level  only at this transaction level, or at any */
    private function forget(Connection $connection, ?int $level): void
    {
        $pdo = $connection->getRawPdo();

        if ($pdo instanceof PDO && ($level === null || $connection->transactionLevel() === $level)) {
            unset($this->transaction[$pdo]);
        }
    }

    private function apply(Connection $connection): void
    {
        $write = $connection->getRawPdo();
        // Inside a transaction Laravel reads from the write session, so the replica waits until after it.
        $read = $connection->transactionLevel() === 0 ? $connection->getRawReadPdo() : null;

        foreach ([$write, $read === $write ? null : $read] as $pdo) {
            if ($pdo instanceof PDO) {
                $this->set($connection, $pdo);
            }
        }
    }

    private function set(Connection $connection, PDO $pdo): void
    {
        $administration = (string) app(CurrentAdministration::class)->find();
        $scope = app(AcrossAdministrations::class)->isOn() ? 'installation' : '';
        $value = "{$administration}|{$scope}";
        $isLocal = $pdo->inTransaction();

        // Inside a transaction never what the session had: behind a pooler, that may be the session of another client.
        if (($isLocal ? $this->transaction[$pdo] ?? null : $this->session[$pdo] ?? null) === $value) {
            return;
        }

        $local = $isLocal ? 'true' : 'false';
        $sql = "select set_config('openbalans.administration', ?, {$local}), set_config('openbalans.scope', ?, {$local})";

        try {
            $pdo->prepare($sql)->execute([$administration, $scope]);
        } catch (PDOException $exception) {
            // Connecting again applies the setting to the new session before the statement runs. Inside a transaction that
            // would forget the transaction, and the rest would be stored piece by piece.
            if (! $isLocal && $connection->transactionLevel() === 0 && app(LostConnectionDetector::class)->causedByLostConnection($exception)) {
                $connection->disconnect();

                return;
            }

            throw new QueryException((string) $connection->getName(), $sql, [$administration, $scope], $exception);
        }

        if ($isLocal) {
            $this->transaction[$pdo] = $value;
        } else {
            $this->session[$pdo] = $value;
        }
    }
}
