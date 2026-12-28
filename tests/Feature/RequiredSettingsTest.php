<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Openbalans\Core\CoreServiceProvider;
use Openbalans\Core\Http\Middleware\RequireCsrfToken;
use Openbalans\Core\RequiredSettings;

// Starts from the defaults of Laravel, as in an application that knows nothing about the core.
beforeEach(function (): void {
    $this->settings = function (array $changes = []): Repository {
        $names = ['app', 'cache', 'database', 'filesystems', 'hashing', 'queue', 'session'];
        $config = new Repository(array_combine($names, array_map(fn (string $name): array => require base_path("vendor/laravel/framework/config/{$name}.php"), $names)));
        $config->set(['database.default' => 'sqlite', 'session.cookie' => 'openbalans-session', ...$changes]);
        new RequiredSettings($config)->apply();

        return $config;
    };
});

it('binds the cookie to exactly this host when it has HTTPS (ASVS 3.3.1)', function (string $url, string $cookie, ?bool $isSecure): void {
    $weak = ['session.domain' => 'example.org', 'session.path' => '/books', 'session.encrypt' => false, 'session.http_only' => false, 'session.same_site' => 'none', 'session.serialization' => 'php', 'session.secure' => false];
    $session = ($this->settings)(['app.url' => $url, ...$weak])->array('session');

    expect(array_intersect_key($session, array_flip(['cookie', 'secure', 'path', 'domain', 'encrypt', 'http_only', 'same_site', 'serialization'])))->toEqual([
        'cookie' => $cookie, 'secure' => $isSecure, 'path' => '/', 'domain' => null, 'encrypt' => true, 'http_only' => true, 'same_site' => 'lax', 'serialization' => 'json',
    ]);
})->with([
    ['https://books.example.org', '__Host-openbalans-session', true], ['HTTPS://books.example.org', '__Host-openbalans-session', true],
    ['http://localhost:8000', 'openbalans-session', null],
]);

it('gives the same result when it runs again, as with a cached configuration', function (): void {
    $config = ($this->settings)(['app.url' => 'https://books.example.org']);
    $before = $config->all();
    new RequiredSettings($config)->apply();

    expect($config->all())->toBe($before);
});

it('sends jobs after the commit on every queue outside the database (QUE-1)', function (?string $queueConnection, bool $isOutside): void {
    $connections = array_filter(($this->settings)(['queue.connections.database.connection' => $queueConnection])->array('queue.connections'));

    foreach ($connections as $name => $connection) {
        expect($connection['after_commit'])->toBe($name !== 'database' || $isOutside, $name);
    }
})->with(['default connection' => [null, false], 'empty' => ['', false], 'same connection' => ['sqlite', false], 'other connection' => ['elsewhere', true]]);

it('turns off the queues that lose the administration, whatever their name (DATA-2)', function (): void {
    $connections = ($this->settings)(['queue.connections.own' => ['driver' => 'deferred']])->array('queue.connections');

    expect(array_keys($connections, null, true))->toEqualCanonicalizing(['deferred', 'background', 'failover', 'own']);
});

it('prepares every database for the ledger and keeps values out of errors (LED-1, SEC-12)', function (): void {
    $connections = ($this->settings)(['database.connections.own' => ['driver' => 'mysql', 'isolation_level' => 'READ UNCOMMITTED', 'strict' => false], 'database.connections.sqlite.foreign_key_constraints' => false])->array('database.connections');

    expect(array_column($connections, 'mask_bindings_in_exception_messages'))->toHaveCount(count($connections))->not->toContain(false)
        ->and($connections['sqlite']['transaction_mode'])->toBe('IMMEDIATE')
        ->and($connections['sqlite']['foreign_key_constraints'])->toBeTrue()
        ->and([$connections['mysql']['strict'], $connections['mariadb']['strict'], $connections['own']['strict']])->toBe([true, true, true])
        ->and(array_column(array_intersect_key($connections, array_flip(['mysql', 'mariadb', 'pgsql', 'sqlsrv', 'own'])), 'isolation_level'))->toBe(array_fill(0, 5, 'READ COMMITTED'));
});

it('hashes with Argon2id, and serves no private files or cached objects (SEC-1, SEC-7, SEC-8)', function (): void {
    $config = ($this->settings)();

    expect($config->get('hashing.driver'))->toBe('argon2id')
        ->and($config->get('hashing.argon'))->toBe(['memory' => 19456, 'threads' => 1, 'time' => 2, 'verify' => true])
        ->and($config->get('filesystems.disks.local.serve'))->toBeFalse()
        ->and($config->get('cache.serializable_classes'))->toBeFalse();
});

it('takes the proxies from TRUSTED_PROXIES, unless the application names them itself', function (): void {
    expect(($this->settings)(['openbalans.trusted_proxies' => '192.0.2.1'])->get('trustedproxy.proxies'))->toBe('192.0.2.1')
        ->and(($this->settings)(['openbalans.trusted_proxies' => '192.0.2.1', 'trustedproxy.proxies' => '192.0.2.2'])->get('trustedproxy.proxies'))->toBe('192.0.2.2');
});

it('is what the application itself runs with', function (): void {
    expect(config('session.encrypt'))->toBeTrue()
        ->and(config('hashing.driver'))->toBe('argon2id')
        ->and(config('queue.connections.failover'))->toBeNull()
        ->and(config('database.connections.pgsql.isolation_level'))->toBe('READ COMMITTED');
});

it('starts a session on SQL Server at the level of its connection', function (): void {
    // Not read committed, because a new session has that anyway. A pooled one keeps the level of whoever used it before.
    config(['database.connections.levelled' => [...config()->array('database.connections.'.config()->string('database.default')), 'isolation_level' => 'SERIALIZABLE']]);

    $level = DB::connection('levelled')->scalar('select transaction_isolation_level from sys.dm_exec_sessions where session_id = @@spid');
    DB::purge('levelled');

    expect($level)->toEqual(4);
})->skip(fn (): bool => DB::connection()->getDriverName() !== 'sqlsrv', 'Laravel sets the level itself on the other databases.');

it('looks at the database that DB_URL names', function (): void {
    $connections = ($this->settings)(['database.connections.sqlite.url' => 'postgres://books:invented@db.example.org/books'])->array('database.connections');

    expect($connections['sqlite']['isolation_level'])->toBe('READ COMMITTED');
});

it('wins from a provider that starts later (SEC-1, SEC-12)', function (): void {
    $application = require base_path('bootstrap/app.php');
    $application->booting(fn () => config(['session.encrypt' => false, 'database.connections.own' => ['driver' => 'mysql']]));
    $application->make(Kernel::class)->bootstrap();

    expect($application->make('config')->get('session.encrypt'))->toBeTrue()
        ->and($application->make('config')->get('database.connections.own.mask_bindings_in_exception_messages'))->toBeTrue();
});

it('keeps the web middleware that another package added before (SEC-5)', function (): void {
    $router = app(Router::class);
    app(HttpKernel::class);
    $router->pushMiddlewareToGroup('web', 'another-check');
    new CoreServiceProvider(app())->boot();

    expect($router->getMiddlewareGroups()['web'])->toContain('another-check', RequireCsrfToken::class)
        ->and(array_count_values($router->getMiddlewareGroups()['web']))->each->toBe(1);
});

it('has only view directories that exist, so views can be cached', function (): void {
    expect(array_filter(config('view.paths'), fn (string $path): bool => ! is_dir($path)))->toBe([]);
});
