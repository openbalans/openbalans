<?php

declare(strict_types=1);

use Illuminate\Contracts\Database\ConcurrencyErrorDetector;
use Illuminate\Contracts\Database\LostConnectionDetector;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Connectors\SqlServerConnector;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Finder\Finder;
use Tests\Support\SourceCode;

$root = dirname(__DIR__, 2);

$rawQueries = new SourceCode(
    name: <<<'REGEX'
        ~(^|\\)(DB$|Database(?!\\(Eloquent(\\|$)|\w+Exception$))(\\|$))
        |(^\\?|Facades\\)Schema$
        |^\\?(PDO$|Pdo\\)
        |(^|Rules\\)(Exists|Unique)$
        |^(withoutGlobalScope|newQueryWithoutScope|newBaseQueryBuilder$|newPivot(Statement|Query))
        |^(getQuery|getConnection|resolveConnection|fromQuery|getPdo)$
        |^(getConnectionResolver|newModelQuery|setTable|raw|rawValue|selectSub|selectExpression)$
        |^\w+Raw$
        |^((left|right|cross|straight)Join|join(?=Sub|Where|Lateral))(Sub|Where|Lateral)?$~x
        REGEX,
    text: '~^db(\.[\w.]+)?$|(^|\|)(exists|unique):~',
    // A join or other table is not scoped. Joining text, with a separator like ", ", is fine.
    code: '~Rule::(exists|unique)$|->(from(Sub)?|connection)$|(->|(?<!Arr)::)join\([\w$\\\\]~',
);

// Everything else is refused, also in these files: the number counts every use. Each line needs a reason in review and a leak test.
$allowed = [
    'core/src/Administrations/AdministrationQuery.php' => [
        ConnectionInterface::class => 1, Builder::class => 1, Expression::class => 1, 'connection' => 1, 'from' => 2,
    ],
    'core/src/Administrations/BelongsToAdministration.php' => ['newBaseQueryBuilder' => 1, 'getConnection' => 1],
    // Only sets the administration and scope of each PostgreSQL session for its row-level security, and asks whether the login
    // ignores it, no administration data (ADR-0020).
    'core/src/Administrations/RowSecurity.php' => [
        LostConnectionDetector::class => 1, Connection::class => 1, DatabaseManager::class => 1,
        ConnectionEstablished::class => 1, TransactionBeginning::class => 1, TransactionCommitted::class => 1,
        TransactionRolledBack::class => 1, PDO::class => 5, 'connection' => 5,
    ],
    'core/src/Administrations/SingleTableQuery.php' => [
        ConnectionInterface::class => 1, Builder::class => 1, 'connection' => 1,
    ],
    'core/src/Administrations/UsesSingleTable.php' => ['newBaseQueryBuilder' => 1, 'getConnection' => 1],
    // Only the type of a query that a command made. OAuth has no administration data (ADR-0021).
    'core/src/Console/CleanAgentGrants.php' => [Illuminate\Contracts\Database\Query\Builder::class => 1],
    // Deletes rows that expired, and the addresses of people after a year. The log has no administration data.
    'core/src/Console/CleanSecurityLog.php' => [Illuminate\Contracts\Database\Query\Builder::class => 1, DB::class => 1, 'DB::table' => 2],
    // Only the type of a query that a command made.
    'core/src/Console/CleanSignIns.php' => [Illuminate\Contracts\Database\Query\Builder::class => 1],
    'core/src/Console/CleansInPortions.php' => [Illuminate\Contracts\Database\Query\Builder::class => 1],
    // Refuses commands that empty the database in production, and connects to SQL Server with the class below.
    'core/src/CoreServiceProvider.php' => [DB::class => 1, "'db.connector.sqlsrv'" => 1, 'DB::prohibitDestructiveCommands' => 1],
    // Only runs the trigger files of the ledger and reads the names of the triggers, no administration data.
    'core/src/Ledger/LedgerTriggers.php' => [DB::class => 1, 'DB::select' => 1, 'DB::statement' => 1, 'DB::connection' => 1],
    // The only class that looks outside the administration. Each method takes one user or one administration, except the overview.
    'core/src/Members/Access.php' => [Builder::class => 1, DB::class => 1, 'selectRaw' => 1, 'DB::table' => 1],
    'core/src/Queue/SyncInAdministration.php' => ["'db.transactions'" => 1],
    // Only sets the isolation level of a new SQL Server session, no administration data (ADR-0002).
    'core/src/SqlServerConnector.php' => [SqlServerConnector::class.' as LaravelConnector' => 1, PDO::class => 1],
    // The scalar queries ask whether the transaction is still there, no administration data.
    'core/src/Transaction.php' => [
        ConcurrencyErrorDetector::class => 1, LostConnectionDetector::class => 1, DB::class => 1, PDO::class => 2, 'DB::transactionLevel' => 4,
        'DB::scalar' => 2, 'DB::getDriverName' => 2, 'DB::getPdo' => 1, 'getPdo' => 1, 'DB::rollBack' => 1, 'DB::getRawPdo' => 1, 'DB::disconnect' => 1,
        'DB::transaction' => 1,
    ],
];

