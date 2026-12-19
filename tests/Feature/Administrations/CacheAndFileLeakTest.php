<?php

declare(strict_types=1);

use Illuminate\Cache\DatabaseStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Openbalans\Platform\Administrations\AdministrationCache;
use Openbalans\Platform\Administrations\AdministrationFiles;
use Openbalans\Platform\Administrations\NoCurrentAdministration;
use Tests\Support\Administrations\UsesNotes;

pest()->use(UsesNotes::class);

beforeEach(function (): void {
    config(['cache.default' => 'database']);

    // Not Storage::fake(): its directory is shared, and tests for several databases run at the same time.
    $this->directory = sys_get_temp_dir().'/openbalans-'.Str::uuid();
    Storage::set('local', Storage::build(['driver' => 'local', 'root' => $this->directory]));
});

afterEach(fn () => File::deleteDirectory($this->directory));

it('keeps cache values per administration (DATA-2)', function (): void {
    $cache = app(AdministrationCache::class);

    $this->in($this->a, function () use ($cache): void {
        $cache->put('balance', 'A', 60);

        expect($cache->get('balance'))->toBe('A')
            ->and($cache->add('balance', 'again', 60))->toBeFalse()
            ->and($cache->remember('balance', 60, fn (): string => 'again'))->toBe('A');
    });

    $this->in($this->b, function () use ($cache): void {
        foreach (['balance', "administration:{$this->a->id}:balance", "../{$this->a->id}:balance"] as $key) {
            expect($cache->get($key))->toBeNull();
        }

        expect($cache->add('balance', 'B', 60))->toBeTrue()->and($cache->get('balance'))->toBe('B');

        $cache->forget('balance');
        expect($cache->remember('balance', 60, fn (): string => 'new'))->toBe('new');
    });

    expect($this->in($this->a, fn (): mixed => $cache->get('balance')))->toBe('A');
});

it('leaves adding a value to the store, which does it atomically', function (): void {
    // Without get() on the mock, reading first would fail.
    $store = Mockery::mock(DatabaseStore::class);
    $store->shouldReceive('add')->once()->with("administration:{$this->a->id}:import", 1, 60)->andReturnFalse();
    Cache::extend('spy', fn () => Cache::repository($store));
    config(['cache.stores.spy' => ['driver' => 'spy'], 'cache.default' => 'spy']);

    expect($this->in($this->a, fn (): bool => app(AdministrationCache::class)->add('import', 1, 60)))->toBeFalse();
});

it('locks per administration', function (): void {
    $cache = app(AdministrationCache::class);
    $lock = fn (): bool => $cache->lock('import', 60)->get();

    expect($this->in($this->a, $lock))->toBeTrue()
        ->and($this->in($this->a, $lock))->toBeFalse()
        ->and($this->in($this->b, $lock))->toBeTrue();
});

it('does not use the cache without an administration', function (Closure $use): void {
    expect(fn (): mixed => $use->call($this))->toThrow(NoCurrentAdministration::class);
})->with([
    'get' => fn (): mixed => app(AdministrationCache::class)->get('balance'),
    'put' => fn (): mixed => app(AdministrationCache::class)->put('balance', 1, 60),
    'forget' => fn (): mixed => app(AdministrationCache::class)->forget('balance'),
    'lock' => fn (): mixed => app(AdministrationCache::class)->lock('balance', 1),
]);

it('does not find a value that was stored outside an administration', function (): void {
    Cache::put('balance', 'shared', 60);

    expect($this->in($this->a, fn (): mixed => app(AdministrationCache::class)->get('balance')))->toBeNull();
});

it('keeps files per administration (DATA-2)', function (): void {
    $files = app(AdministrationFiles::class);

    $this->in($this->a, function () use ($files): void {
        $files->put('invoices/2026-001.xml', '<a/>');

        expect($files->get('invoices/2026-001.xml'))->toBe('<a/>')
            ->and(stream_get_contents($files->readStream('invoices/2026-001.xml')))->toBe('<a/>');
    });

    $this->in($this->b, function () use ($files): void {
        expect($files->exists('invoices/2026-001.xml'))->toBeFalse()
            ->and($files->get('invoices/2026-001.xml'))->toBeNull()
            ->and($files->readStream('invoices/2026-001.xml'))->toBeNull();

        $files->delete('invoices/2026-001.xml');
    });

    Storage::disk('local')->assertExists("administrations/{$this->a->id}/invoices/2026-001.xml");
    $this->in($this->a, fn () => $files->delete('invoices/2026-001.xml'));
    Storage::disk('local')->assertMissing("administrations/{$this->a->id}/invoices/2026-001.xml");
});

it('refuses a path that could leave the administration', function (string $path): void {
    $path = str_replace('{A}', (string) $this->a->id, $path);
    $files = app(AdministrationFiles::class);

    $this->in($this->b, function () use ($files, $path): void {
        expect(fn () => $files->get($path))->toThrow(InvalidArgumentException::class)
            ->and(fn () => $files->readStream($path))->toThrow(InvalidArgumentException::class)
            ->and(fn () => $files->exists($path))->toThrow(InvalidArgumentException::class)
            ->and(fn () => $files->put($path, 'x'))->toThrow(InvalidArgumentException::class)
            ->and(fn () => $files->delete($path))->toThrow(InvalidArgumentException::class);
    });
})->with([
    'parent' => '../{A}/secret.xml',
    'parent halfway' => 'invoices/../../{A}/secret.xml',
    'parent at the end' => 'invoices/..',
    'current directory' => './secret.xml',
    'absolute' => '/etc/passwd',
    'drive' => 'C:/secret.xml',
    'stream wrapper' => 'file://secret.xml',
    'encoded' => '%2e%2e/{A}/secret.xml',
    'encoded slash' => '..%2f{A}%2fsecret.xml',
    'encoded twice' => '%252e%252e/secret.xml',
    'backslash' => '..\\{A}\\secret.xml',
    'NUL' => "secret.xml\0.pdf",
    'line break at the end' => "secret.xml\n",
    'lookalike dots' => '‥/{A}/secret.xml',
    'empty part' => 'invoices//secret.xml',
    'empty' => '',
]);

it('does not touch files without an administration', function (): void {
    app(AdministrationFiles::class)->get('secret.xml');
})->throws(NoCurrentAdministration::class);

it('reports a file that could not be written', function (): void {
    $disk = Mockery::mock(Storage::disk('local'))->makePartial();
    $disk->shouldReceive('put')->andReturn(false);
    Storage::set('local', $disk);

    $this->in($this->a, fn () => app(AdministrationFiles::class)->put('secret.xml', 'x'));
})->throws(RuntimeException::class);
