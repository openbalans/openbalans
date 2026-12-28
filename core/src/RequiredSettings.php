<?php

declare(strict_types=1);

namespace Openbalans\Core;

use Illuminate\Config\Repository;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Str;

/** Settings that a rule depends on, so neither the defaults of Laravel nor the application around the core can weaken them. */
final readonly class RequiredSettings
{
    public function __construct(private Repository $config) {}

    public function apply(): void
    {
        $this->protectSessions();
        $this->protectData();
        $this->waitForCommits();

        // Argon2id with the cost that OWASP advises (SEC-1).
        $this->config->set('hashing.driver', 'argon2id');
        $this->config->set('hashing.argon', ['memory' => 19456, 'threads' => 1, 'time' => 2, 'verify' => true]);

        if ($this->config->get('trustedproxy.proxies') === null) {
            $this->config->set('trustedproxy.proxies', $this->config->get('openbalans.trusted_proxies'));
        }
    }

    private function protectSessions(): void
    {
        $isHttps = Str::startsWith(strtolower($this->config->string('app.url')), 'https://');
        $cookie = Str::after($this->config->string('session.cookie'), '__Host-');

        $this->config->set([
            'session.encrypt' => true,
            'session.serialization' => 'json',
            // Browsers accept this prefix only from HTTPS, with this path and without a domain.
            'session.cookie' => ($isHttps ? '__Host-' : '').$cookie,
            'session.path' => '/',
            'session.domain' => null,
            // Null follows the request.
            'session.secure' => $isHttps ? true : null,
            'session.http_only' => true,
            'session.same_site' => 'lax',
        ]);
    }

    private function protectData(): void
    {
        // Objects from the cache could run code (SEC-7), and private files need a permission check (SEC-8).
        $this->config->set('cache.serializable_classes', false);
        $this->config->set('filesystems.disks.local.serve', false);

        // DB_URL decides about the driver.
        $urls = new ConfigurationUrlParser;

        foreach ($this->connections('database') as $name => $connection) {
            $required = match ($urls->parseConfiguration($connection)['driver'] ?? null) {
                'sqlite' => ['transaction_mode' => 'IMMEDIATE', 'foreign_key_constraints' => true],
                'mysql', 'mariadb' => ['isolation_level' => 'READ COMMITTED', 'strict' => true],
                // On SQL Server also against a pooled connection, which keeps the level of whoever used it before.
                'pgsql', 'sqlsrv' => ['isolation_level' => 'READ COMMITTED'],
                default => [],
            };

            // Error messages would otherwise hold names and amounts (SEC-12).
            $this->config->set("database.connections.{$name}", [...$connection, ...$required, 'mask_bindings_in_exception_messages' => true]);
        }
    }

    /** A job never starts before the entry it is about is stored (ADR-0006). */
    private function waitForCommits(): void
    {
        $default = $this->config->get('database.default');

        foreach ($this->connections('queue') as $name => $connection) {
            $driver = $connection['driver'] ?? null;

            // These make the payload later or in another process, without the administration (ADR-0003).
            if (in_array($driver, ['deferred', 'background', 'failover'], true)) {
                $this->config->set("queue.connections.{$name}");

                continue;
            }

            // A job in the same database is stored in the transaction itself.
            $isSameDatabase = $driver === 'database' && in_array($connection['connection'] ?? null, [null, '', $default], true);
            $this->config->set("queue.connections.{$name}.after_commit", ! $isSameDatabase);
        }
    }

    /** @return array<string, array<string, mixed>> */
    private function connections(string $kind): array
    {
        /** @var array<string, array<string, mixed>|null> $connections */
        $connections = $this->config->array("{$kind}.connections");

        return array_filter($connections, is_array(...));
    }
}
