<?php

declare(strict_types=1);

use Openbalans\Core\Administrations\AcrossAdministrations;
use Openbalans\Core\Administrations\RowSecurity;
use Openbalans\Core\Agents\AgentConnections;
use Openbalans\Core\CoreServiceProvider;
use Openbalans\Core\Extensions\Extensions;
use Openbalans\Core\Invitations\InvitationLinks;
use Openbalans\Core\Invitations\Invitations;
use Openbalans\Core\Invitations\RecoveryLinks;
use Openbalans\Core\Members\Access;
use Tests\Support\SourceCode;

$root = dirname(__DIR__, 2);

$sharedStorage = new SourceCode(
    name: <<<'REGEX'
        ~(^|\\)(Cache|Storage|Filesystem)(\\|$)
        |Facades\\File$
        |^(dispatchAfterResponse|afterResponse|defer)$
        |(^|\\)(ShouldBeUnique(UntilProcessing)?|WithoutOverlapping|DebounceFor|RateLimiter|(RateLimited|ThrottlesExceptions)(WithRedis)?)$~x
        REGEX,
    text: '~^(cache|files|filesystem)(\.[\w.]+)?$~',
    code: '~\$debounceFor$|->store(As|Publicly|PubliclyAs)?$|(^|[;{}(,=.?:!&|\[\s])\\\\?cache\($|(return|echo|fn|=>)\\\\?cache\($~',
);

// Locks for unique, limited and debounced jobs have keys in the shared cache, so A could drop a job of B.
it('reaches cache and files through the administration only, and leaves no work for later (DATA-2)', function () use ($sharedStorage, $root): void {
    expect($sharedStorage->in([
        $root.'/extensions', $root.'/core/src/Ledger', $root.'/core/src/Contracts', $root.'/core/src/Ui', $root.'/core/resources', $root.'/core/routes',
    ]))->toBe([]);
});

it('reports shared cache, files and deferred work (DATA-2)', function (string $code) use ($sharedStorage): void {
    expect($sharedStorage->violations("<?php {$code}"))->not->toBe([]);
})->with([
    'cache facade' => 'use Illuminate\Support\Facades\Cache;',
    'cache alias' => '\Cache::get("balance");',
    'cache contract' => 'use Illuminate\Contracts\Cache\Repository;',
    'cache helper' => 'cache()->get("balance");',
    'cache helper, returned' => 'return cache("balance");',
    'cache helper, from the root' => '$balance = \cache("balance");',
    'cache from the container' => "app('cache')->get('balance');",
    'cache store from the container' => "app('cache.store')->get('balance');",
    'storage facade' => 'use Illuminate\Support\Facades\Storage;',
    'storage facade, grouped' => 'use Illuminate\Support\Facades\{Route, Storage};',
    'file facade' => 'use Illuminate\Support\Facades\File;',
    'filesystem' => 'use Illuminate\Filesystem\Filesystem;',
    'filesystem from the container' => "app('filesystem.disk')->get('export.xml');",
    'upload' => '$request->file("receipt")->store("receipts");',
    'upload with a name' => '$file->storeAs("receipts", "1.pdf");',
    'public upload' => '$file?->storePublicly("receipts");',
    'public upload with a name' => '$file->storePubliclyAs("receipts", "1.pdf");',
    'unique job' => 'use Illuminate\Contracts\Queue\ShouldBeUnique;',
    'unique job, grouped' => 'use Illuminate\Contracts\Queue\{ShouldBeUniqueUntilProcessing, ShouldQueue};',
    'job without overlap' => 'new \Illuminate\Queue\Middleware\WithoutOverlapping("import");',
    'debounced job' => '#[\Illuminate\Queue\Attributes\DebounceFor(60)] class Import {}',
    'debounced job, property' => 'class Import { public int $debounceFor = 60; }',
    'rate limited job' => 'use Illuminate\Queue\Middleware\RateLimited;',
    'throttled job' => 'use Illuminate\Queue\Middleware\ThrottlesExceptionsWithRedis;',
    'rate limiter' => 'use Illuminate\Support\Facades\RateLimiter;',
    'job after the response' => 'ReadNotes::dispatchAfterResponse();',
    'closure after the response' => 'defer(fn () => Entry::all());',
]);

it('accepts the administration helpers and unrelated code (DATA-2)', function (string $code) use ($sharedStorage): void {
    expect($sharedStorage->violations("<?php {$code}"))->toBe([]);
})->with([
    'cache' => 'use Openbalans\Core\Administrations\AdministrationCache;',
    'files' => 'use Openbalans\Core\Administrations\AdministrationFiles;',
    'controller' => 'class Receipts { public function store(): void {} }',
    'own method' => '$this->cache();',
    'job' => 'ReadNotes::dispatch();',
]);

// The database lets their rows through on PostgreSQL, so every new user needs a reason in review (ADR-0020).
arch('only the classes that work across administrations enter their scope (DATA-1)')
    ->expect(AcrossAdministrations::class)
    ->toOnlyBeUsedIn([
        Access::class, AgentConnections::class, CoreServiceProvider::class, Extensions::class, InvitationLinks::class, Invitations::class,
        RecoveryLinks::class, RowSecurity::class,
    ]);
