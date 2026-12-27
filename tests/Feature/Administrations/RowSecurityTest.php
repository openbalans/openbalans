<?php

declare(strict_types=1);

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Openbalans\Core\Actions\Members\Role;
use Openbalans\Core\Administrations\AcrossAdministrations;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Console\CleansInPortions;
use Openbalans\Core\Models\Administration;
use Openbalans\Core\Transaction;
use Tests\Support\LedgerRows;
use Tests\Support\Members\MakesMembers;
use Tests\Support\RefreshesLedger;

pest()->use(RefreshesLedger::class, MakesMembers::class);

// Every table with administration data, and whether AcrossAdministrations reaches it too (ADR-0020).
$tables = [
    'accounts' => false, 'account_rgs_mappings' => false, 'journals' => false, 'fiscal_years' => false, 'periods' => false,
    'journal_entries' => false, 'journal_lines' => false, 'journal_sequences' => false, 'action_log' => false,
    'memberships' => true, 'invitations' => true, 'agent_connections' => true, 'extension_administrations' => true,
];

// Those of the tests themselves, see UsesNotes.
$testTables = ['drafts', 'notes', 'note_links'];

/** A session of the login of the application outside Laravel, so that only the database decides. */
$session = function (?int $administration = null, bool $across = false): PDO {
    /** @var array{host: string, port: int|string, database: string, username: string, password: string} $config */
    $config = config('database.connections.pgsql');
    $pdo = new PDO("pgsql:host={$config['host']};port={$config['port']};dbname={$config['database']}", $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->prepare("select set_config('openbalans.administration', ?, false), set_config('openbalans.scope', ?, false)")->execute([(string) $administration, $across ? 'installation' : '']);

    return $pdo;
};

$count = fn (PDO $pdo, string $table, ?int $administration = null): int => (int) $pdo->query(
    "select count(*) from {$table}".($administration === null ? '' : " where administration_id = {$administration}"),
)?->fetchColumn();

$refuses = function (PDO $pdo, string $sql): void {
    try {
        $pdo->exec($sql);
    } catch (PDOException $exception) {
        expect($exception->getMessage())->toContain('row-level security');

        return;
    }

    test()->fail('The database accepted: '.$sql);
};

beforeEach(function (): void {
    if (LedgerRows::driver() !== 'pgsql') {
        $this->markTestSkipped('Row-level security is an extra lock on PostgreSQL only (ADR-0020).');
    }

    $this->a = LedgerRows::administration(1);
    $this->b = LedgerRows::administration(2);

    foreach ([$this->a, $this->b] as $number => $administration) {
        LedgerRows::draft(LedgerRows::period(['administration_id' => $administration]), values: ['administration_id' => $administration]);
        DB::table('action_log')->insert([
            'administration_id' => $administration, 'call_id' => Str::uuid()->toString(), 'correlation_id' => 'invented', 'action' => 'notes.read', 'result' => 'succeeded', 'occurred_at' => now(),
        ]);
        $this->enroll(Administration::query()->findOrFail($administration), $this->person("Person{$number}"), Role::Owner);
    }
});

it('protects every table with administration data, with policies of its own (DATA-1)', function () use ($tables, $testTables): void {
    $found = array_column(DB::select(
        "select table_name from information_schema.columns where table_schema = current_schema() and column_name = 'administration_id' order by table_name",
    ), 'table_name');
    $protected = [];

    foreach (DB::select('select relname, relrowsecurity, relforcerowsecurity from pg_class where relnamespace = current_schema()::regnamespace and relrowsecurity') as $row) {
        $policies = array_column(DB::select("select policyname from pg_policies where schemaname = current_schema() and tablename = ? and policyname <> 'observer' order by policyname", [$row->relname]), 'policyname');
        $protected[$row->relname] = [$row->relforcerowsecurity, $policies];
    }

    ksort($protected);
    $expected = array_map(fn (bool $isAcross): array => [true, $isAcross ? ['administration', 'installation'] : ['administration']], $tables);
    ksort($expected);

    expect(array_values(array_diff($found, $testTables)))->toEqualCanonicalizing(array_keys($tables))
        ->and($protected)->toBe($expected);
});

it('runs the tests as a login that row-level security binds, as the owner of the tables (ADR-0020)', function (): void {
    $role = DB::selectOne('select rolsuper, rolbypassrls, current_user as name from pg_roles where rolname = current_user');

    expect($role->rolsuper)->toBeFalse()
        ->and($role->rolbypassrls)->toBeFalse()
        ->and(DB::scalar("select tableowner from pg_tables where schemaname = current_schema() and tablename = 'journal_entries'"))->toBe($role->name);
});

it('shows a session without an administration no rows and refuses its writes (DATA-1)', function () use ($session, $count, $refuses, $tables): void {
    $pdo = $session();

    foreach (array_keys($tables) as $table) {
        expect($count($pdo, $table))->toBe(0, $table);
    }

    $refuses($pdo, "insert into journals (administration_id, uuid, code, name, type) values ({$this->a}, gen_random_uuid(), 'NEW', 'Invented', 'general')");
    $refuses($pdo, "insert into action_log (administration_id, call_id, correlation_id, action, result, occurred_at) values ({$this->a}, gen_random_uuid(), 'x', 'notes.read', 'succeeded', now())");
});

it('keeps a session in one administration away from the rows of another (DATA-1)', function () use ($session, $count, $refuses, $tables): void {
    $pdo = $session($this->a);

    foreach (array_keys($tables) as $table) {
        expect($count($pdo, $table, $this->b))->toBe(0, $table)
            ->and($count($pdo, $table))->toBe($count($pdo, $table, $this->a), $table);
    }

    expect($count($pdo, 'journal_entries'))->toBe(1)
        ->and($pdo->exec("update accounts set name = 'Taken' where administration_id = {$this->b}"))->toBe(0)
        ->and($pdo->exec("delete from action_log where administration_id = {$this->b}"))->toBe(0)
        ->and($pdo->exec("delete from memberships where administration_id = {$this->b}"))->toBe(0)
        ->and((int) $session($this->b)->query("select count(*) from accounts where name = 'Taken'")?->fetchColumn())->toBe(0);

    $refuses($pdo, "insert into journals (administration_id, uuid, code, name, type) values ({$this->b}, gen_random_uuid(), 'NEW', 'Invented', 'general')");
    $refuses($pdo, "update journals set administration_id = {$this->b}");
    $refuses($pdo, "update memberships set administration_id = {$this->b}");
});

it('lets the classes that work across administrations reach their four tables only (DATA-1)', function () use ($session, $count, $refuses): void {
    $pdo = $session(across: true);

    expect($count($pdo, 'memberships'))->toBe(2)
        ->and($count($pdo, 'accounts'))->toBe(0)
        ->and($count($pdo, 'journal_entries'))->toBe(0)
        ->and($count($pdo, 'action_log'))->toBe(0)
        ->and($pdo->exec("update journal_entries set description = 'Taken'"))->toBe(0);

    $refuses($pdo, "insert into journals (administration_id, uuid, code, name, type) values ({$this->a}, gen_random_uuid(), 'NEW', 'Invented', 'general')");
    $refuses($pdo, "insert into action_log (administration_id, call_id, correlation_id, action, result, occurred_at) values ({$this->b}, gen_random_uuid(), 'x', 'notes.read', 'succeeded', now())");
});

it('tells the database the administration of every statement, and forgets it afterwards (DATA-1)', function (): void {
    $setting = fn (): array => (array) DB::selectOne("select current_setting('openbalans.administration', true) as administration, current_setting('openbalans.scope', true) as scope");
    $current = app(CurrentAdministration::class);

    expect($current->run($this->a, $setting))->toBe(['administration' => (string) $this->a, 'scope' => ''])
        ->and($setting())->toBe(['administration' => '', 'scope' => ''])
        ->and(app(AcrossAdministrations::class)->run($setting))->toBe(['administration' => '', 'scope' => 'installation'])
        ->and($current->run($this->b, fn (): array => Transaction::run($setting)))->toBe(['administration' => (string) $this->b, 'scope' => ''])
        ->and($setting())->toBe(['administration' => '', 'scope' => '']);
});

it('sets it again after a rollback to a savepoint brought back another one (DATA-1)', function (): void {
    $setting = fn (): string => (string) DB::scalar("select current_setting('openbalans.administration', true)");
    $current = app(CurrentAdministration::class);

    $seen = DB::transaction(function () use ($current, $setting): string {
        $current->run($this->a, $setting);

        try {
            DB::transaction(function () use ($current, $setting): never {
                $current->run($this->b, $setting);

                throw new RuntimeException('Undone.');
            });
        } catch (RuntimeException) {
        }

        return $current->run($this->b, $setting);
    });

    expect($seen)->toBe((string) $this->b);
});

it('sets it on a new connection too (DATA-1)', function (): void {
    $seen = app(CurrentAdministration::class)->run($this->a, function (): string {
        DB::disconnect();

        return (string) DB::scalar("select current_setting('openbalans.administration', true)");
    });

    expect($seen)->toBe((string) $this->a);
});

it('still guards an administration with entries when its rows are hidden (DATA-1)', function () use ($session): void {
    $before = DB::table('administrations')->orderBy('id')->get()->all();

    expect(fn (): int|false => $session(across: true)->exec("update administrations set base_currency = 'USD' where id = {$this->a}"))
        ->toThrow(PDOException::class, 'DATA-1: an administration with periods or entries')
        ->and(DB::table('administrations')->orderBy('id')->get()->all())->toEqual($before);
});

it('sets the administration in every transaction, also when the session seems to have it, as behind a pooler (DATA-1)', function (): void {
    $current = app(CurrentAdministration::class);
    $current->run($this->a, fn (): mixed => DB::scalar('select 1'));
    // Another client of a pooler in transaction mode left its own value on this session.
    DB::getPdo()->exec("select set_config('openbalans.administration', '{$this->b}', false)");

    $seen = $current->run($this->a, fn (): string => Transaction::run(fn (): string => (string) DB::scalar("select current_setting('openbalans.administration', true)")));

    expect($seen)->toBe((string) $this->a);
});

it('connects to a read replica only for a statement that reads, and sets it there too (DATA-1)', function (): void {
    config(['database.connections.replicated' => [...config('database.connections.pgsql'), 'read' => ['host' => [config('database.connections.pgsql.host')]], 'write' => ['host' => [config('database.connections.pgsql.host')]]]]);
    $connection = DB::connection('replicated');

    app(CurrentAdministration::class)->run($this->a, fn (): bool => $connection->statement('select 1'));
    expect($connection->getRawReadPdo())->toBeInstanceOf(Closure::class);

    $seen = app(CurrentAdministration::class)->run($this->a, fn (): string => (string) $connection->scalar("select current_setting('openbalans.administration', true)"));

    expect($seen)->toBe((string) $this->a)
        ->and($connection->getRawReadPdo())->toBeInstanceOf(PDO::class)->not->toBe($connection->getRawPdo());
});

it('lets the core read nothing outside an administration, also in the tests (DATA-1)', function (): void {
    // CleansInPortions runs the query itself, so the statement comes from the core.
    $core = new class
    {
        use CleansInPortions;

        public function count(Closure $rows): int
        {
            return $this->inPortions($rows, fn (): null => null);
        }
    };

    expect($core->count(fn (): Builder => DB::table('memberships')))->toBe(0)
        ->and($core->count(fn (): Builder => DB::table('journal_entries')))->toBe(0)
        ->and(DB::table('memberships')->count())->toBe(2)
        ->and(DB::table('journal_entries')->count())->toBe(2);
});

it('closes a session it lost while setting the administration, so the next one gets it (DATA-1)', function () use ($session): void {
    $current = app(CurrentAdministration::class);
    $pid = $current->run($this->a, fn (): int => (int) DB::scalar('select pg_backend_pid()'));
    $lost = DB::getPdo();
    $session()->exec("select pg_terminate_backend({$pid})");

    $seen = $current->run($this->b, fn (): string => (string) DB::scalar("select current_setting('openbalans.administration', true)"));

    expect($seen)->toBe((string) $this->b)
        ->and(DB::getPdo())->not->toBe($lost);
});

it('reinstalls the guard of administrations on a database from before row-level security (DATA-1)', function () use ($session): void {
    DB::unprepared('create or replace function public.ledger_guard_administration() returns trigger language plpgsql as $$ begin return new; end; $$');

    (require base_path('core/database/migrations/ledger/2026_12_29_000001_guard_administrations_under_row_security.php'))->up();

    expect(fn (): int|false => $session(across: true)->exec("update administrations set base_currency = 'USD' where id = {$this->a}"))
        ->toThrow(PDOException::class, 'DATA-1: an administration with periods or entries');
});

it('keeps a transaction whole when the replica is lost meanwhile, because it only reads from the write session (DATA-1)', function () use ($session): void {
    config(['database.connections.replicated' => [...config('database.connections.pgsql'), 'read' => ['host' => [config('database.connections.pgsql.host')]], 'write' => ['host' => [config('database.connections.pgsql.host')]]]]);
    $connection = DB::connection('replicated');
    $current = app(CurrentAdministration::class);
    $replica = $current->run($this->a, fn (): int => (int) $connection->scalar('select pg_backend_pid()'));
    $session()->exec("select pg_terminate_backend({$replica})");
    $log = fn (): bool => $connection->table('action_log')->insert([
        'administration_id' => $this->b, 'call_id' => Str::uuid()->toString(), 'correlation_id' => 'replica-lost', 'action' => 'notes.read', 'result' => 'succeeded', 'occurred_at' => now(),
    ]);

    $current->run($this->b, fn () => $connection->transaction(function () use ($connection, $log): void {
        $log();
        expect($connection->transactionLevel())->toBe(1);
        $log();
    }));

    expect(DB::table('action_log')->where('correlation_id', 'replica-lost')->count())->toBe(2);
});
