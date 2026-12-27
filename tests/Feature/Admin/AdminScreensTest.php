<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Openbalans\Core\Actions\Extensions\EnableExtension;
use Openbalans\Core\Actions\Extensions\ViewExtension;
use Openbalans\Core\Actions\Probes\InstallationReadProbe;
use Openbalans\Core\Extensions\Manifest;
use Openbalans\Core\Models\User;
use Openbalans\Core\Runner\FreshSignIn;
use Tests\Support\SignIns\HasSignIns;
use Tests\TestCase;

use function Pest\Laravel\withoutVite;

pest()->use(HasSignIns::class);

const ADMIN_SHOP = 'acme/example-shop';
const ADMIN_BANK = 'openbalans/example-bank';

beforeEach(function (): void {
    $this->setUpSignIns();
    app()->instance(Manifest::class, new Manifest(dirname(__DIR__, 2).'/Support/Extensions/installed.php'));
    withoutVite();
    config(['app.url' => 'http://localhost', 'session.driver' => 'database']);
    $this->giveMethod($this->eva);
    $this->as = function (User $who): TestCase {
        $session = $this->browse()->post('/sign-in/password', ['email' => $who->email, 'password' => self::PASSWORD, 'code' => $this->code()], ['HX-Request' => 'true'])
            ->assertNoContent()->getCookie(config('session.cookie'))->getValue();

        return $this->browse($session);
    };
    // Outside the screen, as if it was turned on earlier.
    $this->turnOn = function (string $package): void {
        $this->signInFreshly();
        $this->askOutside($this->eva, EnableExtension::class, [
            'package' => $package, 'trustsMaker' => true, 'allAdministrations' => true,
            'capabilities' => array_map(fn (string $code): array => ['capability' => $code], $this->askOutside($this->eva, ViewExtension::class, ['package' => $package])->may),
        ]);
        app()->forgetInstance(FreshSignIn::class);
    };
    $this->enable = fn (TestCase $browser, string $package, array $form): TestResponse => $browser->post("/admin/extensions/{$package}", $form);
    $this->isOn = fn (string $package): bool => DB::table('extensions')->where('package', $package)->exists();
});

it('sends a visitor who is not signed in to the sign-in page', function (string $method, string $url): void {
    $this->call($method, $url)->assertRedirect('/sign-in');

    expect(($this->isOn)(ADMIN_SHOP))->toBeFalse();
})->with([['GET', '/admin'], ['GET', '/admin/extensions/acme/example-shop'], ['POST', '/admin/extensions/acme/example-shop']]);

it('is not there for somebody who may not manage the installation', function (string $method, string $url): void {
    $anna = ($this->as)($this->anna);
    ($method === 'GET' ? $anna->get($url) : $anna->post($url, ['for' => 'all', 'trusts_maker' => '1', 'capabilities' => ['read', 'post']]))->assertNotFound();

    expect(($this->isOn)(ADMIN_SHOP))->toBeFalse();
})->with([['GET', '/admin'], ['GET', '/admin/extensions/acme/example-shop'], ['POST', '/admin/extensions/acme/example-shop']]);

it('answers an unknown or removed extension as an unknown page', function (string $url): void {
    ($this->as)($this->eva)->get($url)->assertNotFound();
})->with(['/admin/extensions/acme/unknown', '/admin/extensions/acme/example-broken', '/admin/extensions/acme/example-missing']);

it('has no page for a name outside the pattern of a package', function (string $method, string $url): void {
    $eva = ($this->as)($this->eva);
    ($method === 'GET' ? $eva->get($url) : $eva->post($url, ['for' => 'all', 'trusts_maker' => '1', 'capabilities' => ['read', 'post']]))->assertNotFound();

    expect(DB::table('extensions')->count())->toBe(0);
})->with([
    ['GET', '/admin/extensions/Acme/example-shop'],
    ['GET', '/admin/extensions/acme/..'],
    ['GET', '/admin/extensions/acme/example-shop/extra'],
    ['GET', '/admin/extensions/acme'],
    ['POST', '/admin/extensions/acme/EXAMPLE-SHOP'],
    ['POST', '/admin/extensions/acme/example-shop/extra'],
]);

it('refuses a form without the token of the page (SEC-6)', function (): void {
    $eva = ($this->as)($this->eva);
    // Laravel skips the check in the testing environment.
    app()->detectEnvironment(fn (): string => 'local');

    ($this->enable)($eva, ADMIN_BANK, ['for' => 'all', 'capabilities' => ['read', 'propose', 'manage', 'internet']])->assertStatus(419);

    expect(($this->isOn)(ADMIN_BANK))->toBeFalse();
});

