<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Extensions\EnableExtension;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Runner\FreshSignIn;
use Openbalans\Core\SignIns\RecentSignIn;
use Tests\Support\Extensions\HasExtensions;

pest()->use(HasExtensions::class);

beforeEach(function (): void {
    $this->setUpExtensions();
    $this->state = fn (): array => DB::table('extensions')->pluck('all_administrations', 'package')->map(fn (mixed $all): bool => (bool) $all)->all();
});

it('lists the installed extensions with their state', function (): void {
    $this->artisan('openbalans:extensions')
        ->expectsOutputToContain('acme/example-shop')->expectsOutputToContain('Acme Invented B.V.')
        ->expectsOutputToContain('openbalans/example-bank')->expectsOutputToContain('off')
        ->assertSuccessful();

    expect($this->securityLog()->sole()->requester)->toBe('system:command');
});

it('turns an extension on for all administrations after showing what it may do', function (): void {
    $this->artisan('openbalans:enable-extension', ['package' => self::BANK, '--all' => true])
        ->expectsOutputToContain('May: read, propose, manage, internet')
        ->expectsOutputToContain('May not: post, people, rights, extensions')
        ->expectsConfirmation('Turn on openbalans/example-bank?', 'yes')
        ->assertSuccessful();

    expect(($this->state)())->toBe([self::BANK => true])
        ->and([$this->securityLog()->last()->action, $this->securityLog()->last()->entry_point])->toBe(['extensions.enable', 'command']);
});

it('changes nothing without a yes', function (): void {
    $this->artisan('openbalans:enable-extension', ['package' => self::BANK, '--all' => true])
        ->expectsConfirmation('Turn on openbalans/example-bank?', 'no')
        ->assertFailed();

    expect(($this->state)())->toBe([]);
});

it('turns an extension on for chosen administrations', function (): void {
    $this->artisan('openbalans:enable-extension', ['package' => self::BANK, '--administration' => [(string) $this->a->id, (string) $this->b->id], '--force' => true])->assertSuccessful();

    expect(($this->state)())->toBe([self::BANK => false])
        ->and(DB::table('extension_administrations')->orderBy('administration_id')->pluck('administration_id')->map(fn (mixed $id): int => (int) $id)->all())->toBe([$this->a->id, $this->b->id]);
});

it('turns on an extension of another maker only with --trust-maker', function (): void {
    $this->artisan('openbalans:enable-extension', ['package' => self::SHOP, '--all' => true, '--force' => true])
        ->expectsOutputToContain('not from Openbalans')->expectsOutputToContain('untrusted_maker')->assertFailed();
    expect(($this->state)())->toBe([]);

    $this->artisan('openbalans:enable-extension', ['package' => self::SHOP, '--all' => true, '--trust-maker' => true, '--force' => true])->assertSuccessful();
    expect(($this->state)())->toBe([self::SHOP => true]);
});

it('turns an extension off', function (): void {
    $this->turnOn(self::BANK);

    $this->artisan('openbalans:disable-extension', ['package' => self::BANK, '--force' => true])->assertSuccessful();

    expect(($this->state)())->toBe([])->and($this->securityLog()->last()->requester)->toBe('system:command');
});

it('says when an extension is not installed', function (): void {
    $this->artisan('openbalans:disable-extension', ['package' => 'acme/unknown', '--force' => true])->expectsOutputToContain('not_found')->assertFailed();
});

it('counts a command of the system outside an administration as asked and fresh, and nobody else (MCP-3, SEC-3)', function (): void {
    app()->instance(FreshSignIn::class, app(RecentSignIn::class));
    $input = ['package' => self::BANK, 'allAdministrations' => true, 'capabilities' => $this->seen(['read', 'propose', 'manage', 'internet'])];

    $this->artisan('openbalans:enable-extension', ['package' => self::BANK, '--all' => true, '--force' => true])->assertSuccessful();

    expect(($this->state)())->toBe([self::BANK => true])
        ->and($this->refusal(fn (): mixed => $this->askOutside($this->eva, EnableExtension::class, $input, EntryPoint::Command))->refusal)->toBe(Refused::NEEDS_CONFIRMATION)
        ->and($this->refusal(fn (): mixed => $this->askOutside($this->eva, EnableExtension::class, $input))->refusal)->toBe(Refused::NEEDS_FRESH_SIGN_IN)
        ->and($this->refusal(fn (): mixed => $this->askOutside(new Requester(RequesterKind::System, 'command', extension: self::BANK), EnableExtension::class, $input, EntryPoint::Command))->refusal)->toBe(Refused::FORBIDDEN)
        ->and(app(RecentSignIn::class)->isFresh($this->command()))->toBeFalse();
});

it('shows the vendor next to the author', function (): void {
    $this->artisan('openbalans:enable-extension', ['package' => self::SHOP, '--all' => true, '--trust-maker' => true])
        ->expectsOutputToContain('made by acme (author: Acme Invented B.V.)')
        ->expectsConfirmation('Turn on acme/example-shop?', 'no')
        ->assertFailed();
});
