<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Openbalans\Core\Actions\Administrations\AdministrationOutput;
use Openbalans\Core\Actions\Extensions\DisableExtension;
use Openbalans\Core\Actions\Extensions\EnableExtension;
use Openbalans\Core\Actions\Extensions\ExtensionDetails;
use Openbalans\Core\Actions\Extensions\ExtensionList;
use Openbalans\Core\Actions\Extensions\ExtensionRefusal;
use Openbalans\Core\Actions\Extensions\ExtensionSummary;
use Openbalans\Core\Actions\Extensions\ListExtensions;
use Openbalans\Core\Actions\Extensions\ViewExtension;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Extensions\Capability;
use Openbalans\Core\Extensions\Manifest;
use Openbalans\Core\Runner\FreshSignIn;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Extensions\HasExtensions;
use Tests\Support\Members\NoFreshSignIn;

pest()->use(HasExtensions::class);

beforeEach(function (): void {
    $this->travelTo('2026-12-19 12:00:00 UTC');
    $this->setUpExtensions();
    $this->view = fn (string $package): ExtensionDetails => $this->askOutside($this->eva, ViewExtension::class, ['package' => $package]);
    $this->changes = fn (): array => json_decode((string) $this->securityLog()->last()->changes, true);
    $this->bankOff = new ExtensionDetails(
        'openbalans/example-bank', 'Voorbeeldbank', 'Haalt verzonnen bankregels op.', '1.2.0', 'openbalans', null, true, true, false,
        ['read', 'propose', 'manage', 'internet'], ['post', 'people', 'rights', 'extensions'], [], false, [],
    );
    $this->bankInput = ['package' => self::BANK, 'allAdministrations' => true, 'capabilities' => $this->seen(['read', 'propose', 'manage', 'internet'])];
});

it('behaves the same through every entry point (ARC-2)', function (): void {
    $eva = new Requester(RequesterKind::User, (string) $this->eva->id);
    $bankOn = new ExtensionDetails(...[...get_object_vars($this->bankOff), 'isEnabled' => true, 'allAdministrations' => true]);

    SameEverywhere::prove(ListExtensions::class, [], new ExtensionList([
        new ExtensionSummary('acme/example-shop', 'Voorbeeldwinkel', 'Boekt verzonnen verkopen.', 'v0.3.1', 'acme', 'Acme Invented B.V.', false, true, false),
        new ExtensionSummary('openbalans/example-bank', 'Voorbeeldbank', 'Haalt verzonnen bankregels op.', '1.2.0', 'openbalans', null, true, true, false),
        new ExtensionSummary('openbalans/example-reader', 'Voorbeeldlezer', 'Leest verzonnen notities.', '1.0.0', 'openbalans', null, true, true, false),
    ]), requester: $eva);
    SameEverywhere::prove(ViewExtension::class, ['package' => self::BANK], $this->bankOff, requester: $eva);
    SameEverywhere::prove(EnableExtension::class, $this->bankInput, $bankOn, requester: $eva);
    SameEverywhere::prove(DisableExtension::class, ['package' => self::BANK], $this->bankOff, requester: $eva);
    SameEverywhere::prove(ViewExtension::class, ['package' => 'acme/unknown'], new Refused(Refused::NOT_FOUND), requester: $eva);
});

it('keeps every installed extension off until an administrator turns it on (ARC-5)', function (): void {
    $list = $this->askOutside($this->eva, ListExtensions::class)->extensions;

    expect(array_column($list, 'isEnabled', 'package'))->toBe(['acme/example-shop' => false, 'openbalans/example-bank' => false, 'openbalans/example-reader' => false])
        ->and(DB::table('extensions')->count())->toBe(0);
});

it('describes what it may and may not do, in the language of the screen', function (): void {
    app()->setLocale('en');
    $shop = ($this->view)(self::SHOP);

    expect([$shop->name, $shop->description, $shop->vendor, $shop->author, $shop->version, $shop->isFromOpenbalans])->toBe(['Example shop', 'Posts invented sales.', 'acme', 'Acme Invented B.V.', 'v0.3.1', false])
        ->and($shop->may)->toBe(['read', 'post'])
        ->and($shop->mayNot)->toBe(['propose', 'manage', 'internet', 'people', 'rights', 'extensions']);
});

