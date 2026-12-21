<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Pest\Arch\Contracts\ArchExpectation;
use PHPUnit\Framework\ExpectationFailedException;
use Symfony\Component\Finder\Finder;
use Tests\Support\SourceCode;

$wayAround = new SourceCode(
    name: <<<'REGEX'
        ~^\\?Openbalans$
        |^\\?Openbalans\\Core(?!\\(Contracts|Ui)(\\|$))
        |(^|\\)(DB|Database|Eloquent)(\\|$)
        |(^\\?|Facades\\)Schema$
        |^\\?(PDO$|Pdo\\)
        |(^|Rules\\)(Exists|Unique)$
        |^(withoutGlobalScope|newQueryWithoutScope)~x
        REGEX,
    text: '~^db(\.[\w.]+)?$|(^|\|)(exists|unique):~',
    code: '~Rule::(exists|unique)$~',
);

it('lets extensions reach the core through contracts and the interface only (ARC-1, DS-1)', function () use ($wayAround): void {
    expect($wayAround->in([dirname(__DIR__, 2).'/extensions']))->toBe([]);
});

it('reports a way around the contracts (ARC-1)', function (string $code) use ($wayAround): void {
    expect($wayAround->violations("<?php {$code}"))->not->toBe([]);
})->with([
    'ledger model' => 'use Openbalans\Core\Ledger\Models\Entry;',
    'platform model, inline' => '\Openbalans\Core\Models\User::find(1);',
    'grouped import' => 'use Openbalans\Core\Ledger\{Models\Entry};',
    'aliased package' => 'use Openbalans\Core\Ledger as Core;',
    'other core class' => 'use Openbalans\Core\Ledger\Services\Poster;',
    'lookalike namespace' => 'use Openbalans\Core\Ledger\ActionsHelper;',
    'Eloquent' => 'use Illuminate\Database\Eloquent\Model;',
    'query builder' => 'use Illuminate\Database\Query\Builder;',
    'database contract' => 'use Illuminate\Contracts\Database\Query\Builder;',
    'DB facade' => 'use Illuminate\Support\Facades\DB;',
    'DB facade, grouped' => 'use Illuminate\Support\Facades\{DB, Route};',
    'DB alias' => '\DB::table("entries");',
    'schema facade' => 'use Illuminate\Support\Facades\Schema;',
    'database from the container' => "app('db')->table('entries');",
    'grouped import from the root' => 'use Openbalans\{Core\Ledger\Models\Entry};',
    'ledger action' => 'use Openbalans\Core\Ledger\Actions\Entries\PostEntry;',
    'core action' => 'use Openbalans\Core\Actions\Members\LeaveAdministration;',
    'aliased core' => 'use Openbalans\Core;',
    'aliased root' => 'use Openbalans as Core;',
    'schema facade, grouped' => 'use Illuminate\Support\Facades\{Schema, Route};',
    'schema alias' => '\Schema::getConnection();',
    'class name in single quotes' => <<<'CODE'
        app('Openbalans\\Core\\Ledger\\Models\\Entry');
        CODE,
    'class name in double quotes' => <<<'CODE'
        app("Openbalans\\Core\\Ledger\\Models\\Entry");
        CODE,
    'database class name in a string' => <<<'CODE'
        app('Illuminate\Database\DatabaseManager');
        CODE,
    'PDO' => 'new \PDO("sqlite::memory:");',
    'PDO driver class' => 'new \Pdo\Sqlite("sqlite::memory:");',
    'exists rule in a string' => "['account' => 'exists:accounts,id'];",
    'unique rule in a string' => "['name' => 'required|unique:accounts'];",
    'unique rule with a variable' => '["name" => "unique:{$table}"];',
    'exists rule' => 'Rule::exists("accounts");',
    'unique rule' => 'Rule::unique("accounts");',
    'exists rule class' => 'use Illuminate\Validation\Rules\Exists;',
    'unique rule class, grouped' => 'use Illuminate\Validation\Rules\{Unique};',
    'one scope removed' => '$query->withoutGlobalScope("administration");',
    'all scopes removed' => '$query->withoutGlobalScopes();',
    'query without scopes' => '$model->newQueryWithoutScopes();',
]);

it('accepts contracts and unrelated code (ARC-1)', function (string $code) use ($wayAround): void {
    expect($wayAround->violations("<?php {$code}"))->toBe([]);
})->with([
    'interface' => 'use Openbalans\Core\Ui\DutchAmount;',
    'contract' => 'use Openbalans\Core\Contracts\Money;',
    'route' => 'use Illuminate\Support\Facades\Route;',
    'comment' => '// Never use Illuminate\Database here.',
    'JSON schema' => 'use Illuminate\Contracts\JsonSchema\JsonSchema;',
    'file check' => 'Storage::exists("export.xml");',
    'other validation rule' => 'Rule::in(["debit", "credit"]);',
    'plain text' => "['label' => 'Database', 'help' => 'The name must be unique: no duplicates.'];",
]);

$onlyUsesContracts = fn (string $namespace): ArchExpectation => expect($namespace)->toOnlyUse('Illuminate\Contracts');

it('keeps contracts free of everything but PHP and Laravel contracts', function () use ($onlyUsesContracts): void {
    $onlyUsesContracts('Openbalans\Core\Contracts');
});

it('accepts PHP and Laravel contracts in contracts', function () use ($onlyUsesContracts): void {
    $onlyUsesContracts('Tests\Fixtures\Contracts\Allowed');
});

it('reports any other dependency of contracts', function () use ($onlyUsesContracts): void {
    expect(function () use ($onlyUsesContracts): void {
        $onlyUsesContracts('Tests\Fixtures\Contracts\Forbidden');
    })->toThrow(ExpectationFailedException::class, Collection::class);
});

it('only switches off the ledger triggers in migrations of the ledger (LED-2)', function (): void {
    $root = dirname(__DIR__, 2);
    $files = Finder::create()->files()->name('*.php')->contains('LedgerTriggers')->exclude('vendor')->sortByName()
        ->in([$root.'/bootstrap', $root.'/config', $root.'/core', $root.'/database', $root.'/extensions']);
    $names = array_map(fn (SplFileInfo $file): string => substr($file->getPathname(), strlen($root) + 1), iterator_to_array($files, false));

    expect(array_values(preg_grep('~^core/database/migrations/ledger/~', $names, PREG_GREP_INVERT)))->toBe([
        'core/src/Ledger/Console/CheckTriggers.php',
        'core/src/Ledger/LedgerTriggers.php',
    ]);
});
