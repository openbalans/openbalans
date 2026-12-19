<?php

declare(strict_types=1);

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
        $root.'/app', $root.'/extensions', $root.'/packages/api', $root.'/packages/ledger', $root.'/packages/mcp',
        $root.'/packages/ui', $root.'/resources', $root.'/routes',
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
    'cache' => 'use Openbalans\Platform\Administrations\AdministrationCache;',
    'files' => 'use Openbalans\Platform\Administrations\AdministrationFiles;',
    'controller' => 'class Receipts { public function store(): void {} }',
    'own method' => '$this->cache();',
    'job' => 'ReadNotes::dispatch();',
]);