it('turns an extension on for all administrations, also later ones, and off again (AUD-1)', function (): void {
    $on = $this->turnOn(self::BANK);

    expect([$on->isEnabled, $on->allAdministrations, $on->administrations])->toBe([true, true, []])
        ->and($this->securityLog()->last()->kind)->toBe('extension')
        ->and($this->securityLog()->last()->subject_id)->toBe('openbalans--example-bank')
        ->and($this->securityLog()->last()->delete_after)->toBeNull()
        ->and(($this->changes)())->toBe([
            'enabled' => ['old' => false, 'new' => true],
            'version' => ['old' => null, 'new' => '1.2.0'],
            'capabilities' => ['old' => null, 'new' => 'read,propose,manage,internet'],
            'administrations' => ['old' => null, 'new' => 'all'],
        ]);

    $off = $this->askOutside($this->eva, DisableExtension::class, ['package' => self::BANK]);

    expect($off)->toEqual($this->bankOff)
        ->and(DB::table('extensions')->count())->toBe(0)
        ->and(($this->changes)())->toBe([
            'enabled' => ['old' => true, 'new' => false],
            'version' => ['old' => '1.2.0', 'new' => null],
            'capabilities' => ['old' => 'read,propose,manage,internet', 'new' => null],
            'administrations' => ['old' => 'all', 'new' => null],
        ]);
});

it('turns an extension on for chosen administrations only, and changes that choice', function (): void {
    $on = $this->turnOn(self::BANK, ['administrations' => [['administration' => $this->b->id]]]);

    expect([$on->allAdministrations, $on->administrations])->toEqual([false, [new AdministrationOutput($this->b->id, 'Garage B')]])
        ->and(($this->changes)()['administrations'])->toBe(['old' => null, 'new' => (string) $this->b->id]);

    $changed = $this->turnOn(self::BANK, ['administrations' => [['administration' => $this->b->id], ['administration' => $this->a->id]]]);

    expect(array_column($changed->administrations, 'name'))->toBe(['Bakkerij A', 'Garage B'])
        ->and(($this->changes)())->toBe(['administrations' => ['old' => (string) $this->b->id, 'new' => "{$this->a->id},{$this->b->id}"]])
        ->and(($this->view)(self::BANK))->toEqual($changed);
});

it('needs a choice between all administrations and some that exist', function (array $input, string $refusal): void {
    expect($this->refusal(fn () => $this->turnOn(self::BANK, [...$input, 'capabilities' => $this->seen(['read', 'propose', 'manage', 'internet'])]))->refusal)->toBe($refusal)
        ->and(DB::table('extensions')->count())->toBe(0);
})->with([
    'neither' => [['allAdministrations' => false], ExtensionRefusal::CHOOSE_ADMINISTRATIONS],
    'both' => [fn (): array => ['allAdministrations' => true, 'administrations' => [['administration' => $this->a->id]]], ExtensionRefusal::CHOOSE_ADMINISTRATIONS],
    'one that does not exist' => [['administrations' => [['administration' => 999_999]]], Refused::NOT_FOUND],
]);

it('turns on an extension of another maker only when the administrator trusts that maker', function (): void {
    $without = fn () => $this->askOutside($this->eva, EnableExtension::class, ['package' => self::SHOP, 'allAdministrations' => true, 'capabilities' => $this->seen(['read', 'post'])]);

    expect($this->refusal($without)->refusal)->toBe(ExtensionRefusal::UNTRUSTED_MAKER)
        ->and(DB::table('extensions')->count())->toBe(0);

    expect($this->turnOn(self::SHOP)->isEnabled)->toBeTrue()
        ->and(($this->changes)()['trusts_maker'])->toBe(['old' => null, 'new' => 'acme (author: Acme Invented B.V.)']);
});

it('refuses an extension that is not installed, or not valid', function (string $action, array $input): void {
    expect($this->refusal(fn () => $this->askOutside($this->eva, $action, ['package' => 'acme/example-broken', ...$input]))->refusal)->toBe(Refused::NOT_FOUND);
})->with([
    'turn on' => [EnableExtension::class, ['allAdministrations' => true]],
    'turn off, never on' => [DisableExtension::class, []],
    'view' => [ViewExtension::class, []],
]);