it('asks attention for every installed extension that is off, with a button for the first only', function (): void {
    $page = ($this->as)($this->eva)->get('/admin')->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    $page->assertSeeInOrder(['Beheer', 'Terug naar de boekhouding', 'Overzicht', 'Vraagt je aandacht', 'Voorbeeldwinkel is geïnstalleerd', 'Van Acme Invented B.V. (acme)',
        'Voorbeeldbank is geïnstalleerd', 'Van Openbalans', 'Voorbeeldlezer is geïnstalleerd', 'Extensies', '0 aan, 3 uit', 'Laatst in het beveiligingslog', 'Ingelogd met wachtwoord en app-code'])
        ->assertSee('href="'.route('admin.extension', ['vendor' => 'acme', 'name' => 'example-shop']).'"', false)
        ->assertSee('href="'.route('home').'"', false);

    expect(substr_count((string) $page->getContent(), 'Bekijken en aanzetten'))->toBe(3)
        ->and(substr_count((string) $page->getContent(), 'ob-task-primary'))->toBe(1);
});

it('links to nothing that does not exist yet', function (): void {
    ($this->as)($this->eva)->get('/admin')->assertOk()
        ->assertDontSee('Mensen en rechten')->assertDontSee('Agents koppelen')->assertDontSee('Installatie en updates')->assertDontSee('Hele log')
        ->assertDontSee('href="#"', false);
});

it('shows a calm block when nothing needs attention, and the count of what is on', function (): void {
    array_map($this->turnOn, [ADMIN_SHOP, ADMIN_BANK, 'openbalans/example-reader']);

    ($this->as)($this->eva)->get('/admin')->assertOk()
        ->assertSee('Vraagt je aandacht')->assertSee('Niets dat op je wacht')->assertDontSee('Bekijken en aanzetten')
        ->assertSee('3 aan, 0 uit')
        ->assertSeeInOrder(['Laatst in het beveiligingslog', 'Ingelogd met wachtwoord en app-code', 'Extensie aangezet']);
});

it('leaves reading out of the last lines of the security log', function (): void {
    $eva = ($this->as)($this->eva);
    $eva->get('/admin')->assertOk();
    $page = $eva->get('/admin')->assertOk();

    expect(DB::table('security_log')->where('action', 'extensions.list')->count())->toBe(2);
    $page->assertDontSee('extensions.list')->assertDontSee('installation.view_security_log')->assertDontSee('Extensies bekijken');
});

it('keeps showing what happened however often the overview is read', function (): void {
    $eva = ($this->as)($this->eva);

    foreach (range(1, 30) as $visit) {
        $eva->get('/admin')->assertOk();
    }

    expect(DB::table('security_log')->count())->toBeGreaterThan(60);
    $eva->get('/admin')->assertOk()->assertSee('Ingelogd met wachtwoord en app-code');
});

it('says when it happened, and what did not succeed', function (): void {
    $this->travelTo('2026-12-17 10:00:00 UTC');
    ($this->as)($this->eva);
    $this->travelTo('2026-12-18 09:30:00 UTC');
    ($this->as)($this->anna)->get('/admin')->assertNotFound();
    $this->refusal(fn (): mixed => $this->askOutside($this->anna, InstallationReadProbe::class));
    $this->travelTo('2026-12-19 12:00:00 UTC');

    ($this->as)($this->eva)->get('/admin')->assertOk()->assertSeeInOrder([
        'Vandaag 12:00', 'Ingelogd met wachtwoord en app-code',
        'Gisteren 09:30', '<code>probes.read_installation</code>, niet gelukt', 'Gisteren 09:30', 'Extensies bekijken, niet gelukt', 'Gisteren 09:30', 'Ingelogd',
        '17 dec', '10:00', 'Ingelogd',
    ], false);
});

it('speaks English too', function (): void {
    app()->setLocale('en');

    $eva = ($this->as)($this->eva);
    $eva->get('/admin')->assertOk()->assertSee('Needs your attention')->assertSee('Example shop is installed')->assertSee('0 on, 3 off')
        ->assertDontSee('openbalans::');
    $eva->get('/admin/extensions/acme/example-shop')->assertOk()->assertSee('Tick the ones below.')->assertSee('version 0.3.1')->assertDontSee('openbalans::');
});