/** @param array<string, list<string>> $found */
$constructs = fn (array $found): array => array_map(
    fn (array $violations): array => array_count_values(preg_replace('/^\d+ /', '', $violations)),
    $found,
);

it('has no raw queries outside the allowed ones (DATA-1)', function () use ($rawQueries, $constructs, $root, $allowed): void {
    $found = $rawQueries->in([$root.'/core', $root.'/extensions']);

    // Exact, so an exception that is no longer needed has to leave the list.
    expect($constructs($found))->toBe($allowed);
});

it('names the method and alias, so one allowed call does not allow another (DATA-1)', function () use ($rawQueries, $constructs): void {
    $code = '<?php use Illuminate\Support\Facades\DB as Store; DB::transaction($callback); DB::table("notes"); $query->withoutGlobalScopes(); DB::table("more");';

    expect($constructs(['file' => $rawQueries->violations($code)]))
        ->toBe(['file' => ['Illuminate\Support\Facades\DB as Store' => 1, 'DB::transaction' => 1, 'DB::table' => 2, 'withoutGlobalScopes' => 1]]);
});

it('reports a raw query (DATA-1)', function (string $code) use ($rawQueries): void {
    expect($rawQueries->violations("<?php {$code}"))->not->toBe([]);
})->with([
    'DB facade' => 'use Illuminate\Support\Facades\DB;',
    'DB facade, grouped' => 'use Illuminate\Support\Facades\{DB, Route};',
    'DB alias' => '\DB::table("entries");',
    'query builder' => 'use Illuminate\Database\Query\Builder;',
    'connection' => 'use Illuminate\Database\Connection;',
    'connection, grouped' => 'use Illuminate\Database\{Connection};',
    'grouped from the root' => 'use Illuminate\{Database\Connection};',
    'connection contract' => 'use Illuminate\Contracts\Database\Query\Builder;',
    'database from the container' => "app('db')->table('entries');",
    'database class name in a string' => <<<'CODE'
        app('Illuminate\Database\DatabaseManager');
        CODE,
    'schema' => 'use Illuminate\Support\Facades\Schema;',
    'PDO' => 'new \PDO("sqlite::memory:");',
    'connection of a model' => '$entry->getConnection()->select("select 1");',
    'connection of a class' => 'Entry::resolveConnection()->select("select 1");',
    'base query' => 'Entry::query()->getQuery()->newQuery();',
    'SQL as a model query' => 'Entry::fromQuery("select * from entries");',
    'raw condition' => '$query->whereRaw("1 = 1 or 1 = 1");',
    'raw column' => '$query->selectRaw("(select name from entries)");',
    'raw expression' => '$query->where($query->raw("1 = 1 or 1"), 1);',
    'raw value' => '$query->rawValue("(select body from notes)");',
    'subquery as text' => '$query->selectSub("select body from notes", "body");',
    'expression as a column' => '$query->selectExpression($expression, "body");',
    'other table for a model' => '$entry->setTable("notes")->get();',
    'connection resolver' => 'Entry::getConnectionResolver()->connection()->select("select 1");',
    'connection property' => '$query->connection->select("select 1");',
    'model query' => '$entry->newModelQuery()->get();',
    'pivot table' => '$entry->tags()->newPivotStatement()->get();',
    'pivot query' => '$entry->tags()->newPivotQuery()->update(["note" => 1]);',
    'one scope removed' => '$query->withoutGlobalScope("administration");',
    'all scopes removed' => '$query->withoutGlobalScopes();',
    'all scopes but one removed' => '$query->withoutGlobalScopesExcept(["active"]);',
    'query without scopes' => '$model->newQueryWithoutScopes();',
    'query without one scope' => '$model->newQueryWithoutScope("administration");',
    'other table in a closure' => 'Entry::whereExists(fn ($query) => $query->from("notes"));',
    'join' => '$query->join("notes", "notes.id", "=", "entries.note_id");',
    'join, static' => 'Entry::join("notes", "notes.id", "=", "entries.note_id");',
    'join with a variable' => '$query->join($table, "id", "=", "note_id");',
    'left join' => '$query->leftJoin("notes", "id", "=", "note_id");',
    'join of a subquery' => '$query->joinSub($notes, "notes", "id", "=", "note_id");',
    'left join of a subquery' => '$query->leftJoinSub($notes, "notes", "id", "=", "note_id");',
    'exists rule' => 'Rule::exists("accounts");',
    'unique rule in a string' => "['name' => 'required|unique:accounts'];",
]);