it('lets administrators of the installation only do this, and change it only when fresh (SEC-5, SEC-3)', function (): void {
    foreach ([ListExtensions::class => [], ViewExtension::class => ['package' => self::BANK], EnableExtension::class => $this->bankInput, DisableExtension::class => ['package' => self::BANK]] as $action => $input) {
        expect($this->refusal(fn () => $this->askOutside($this->anna, $action, $input))->refusal)->toBe(Refused::FORBIDDEN);
    }

    app()->instance(FreshSignIn::class, new NoFreshSignIn);

    expect($this->refusal(fn () => $this->turnOn(self::BANK))->refusal)->toBe(Refused::NEEDS_FRESH_SIGN_IN)
        ->and($this->refusal(fn () => $this->askOutside($this->eva, DisableExtension::class, ['package' => self::BANK]))->refusal)->toBe(Refused::NEEDS_FRESH_SIGN_IN);
});

it('shows what turning on again grants, marking what is new since the approval', function (): void {
    $this->turnOn(self::SHOP);
    // As if version 1 asked to read only, and this version also asks to post.
    DB::table('extensions')->update(['capabilities' => 'read']);
    $shop = ($this->view)(self::SHOP);

    expect([$shop->may, $shop->newSinceApproval])->toBe([['read', 'post'], ['post']])
        ->and($this->refusal(fn () => $this->turnOn(self::SHOP, ['allAdministrations' => true, 'capabilities' => $this->seen(['read'])]))->refusal)->toBe(ExtensionRefusal::CAPABILITIES_CHANGED)
        ->and(DB::table('extensions')->value('capabilities'))->toBe('read');

    $again = $this->turnOn(self::SHOP);
    expect([$again->may, $again->newSinceApproval])->toBe([['read', 'post'], []])
        ->and(($this->changes)()['capabilities'])->toBe(['old' => 'read', 'new' => 'read,post']);
});

it('refuses to turn on what differs from what the administrator saw', function (array $seen): void {
    expect($this->refusal(fn () => $this->turnOn(self::BANK, ['allAdministrations' => true, 'capabilities' => $this->seen($seen)]))->refusal)->toBe(ExtensionRefusal::CAPABILITIES_CHANGED);
})->with([
    'less' => [['read']],
    'more' => [['read', 'propose', 'post', 'manage', 'internet']],
    'nothing' => [[]],
]);

it('turns off and lists an extension that was removed while on', function (): void {
    $this->turnOn(self::BANK);
    app()->instance(Manifest::class, new Manifest(__DIR__.'/nowhere.php'));
    $list = $this->askOutside($this->eva, ListExtensions::class)->extensions;

    expect($list)->toEqual([new ExtensionSummary(self::BANK, self::BANK, '', '1.2.0', 'openbalans', null, true, false, true)]);

    $off = $this->askOutside($this->eva, DisableExtension::class, ['package' => self::BANK]);
    expect([$off->isInstalled, $off->isEnabled, $off->may])->toBe([false, false, []])
        ->and(DB::table('extensions')->count())->toBe(0)
        ->and(($this->changes)()['enabled'])->toBe(['old' => true, 'new' => false])
        ->and($this->refusal(fn () => $this->askOutside($this->eva, DisableExtension::class, ['package' => self::BANK]))->refusal)->toBe(Refused::NOT_FOUND);
});

it('explains every line of what an extension may and may not do in Dutch and English (DS-2)', function (string $locale): void {
    $codes = [...array_map(fn (Capability $capability): string => $capability->value, Capability::cases()), 'people', 'rights', 'extensions'];
    $texts = Lang::get('openbalans::extensions', [], $locale, false);

    expect(array_keys($texts['may']))->toEqualCanonicalizing(array_column(Capability::cases(), 'value'))
        ->and(array_keys($texts['may_not']))->toEqualCanonicalizing($codes)
        ->and(array_filter([...$texts['may'], ...$texts['may_not']], fn (string $text): bool => preg_match('/^\p{Lu}.+\.$/u', $text) !== 1))->toBe([]);
})->with(['nl', 'en']);
