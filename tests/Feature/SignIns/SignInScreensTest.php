<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\SignIns\FakePasskey;
use Tests\Support\SignIns\HasSignIns;
use Tests\TestCase;

use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\withoutVite;

pest()->use(HasSignIns::class);

beforeEach(function (): void {
    $this->setUpSignIns();
    withoutVite();
    config(['app.url' => 'http://localhost', 'session.driver' => 'database']);
    $this->signInAs = fn (array $input = [], array $headers = ['HX-Request' => 'true']): TestResponse => post('/sign-in/password', ['email' => 'anna@example.org', 'password' => self::PASSWORD, 'code' => $this->code(), ...$input], $headers);
    $this->with = fn (TestResponse $response): TestCase => $this->browse($response->getCookie(config('session.cookie'))->getValue());
});

it('shows the two ways to sign in, in the language of the visitor', function (string $locale, string $welcome, string $password): void {
    app()->setLocale($locale);

    get('/sign-in')->assertOk()->assertSee($welcome)->assertHeader('Cache-Control', 'no-store, private');
    get('/sign-in/password')->assertOk()->assertSee($password)->assertDontSee('platform::')->assertDontSee('ui::');
})->with([['nl', 'Welkom terug', 'Log in met je wachtwoord'], ['en', 'Welcome back', 'Sign in with your password']]);

it('has every text in both languages', function (string $file): void {
    expect(array_keys(require base_path(str_replace('*', 'en', $file))))->toBe(array_keys(require base_path(str_replace('*', 'nl', $file))));
})->with(['packages/platform/lang/*/sign-in.php', 'packages/ui/lang/*/alert.php']);

it('offers only the password where browsers have no passkeys', function (): void {
    config(['app.url' => 'http://192.0.2.1']);

    get('/sign-in')->assertRedirect('/sign-in/password');
    get('/sign-in/password')->assertOk()->assertDontSee('Toch met passkey');
    post('/sign-in/passkey/start')->assertConflict()->assertExactJson(['code' => 'passkeys_unavailable']);
    // Nothing happened and nobody is known, so a stranger cannot fill the log with it (ADR-0010).
    expect(DB::table('security_log')->count())->toBe(0);
});

it('does not cut a password that is as long as allowed', function (): void {
    // A browser counts UTF-16 units: a character can be two.
    get('/sign-in/password')->assertSee('autocomplete="current-password"', false)->assertDontSee('maxlength="128"', false);
});

it('signs in with a password and code, and out again', function (): void {
    get('/')->assertRedirect('/sign-in');
    $signedIn = ($this->signInAs)()->assertNoContent()->assertHeader('HX-Redirect', route('home'));

    ($this->with)($signedIn)->get('/')->assertOk()->assertSee('Je bent ingelogd')->assertHeader('Cache-Control', 'no-store, private');
    ($this->with)($signedIn)->get('/sign-in')->assertRedirect('/');
    ($this->with)($signedIn)->get('/sign-in/password')->assertRedirect('/');
    $signedOut = ($this->with)($signedIn)->post('/sign-out')->assertRedirect('/sign-in');

    expect(DB::table('sign_ins')->sole()->revoked_at)->not->toBeNull();
    ($this->with)($signedOut)->get('/')->assertRedirect('/sign-in');
});

it('signs in with a passkey', function (): void {
    $passkey = new FakePasskey;
    $passkey->belongsTo($this->anna);
    $options = (string) post('/sign-in/passkey/start')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->getContent();

    $signedIn = post('/sign-in/passkey', ['answer' => $passkey->answer($options)], ['HX-Request' => 'true'])->assertNoContent()->assertHeader('HX-Redirect', route('home'));
    ($this->with)($signedIn)->get('/')->assertOk()->assertSee('Je bent ingelogd');
});

it('says the same whatever was wrong, and never repeats what was typed', function (): void {
    $answers = array_map(fn (array $input): string => (string) ($this->signInAs)($input)->assertUnprocessable()->assertSee('Inloggen is niet gelukt')->assertDontSee('<html', false)->getContent(), [
        ['password' => 'wrong-password'], ['code' => '000000'], ['email' => 'nobody@example.org'], ['code' => ''], ['password' => str_repeat('a', 129)], ['code' => ['1']],
    ]);

    expect(array_unique($answers))->toHaveCount(1)->and($answers[0])->not->toContain('anna@')->not->toContain('wrong-password')->not->toContain('000000');
});

it('says how long to wait after too many tries', function (): void {
    foreach (range(1, 20) as $ignored) {
        ($this->signInAs)(['email' => 'nobody@example.org']);
        post('/sign-in/passkey', ['answer' => 'made up']);
    }

    ($this->signInAs)()->assertUnprocessable()->assertSee('Probeer het over 15 minuten opnieuw.')->assertDontSee('Inloggen is niet gelukt');
    $this->travel(14)->minutes();
    post('/sign-in/passkey', ['answer' => 'made up'])->assertUnprocessable()->assertSee('Probeer het over 1 minuut opnieuw.');
});

it('shows an alert when a passkey is refused', function (): void {
    post('/sign-in/passkey', ['answer' => 'made up'])->assertUnprocessable()->assertSee('Inloggen met je passkey is niet gelukt')->assertDontSee('hidden="hidden"', false);
});

it('signs out without being signed in', function (): void {
    post('/sign-out')->assertRedirect('/sign-in');
    expect(DB::table('security_log')->count())->toBe(0);
});

it('goes on without htmx and for who is signed in already', function (): void {
    $signedIn = ($this->signInAs)(headers: [])->assertRedirect('/');

    ($this->with)($signedIn)->post('/sign-in/password', ['email' => 'bram@example.org'])->assertRedirect('/');
    expect(DB::table('sign_ins')->count())->toBe(1);
});
