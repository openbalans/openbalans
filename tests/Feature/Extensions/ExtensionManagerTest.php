<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\View;
use Openbalans\Core\Actions\Extensions\DisableExtension;
use Openbalans\Core\Contracts\Extensions\Capability;
use Openbalans\Core\Extensions\ExtensionServiceProvider;
use Openbalans\Core\Extensions\Installed;
use Openbalans\Core\Extensions\Manifest;
use Tests\Support\Extensions\HasExtensions;
use Tests\Support\Extensions\Odd\Extension as Odd;

pest()->use(HasExtensions::class);

beforeEach(function (): void {
    Odd::$name = [];
    $this->setUpExtensions();
    $this->boot = fn (): mixed => app()->register(ExtensionServiceProvider::class, force: true);
});

it('finds installed packages of the type openbalans-extension that declare themselves (ADR-0017)', function (): void {
    $installed = app(Manifest::class)->packages();

    expect(array_keys($installed))->toBe(['acme/example-shop', 'openbalans/example-bank', 'openbalans/example-reader'])
        ->and(array_map(fn (Installed $extension): array => [$extension->version, $extension->maker(), $extension->isFromOpenbalans()], $installed))->toBe([
            'acme/example-shop' => ['v0.3.1', 'acme (author: Acme Invented B.V.)', false],
            'openbalans/example-bank' => ['1.2.0', 'openbalans', true],
            'openbalans/example-reader' => ['1.0.0', 'openbalans', true],
        ]);
});

it('finds no extension in this installation, so the core runs without any (ARC-5)', function (): void {
    expect(new Manifest(base_path('vendor/composer/installed.php'))->packages())->toBe([]);
});

it('registers the migrations and routes of every installed extension, and the rest of enabled ones only', function (): void {
    $bank = dirname(__DIR__, 2).'/Support/Extensions/Bank';
    ($this->boot)();

    expect(app('migrator')->paths())->toContain($bank.'/database/migrations')
        ->and(View::exists('openbalans--example-bank::hello'))->toBeFalse()
        ->and(app('translator')->getLoader()->namespaces())->not->toHaveKey('openbalans--example-bank');
    $this->get('/extensions/openbalans--example-bank/example-bank')->assertNotFound();

    $this->turnOn(self::BANK);
    ($this->boot)();

    expect(View::make('openbalans--example-bank::hello')->render())->toContain('Hallo van de voorbeeldbank.');
    $this->get('/extensions/openbalans--example-bank/example-bank')->assertOk()->assertSee('Example bank');
    $this->get('/example-bank')->assertNotFound();
});

it('answers on routes of an extension only below its own address, so it cannot take the place of the core', function (): void {
    $this->turnOn(self::BANK);
    ($this->boot)();

    $this->get('/extensions/openbalans--example-bank/sign-in')->assertOk()->assertSee('Not the sign-in of the core');
    expect(app('router')->getRoutes()->match(Request::create('/sign-in'))->getName())->toBe('sign_in');
});

it('refuses routes that leave the gate, the web group or the address of the extension (SEC-5)', function (): void {
    Exceptions::fake();
    $this->turnOn(self::BANK);
    ($this->boot)();

    $this->get('/extensions/openbalans--example-bank/without-gate')->assertNotFound();
    $this->get('/extensions/openbalans--example-bank/without-web')->assertNotFound();
    $this->get('/outside-the-extension')->assertNotFound();
    $this->get('/extensions/openbalans--example-bank/example-bank')->assertOk();
    Exceptions::assertReported(fn (LogicException $exception): bool => str_contains($exception->getMessage(), 'openbalans/example-bank'));
});

it('answers on routes of an extension that was turned off while this process ran, never (DATA-2)', function (): void {
    $this->turnOn(self::BANK);
    ($this->boot)();
    $this->askOutside($this->eva, DisableExtension::class, ['package' => self::BANK]);

    $this->get('/extensions/openbalans--example-bank/example-bank')->assertNotFound();
});

it('offers no declaration that lies outside its own package, and no strange version', function (): void {
    expect(app(Manifest::class)->packages())->not->toHaveKeys(['acme/example-elsewhere', 'acme/example-strange-version']);
});

it('offers no extension whose declaration it cannot show', function (array $name, array $capabilities): void {
    Odd::$name = $name;
    Odd::$capabilities = $capabilities;

    expect(new Manifest(dirname(__DIR__, 2).'/Support/Extensions/installed.php')->packages())->not->toHaveKey('acme/example-odd');
})->with([
    'no name' => [[], [Capability::Read]],
    'no English' => [['nl' => 'Vreemd'], [Capability::Read]],
    'empty' => [['nl' => ' ', 'en' => 'Odd'], [Capability::Read]],
    'too long' => [['nl' => str_repeat('a', 101), 'en' => 'Odd'], [Capability::Read]],
    'direction character' => [['nl' => "Vreemd\u{202E}", 'en' => 'Odd'], [Capability::Read]],
    'not a list' => [['nl' => 'Vreemd', 'en' => 'Odd'], ['read' => Capability::Read]],
    'twice' => [['nl' => 'Vreemd', 'en' => 'Odd'], [Capability::Read, Capability::Read]],
    'a code' => [['nl' => 'Vreemd', 'en' => 'Odd'], ['read']],
]);

it('names the vendor as maker when its first author has no name it can show', function (): void {
    Odd::$name = ['nl' => 'Vreemd', 'en' => 'Odd'];
    Odd::$capabilities = [];
    $odd = new Manifest(dirname(__DIR__, 2).'/Support/Extensions/installed.php')->packages()['acme/example-odd'];

    expect([$odd->maker(), $odd->author, $odd->name('de'), $odd->description('en'), $odd->declaration->capabilities()])->toBe(['acme', null, 'Vreemd', 'Odd.', []]);
});

it('starts without extensions before the first migration (ARC-5)', function (): void {
    $this->turnOn(self::BANK);
    $connection = config('database.default');
    config(['database.connections.unmigrated' => ['driver' => 'sqlite', 'database' => ':memory:'], 'database.default' => 'unmigrated']);

    try {
        ($this->boot)();
    } finally {
        config(['database.default' => $connection]);
    }

    expect(View::exists('openbalans--example-bank::hello'))->toBeFalse();
});

it('lets any other problem with the database through', function (): void {
    $this->turnOn(self::BANK);
    $connection = config('database.default');
    config(['database.default' => 'invented']);

    try {
        expect($this->boot)->toThrow(InvalidArgumentException::class);
    } finally {
        config(['database.default' => $connection]);
    }
});