it('has every text in both languages', function (string $file): void {
    expect(array_keys(Arr::dot(require base_path(str_replace('*', 'en', $file)))))->toBe(array_keys(Arr::dot(require base_path(str_replace('*', 'nl', $file)))));
})->with(['core/lang/*/admin.php']);

it('shows what an extension of Openbalans may and may not do, without asking to trust its maker', function (): void {
    ($this->as)($this->eva)->get('/admin/extensions/openbalans/example-bank')->assertOk()
        ->assertSeeInOrder(['Voorbeeldbank aanzetten', 'Haalt verzonnen bankregels op.', 'Wat ze mag', 'Gegevens inzien', 'Voorstellen doen', 'Instellingen van de administratie beheren', 'Contact maken met een dienst op internet',
            'Wat ze niet mag', 'Niet definitief boeken.', 'Nooit mensen toevoegen', 'Voor welke administraties', 'Alle administraties', 'Ook administraties die later bijkomen',
            'Alleen gekozen administraties', 'Bakkerij A', 'Garage B', 'Aanzetten', 'Annuleren'])
        ->assertDontSee('Niet van Openbalans')->assertDontSee('trusts_maker')
        ->assertSee('name="capabilities[]" value="manage"', false)
        ->assertSee('href="'.route('admin').'"', false)
        // Nobody chooses by accident: no choice is made, and one is needed.
        ->assertSee('type="radio" name="for" value="all" required>', false)->assertSee('type="radio" name="for" value="chosen" required>', false)
        // The overview is the parent of this page, which it is not.
        ->assertSee('class="ob-admin-parent" href="'.route('admin').'"', false)->assertDontSee('aria-current="page"', false);
});

it('offers only all administrations while there are none', function (): void {
    $details = $this->askOutside($this->eva, ViewExtension::class, ['package' => ADMIN_BANK]);
    $html = view('openbalans::admin.extension', ['extension' => $details, 'administrations' => [], 'for' => null, 'chosen' => [], 'refusal' => null])->render();

    expect($html)->toContain('type="radio" name="for" value="all" checked')
        ->not->toContain('value="chosen"')
        ->toContain('Er zijn nog geen administraties.');
});

it('shows which administrations it is on for, and that the ticks do not count for all, with the list usable without a script', function (): void {
    ($this->turnOn)(ADMIN_BANK);

    ($this->as)($this->eva)->get('/admin/extensions/openbalans/example-bank')->assertOk()
        ->assertSee('type="radio" name="for" value="all" required checked>', false)
        ->assertSee('<fieldset class="ob-admin-chosen" data-chosen>', false)
        ->assertSee('Bij alle administraties tellen deze vinkjes niet.');
});

it('warns about an extension of another maker, with maker, package and version', function (): void {
    ($this->as)($this->eva)->get('/admin/extensions/acme/example-shop')->assertOk()
        ->assertSeeInOrder(['Voorbeeldwinkel aanzetten', 'Niet van Openbalans', 'Acme Invented B.V. (acme)', 'acme/example-shop', 'versie 0.3.1', 'Wat ze mag', 'Definitief boeken.',
            'Ik weet dat deze extensie niet van Openbalans is en vertrouw de maker'])
        ->assertDontSee('v0.3.1')
        ->assertSee('id="trust" name="trusts_maker"', false)
        // A screen reader says why the button does not work yet.
        ->assertSee('data-needs-consent aria-describedby="trust-label"', false)->assertSee('id="trust-label"', false);
});

it('turns on an extension of another maker only when its maker is trusted (ADR-0017)', function (): void {
    $eva = ($this->as)($this->eva);
    $form = ['for' => 'all', 'capabilities' => ['read', 'post']];

    ($this->enable)($eva, ADMIN_SHOP, $form)->assertUnprocessable()->assertSee('Vink aan dat je de maker vertrouwt')->assertSee('Voorbeeldwinkel aanzetten');
    expect(($this->isOn)(ADMIN_SHOP))->toBeFalse();

    ($this->enable)($eva, ADMIN_SHOP, [...$form, 'trusts_maker' => '1'])->assertRedirect('/admin');
    $eva->get('/admin')->assertOk()->assertSee('Voorbeeldwinkel staat aan.')->assertSee('1 aan, 2 uit')->assertDontSee('Voorbeeldwinkel is geïnstalleerd');

    expect(DB::table('extensions')->where('package', ADMIN_SHOP)->sole()->all_administrations)->toBeTruthy()
        ->and(DB::table('security_log')->where('action', 'extensions.enable')->where('result', 'succeeded')->sole()->entry_point)->toBe('screen');
});