it('reports a raw query in a view (DATA-1)', function (string $view) use ($rawQueries): void {
    expect($rawQueries->violationsInView($view))->not->toBe([]);
})->with([
    'echo' => "<p>It's {{ DB::table('notes')->count() }}</p>",
    'raw echo' => "{!! DB::table('notes')->value('body') !!}",
    'directive' => "@foreach (DB::table('notes')->get() as \$note) {{ \$note->body }} @endforeach",
    'php block' => "@php \$count = DB::table('notes')->count(); @endphp",
    'plain php' => "<?php \$count = DB::table('notes')->count(); ?>",
    'injected service' => "@inject('database', 'Illuminate\Database\DatabaseManager')",
    'attribute of an element' => "<p title=\"{{ DB::table('notes')->count() }}\"></p>",
    'attribute of a component' => "<x-total :amount=\"DB::table('notes')->count()\" />",
    'attribute of a component, single quotes' => "<x-total :amount='DB::table(\"notes\")->count()' />",
    'echo in a component' => "<x-total amount=\"{{ DB::table('notes')->count() }}\">x</x-total>",
]);

it('accepts an ordinary view (DATA-1)', function () use ($rawQueries): void {
    $view = "<p>The DB doesn't join('x')</p> {{-- DB::table('x') --}} <x-total :amount=\"\$total\" /> @if (\$total) {{ __('total') }} @endif";

    expect($rawQueries->violationsInView($view))->toBe([]);
});

it('accepts Eloquent and unrelated code (DATA-1)', function (string $code) use ($rawQueries): void {
    expect($rawQueries->violations("<?php {$code}"))->toBe([]);
})->with([
    'model' => 'use Illuminate\Database\Eloquent\Model;',
    'relations, grouped' => 'use Illuminate\Database\Eloquent\{Builder, Relations\HasMany};',
    'database exception' => 'use Illuminate\Database\UniqueConstraintViolationException;',
    'conditions' => 'Entry::query()->where("number", 1)->orWhereHas("lines")->sum("amount");',
    'soft deletes' => 'Entry::withTrashed()->get();',
    'transaction' => 'Transaction::run(fn () => $entry->save());',
    'enum' => 'Status::from("final");',
    'joined collection' => '$names->join(", ", " and ");',
    'joined array' => 'Arr::join($names, ", ");',
]);

$models = new SourceCode(
    name: '~(^|\\\\)Eloquent(\\\\|$)|(^|\\\\)(Foundation\\\\Auth\\\\User|DatabaseNotification)$~',
    text: '~^$a~',
    code: '~^$a~',
);

it('has no models in extensions, which could read any table (ARC-1, DATA-1)', function () use ($models, $root): void {
    // Until contracts has an interface for their own tables.
    expect($models->in([$root.'/extensions']))->toBe([]);
});

it('reports a model in an extension (ARC-1, DATA-1)', function (string $code) use ($models): void {
    expect($models->violations("<?php {$code}"))->not->toBe([]);
})->with([
    'import' => 'use Illuminate\Database\Eloquent\Model;',
    'grouped import' => 'use Illuminate\{Database\Eloquent\Model};',
    'inline' => '$entry = new class extends \Illuminate\Database\Eloquent\Model { protected $table = "entries"; };',
    'alias' => '\Eloquent::query();',
    'user' => 'use Illuminate\Foundation\Auth\User;',
    'notification' => 'use Illuminate\Notifications\DatabaseNotification;',
]);

// A pivot table without a model is written without its administration.
$pivotsWithoutModel = function (string $code): array {
    preg_match_all('/->(?:belongsToMany|morphToMany|morphedByMany)\([^;]*;/', $code, $matches);

    return array_values(array_filter($matches[0], fn (string $statement): bool => ! str_contains($statement, '->using(')));
};

it('gives every pivot table a model (DATA-1)', function () use ($pivotsWithoutModel, $root): void {
    foreach (Finder::create()->files()->name('*.php')->in([$root.'/core', $root.'/extensions'])->exclude('vendor') as $file) {
        expect($pivotsWithoutModel($file->getContents()))->toBe([], $file->getPathname());
    }
});

it('reports a pivot table without a model (DATA-1)', function () use ($pivotsWithoutModel): void {
    expect($pivotsWithoutModel('return $this->belongsToMany(Tag::class)->withTimestamps();'))->toHaveCount(1)
        ->and($pivotsWithoutModel('return $this->morphToMany(Tag::class, "taggable");'))->toHaveCount(1)
        ->and($pivotsWithoutModel("return \$this->belongsToMany(Tag::class)\n    ->using(EntryTag::class);"))->toBe([]);
});
