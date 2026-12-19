<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Openbalans\Contracts\ContractsServiceProvider;
use Pest\Arch\Contracts\ArchExpectation;
use PHPUnit\Framework\ExpectationFailedException;
use Symfony\Component\Finder\Finder;

// Reads the source instead of using arch(), which skips files without a class, such as routes.
$violations = function (string $code): array {
    $class = <<<'REGEX'
        ~^\\?Openbalans$
        |^\\?Openbalans\\(Ledger|Platform)(?!\\Actions(\\|$))
        |(^|\\)(DB|Database|Eloquent)(\\|$)
        |(^\\?|Facades\\)Schema$
        |^\\?(PDO$|Pdo\\)
        |(^|Rules\\)(Exists|Unique)$
        |^(withoutGlobalScope|newQueryWithoutScope)~x
        REGEX;
    $text = '~^db(\.[\w.]+)?$|(^|\|)(exists|unique):~';
    $found = [];
    $before = '';

    foreach (PhpToken::tokenize($code) as $token) {
        if ($token->isIgnorable()) {
            continue;
        }

        $isText = $token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE]);
        $value = $isText ? str_replace('\\\\', '\\', trim($token->text, '\'"')) : $token->text;
        $isClass = $isText ? str_contains($value, '\\') : $token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE]);

        if (($isClass && preg_match($class, $value) === 1)
            || ($isText && preg_match($text, $value) === 1)
            || preg_match('~Rule::(exists|unique)$~', $before.$value) === 1) {
            $found[] = "{$token->line} {$token->text}";
        }

        $before = substr($before.$value, -20);
    }

    return $found;
};

it('lets api and mcp reach the core through actions only (ARC-2)', function () use ($violations): void {
    $packages = dirname(__DIR__, 2).'/packages';
    $found = [];

    foreach (Finder::create()->files()->name('*.php')->in([$packages.'/api', $packages.'/mcp'])->exclude('vendor') as $file) {
        foreach ($violations($file->getContents()) as $violation) {
            $found[] = "{$file->getPathname()}:{$violation}";
        }
    }

    expect($found)->toBe([]);
});

it('reports a way around the actions (ARC-2)', function (string $code) use ($violations): void {
    expect($violations("<?php {$code}"))->not->toBe([]);
})->with([
    'ledger model' => 'use Openbalans\Ledger\Models\Entry;',
    'platform model, inline' => '\Openbalans\Platform\Models\User::find(1);',
    'grouped import' => 'use Openbalans\Ledger\{Models\Entry};',
    'aliased package' => 'use Openbalans\Ledger as Core;',
    'other core class' => 'use Openbalans\Ledger\Services\Poster;',
    'lookalike namespace' => 'use Openbalans\Ledger\ActionsHelper;',
    'Eloquent' => 'use Illuminate\Database\Eloquent\Model;',
    'query builder' => 'use Illuminate\Database\Query\Builder;',
    'database contract' => 'use Illuminate\Contracts\Database\Query\Builder;',
    'DB facade' => 'use Illuminate\Support\Facades\DB;',
    'DB facade, grouped' => 'use Illuminate\Support\Facades\{DB, Route};',
    'DB alias' => '\DB::table("entries");',
    'schema facade' => 'use Illuminate\Support\Facades\Schema;',
    'database from the container' => "app('db')->table('entries');",
    'grouped import from the root' => 'use Openbalans\{Ledger\Models\Entry};',
    'aliased root' => 'use Openbalans as Core;',
    'schema facade, grouped' => 'use Illuminate\Support\Facades\{Schema, Route};',
    'schema alias' => '\Schema::getConnection();',
    'class name in single quotes' => <<<'CODE'
        app('Openbalans\\Ledger\\Models\\Entry');
        CODE,
    'class name in double quotes' => <<<'CODE'
        app("Openbalans\\Ledger\\Models\\Entry");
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

it('accepts actions and unrelated code (ARC-2)', function (string $code) use ($violations): void {
    expect($violations("<?php {$code}"))->toBe([]);
})->with([
    'ledger action' => 'use Openbalans\Ledger\Actions\PostEntry;',
    'actions namespace' => 'use Openbalans\Platform\Actions;',
    'contract' => 'use Openbalans\Contracts\Money;',
    'route' => 'use Illuminate\Support\Facades\Route;',
    'comment' => '// Never use Illuminate\Database here.',
    'JSON schema' => 'use Illuminate\Contracts\JsonSchema\JsonSchema;',
    'file check' => 'Storage::exists("export.xml");',
    'other validation rule' => 'Rule::in(["debit", "credit"]);',
    'plain text' => "['label' => 'Database', 'help' => 'The name must be unique: no duplicates.'];",
]);

$onlyUsesContracts = fn (string $namespace): ArchExpectation => expect($namespace)->toOnlyUse('Illuminate\Contracts');

it('keeps contracts free of everything but PHP and Laravel contracts', function () use ($onlyUsesContracts): void {
    $onlyUsesContracts('Openbalans\Contracts')->ignoring(ContractsServiceProvider::class);
});

it('accepts PHP and Laravel contracts in contracts', function () use ($onlyUsesContracts): void {
    $onlyUsesContracts('Tests\Fixtures\Contracts\Allowed');
});

it('reports any other dependency of contracts', function () use ($onlyUsesContracts): void {
    expect(function () use ($onlyUsesContracts): void {
        $onlyUsesContracts('Tests\Fixtures\Contracts\Forbidden');
    })->toThrow(ExpectationFailedException::class, Collection::class);
});