it('turns an extension on for the chosen administrations only', function (): void {
    $eva = ($this->as)($this->eva);
    $form = ['for' => 'chosen', 'capabilities' => ['read', 'propose', 'manage', 'internet']];

    ($this->enable)($eva, ADMIN_BANK, $form)->assertUnprocessable()->assertSee('Kies voor welke administraties');
    expect(($this->isOn)(ADMIN_BANK))->toBeFalse();

    ($this->enable)($eva, ADMIN_BANK, [...$form, 'administrations' => [(string) $this->b->id]])->assertRedirect('/admin');
    $extension = DB::table('extensions')->where('package', ADMIN_BANK)->sole();

    expect($extension->all_administrations)->toBeFalsy()
        ->and(DB::table('extension_administrations')->where('extension_id', $extension->id)->pluck('administration_id')->all())->toEqual([$this->b->id]);
    $eva->get('/admin/extensions/openbalans/example-bank')->assertOk()->assertSee('value="'.$this->b->id.'" checked', false)->assertDontSee('value="'.$this->a->id.'" checked', false);
});

it('ignores the chosen administrations when it is on for all', function (): void {
    ($this->enable)(($this->as)($this->eva), ADMIN_BANK, ['for' => 'all', 'administrations' => [(string) $this->a->id], 'capabilities' => ['read', 'propose', 'manage', 'internet']])->assertRedirect('/admin');

    expect(DB::table('extensions')->where('package', ADMIN_BANK)->sole()->all_administrations)->toBeTruthy()
        ->and(DB::table('extension_administrations')->count())->toBe(0);
});

it('refuses what the extension does not ask for (ADR-0006)', function (): void {
    ($this->enable)(($this->as)($this->eva), ADMIN_BANK, ['for' => 'all', 'capabilities' => ['read', 'propose', 'post', 'manage', 'internet']])
        ->assertUnprocessable()->assertSee('Deze extensie vraagt nu iets anders');

    expect(($this->isOn)(ADMIN_BANK))->toBeFalse();
});

it('asks to look again when the extension asks for something else than the page showed', function (): void {
    ($this->enable)(($this->as)($this->eva), ADMIN_SHOP, ['for' => 'all', 'trusts_maker' => '1', 'capabilities' => ['read']])
        ->assertUnprocessable()->assertSee('Deze extensie vraagt nu iets anders')->assertSee('name="capabilities[]" value="post"', false);

    expect(($this->isOn)(ADMIN_SHOP))->toBeFalse();
});

it('marks what is new since the last approval', function (): void {
    ($this->turnOn)(ADMIN_SHOP);
    // As if an earlier version asked to read only.
    DB::table('extensions')->update(['capabilities' => 'read']);

    $page = ($this->as)($this->eva)->get('/admin/extensions/acme/example-shop')->assertOk()->assertSeeInOrder(['Wat ze mag', 'Gegevens inzien', 'Definitief boeken.', 'Nieuw', 'Wat ze niet mag']);

    expect(substr_count((string) $page->getContent(), 'ob-admin-new'))->toBe(1);
    $page->assertSee('Nieuw<span class="ob-sr-only"> sinds je haar de vorige keer aanzette</span>', false)->assertDontSee('title=', false);
});

it('asks to sign in again when the sign-in is not fresh, and turns nothing on (SEC-3)', function (): void {
    $eva = ($this->as)($this->eva);
    $this->travel(6)->minutes();

    ($this->enable)($eva, ADMIN_BANK, ['for' => 'all', 'capabilities' => ['read', 'propose', 'manage', 'internet']])
        ->assertUnprocessable()->assertSee('Log opnieuw in')->assertSee('action="'.route('sign_out').'"', false);

    expect(($this->isOn)(ADMIN_BANK))->toBeFalse();
});

it('reads only what it understands from the form', function (array $form): void {
    ($this->enable)(($this->as)($this->eva), ADMIN_BANK, ['capabilities' => ['read', 'propose', 'manage', 'internet'], ...$form])->assertUnprocessable();

    expect(($this->isOn)(ADMIN_BANK))->toBeFalse();
})->with([
    'no choice' => [[]],
    'odd choice' => [['for' => ['all']]],
    'odd list' => [['for' => 'chosen', 'administrations' => 'all']],
    'no number' => [['for' => 'chosen', 'administrations' => ['A']]],
]);
