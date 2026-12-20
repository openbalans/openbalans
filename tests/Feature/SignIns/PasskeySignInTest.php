<?php

declare(strict_types=1);

use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Actions\SignIns\PasskeyQuestion;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\Actions\SignIns\SignInWithPasskey;
use Openbalans\Platform\Actions\SignIns\StartPasskey;
use Openbalans\Platform\Installation\AppUrl;
use Openbalans\Platform\SignIns\Visitor;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\SignIns\FakePasskey;
use Tests\Support\SignIns\HasSignIns;

pest()->use(HasSignIns::class);

beforeEach(function (): void {
    $this->setUpSignIns();
    config(['app.url' => 'http://localhost']);
    $this->passkey = new FakePasskey;
    $this->row = $this->passkey->belongsTo($this->anna);
    $this->start = fn (): string => $this->askOutside($this->guest(), StartPasskey::class)->options;
    $this->try = fn (string $answer): SignInOutcome => $this->askOutside($this->guest(), SignInWithPasskey::class, ['answer' => $answer]);
    $this->outcomes = fn (): array => DB::table('security_log')->orderBy('id')->pluck('outcome')->all();
});

$failed = fn (): SignInOutcome => new SignInOutcome(null, SignInOutcome::FAILED, null);

it('behaves the same through every entry point (ARC-2)', function () use ($failed): void {
    $input = ['answer' => $this->passkey->answer(($this->start)())];

    // A job has no visitor, so it gets one here to compare the rest.
    Event::listen(JobProcessing::class, fn () => $this->visit());
    SameEverywhere::prove(StartPasskey::class, [], new PasskeyQuestion(''), generated: ['options'], isLogged: false);
    SameEverywhere::prove(SignInWithPasskey::class, $input, new SignInOutcome('', null, null), generated: ['token']);
    SameEverywhere::prove(SignInWithPasskey::class, ['answer' => 'made up'], $failed());
});

it('asks for a check of the person, and names no keys (SEC-1)', function (): void {
    $options = json_decode(($this->start)(), true);

    expect($options)->toMatchArray(['rpId' => 'localhost', 'userVerification' => 'required', 'timeout' => 300_000])
        ->and($options['allowCredentials'] ?? [])->toBe([])
        ->and(strlen((string) $options['challenge']))->toBe(43)
        ->and(DB::table('passkey_challenges')->sole()->challenge_hash)->toBe(hash('sha256', base64_decode(strtr((string) $options['challenge'], '-_', '+/'))))
        ->and(DB::table('security_log')->count())->toBe(0);
});

it('signs in, without asking who it is (example 31)', function (): void {
    $outcome = ($this->try)($this->passkey->answer(($this->start)(), counter: 3));
    $signIn = DB::table('sign_ins')->sole();
    $log = DB::table('security_log')->sole();

    expect($outcome->token)->toMatch('/^[0-9a-f]{64}$/')
        ->and([(int) $signIn->user_id, $signIn->method, $signIn->token_hash])->toBe([$this->anna->id, 'passkey', hash('sha256', (string) $outcome->token)])
        ->and([$log->action, $log->outcome, $log->subject_type, $log->subject_id])->toBe(['sign_in.with_passkey', 'accepted', 'user', (string) $this->anna->id])
        ->and($this->row->refresh()->last_used_at)->not->toBeNull()
        ->and(json_decode($this->row->credential, true)['counter'])->toBe(3);
});

it('refuses every other answer in the same way (example 32)', function (array $change, string $reason) use ($failed): void {
    expect(($this->try)($this->passkey->answer(($this->start)(), ...$change)))->toEqual($failed())
        ->and(($this->outcomes)())->toBe([$reason])
        ->and(DB::table('sign_ins')->count())->toBe(0);
})->with([
    'without a check of the person' => [['isVerified' => false], 'wrong_passkey'],
    'another website' => [['origin' => 'https://evil.example.com'], 'wrong_passkey'],
    'another port' => [['origin' => 'http://localhost:8080'], 'wrong_passkey'],
    'another RP ID' => [['website' => 'evil.example.com'], 'wrong_passkey'],
    'an answer for registering' => [['type' => 'webauthn.create'], 'wrong_passkey'],
    'changed after signing' => [['isTampered' => true], 'wrong_passkey'],
    'another user handle' => [['handle' => 'somebody else'], 'wrong_passkey'],
]);

it('refuses a counter that went back, which means a copied key (example 32)', function () use ($failed): void {
    $copied = new FakePasskey;
    $copied->belongsTo($this->bram, counter: 9);

    expect(($this->try)($copied->answer(($this->start)(), counter: 9)))->toEqual($failed())->and(($this->outcomes)())->toBe(['wrong_passkey']);
});

it('takes a challenge once, and only for five minutes (example 32)', function () use ($failed): void {
    $answer = $this->passkey->answer(($this->start)());
    expect(($this->try)($answer)->token)->not->toBeNull()->and(($this->try)($answer))->toEqual($failed());

    $late = $this->passkey->answer(($this->start)());
    $this->travel(5)->minutes();

    expect(($this->try)($late))->toEqual($failed())->and(($this->outcomes)())->toBe(['accepted', 'no_challenge', 'no_challenge']);
});

it('uses up a challenge with a wrong answer too', function () use ($failed): void {
    $options = ($this->start)();
    ($this->try)($this->passkey->answer($options, isTampered: true));

    expect(($this->try)($this->passkey->answer($options)))->toEqual($failed())->and(($this->outcomes)())->toBe(['wrong_passkey', 'no_challenge']);
});

it('keeps passkeys apart whose IDs differ in case only, on every database', function () use ($failed): void {
    $ids = [str_repeat('A', 40), str_repeat('a', 40)];
    [$upper, $lower] = array_map(fn (string $id): FakePasskey => new FakePasskey(Base64UrlSafe::decodeNoPadding($id)), $ids);
    $upper->belongsTo($this->anna);
    expect(($this->try)($lower->answer(($this->start)())))->toEqual($failed())->and(($this->outcomes)())->toBe(['unknown_passkey']);

    $lower->belongsTo($this->bram);
    ($this->try)($upper->answer(($this->start)()));
    ($this->try)($lower->answer(($this->start)()));
    expect(DB::table('sign_ins')->orderBy('id')->pluck('user_id')->map(fn (int|string $id): int => (int) $id)->all())->toBe([$this->anna->id, $this->bram->id]);
});

it('reports a key that was cut short, and no wrong signature', function () use ($failed): void {
    Exceptions::fake();
    ($this->try)($this->passkey->answer(($this->start)(), isTampered: true));
    $copied = new FakePasskey;
    $copied->belongsTo($this->bram, counter: 9);
    ($this->try)($copied->answer(($this->start)(), counter: 9));
    Exceptions::assertNothingReported();

    $key = json_decode($this->row->credential, true);
    $this->row->update(['credential' => json_encode([...$key, 'credentialPublicKey' => 'pQEC'])]);
    expect(($this->try)($this->passkey->answer(($this->start)())))->toEqual($failed());
    Exceptions::assertReportedCount(1);

    $this->row->update(['credential' => substr((string) json_encode($key), 0, 50)]);
    expect(($this->try)($this->passkey->answer(($this->start)())))->toEqual($failed());
    Exceptions::assertReportedCount(2);
});

it('refuses an unknown passkey, a blocked person and what is no answer', function () use ($failed): void {
    $unknown = new FakePasskey;
    expect(($this->try)($unknown->answer(($this->start)())))->toEqual($failed());

    $this->anna->forceFill(['blocked_at' => now()])->save();
    expect(($this->try)($this->passkey->answer(($this->start)())))->toEqual($failed())
        ->and(($this->try)('{"id":"a"}'))->toEqual($failed())
        ->and(($this->outcomes)())->toBe(['unknown_passkey', 'blocked', 'no_challenge']);
});

it('makes an IP address wait after 20 failures, apart from failed passwords', function (): void {
    foreach (range(1, 20) as $ignored) {
        $this->tryToSignIn('wrong', email: 'nobody@example.org');
    }

    expect($this->tryToSignIn()->failure)->toBe(SignInOutcome::TOO_MANY)
        ->and(($this->try)($this->passkey->answer(($this->start)()))->token)->not->toBeNull();

    foreach (range(1, 20) as $ignored) {
        ($this->try)('made up');
    }

    expect(($this->try)($this->passkey->answer(($this->start)())))->toEqual(new SignInOutcome(null, SignInOutcome::TOO_MANY, 900));
    app(Visitor::class)->arrive('192.0.2.2', 'Invented browser');
    expect(($this->try)($this->passkey->answer(($this->start)()))->token)->not->toBeNull();
});

it('has no passkeys on an address where browsers refuse them (example 36)', function (string $url, bool $isAllowed): void {
    config(['app.url' => $url]);
    expect(app(AppUrl::class)->allowsPasskeys())->toBe($isAllowed);

    $isAllowed
        ? expect(($this->start)())->toContain('challenge')
        : expect($this->refusal($this->start)->refusal)->toBe(StartPasskey::UNAVAILABLE);
})->with([
    ['https://books.example.org', true], ['http://localhost:8000', true], ['HTTPS://Books.Example.org/', true],
    ['http://books.example.org', false], ['https://192.0.2.1', false], ['http://127.0.0.1:8000', false], ['https://[2001:db8::1]', false], ['', false],
    ['https://192.0.2.1.', false], ['https://münchen.example', false], ['https://xn--mnchen-3ya.example', true],
]);

it('writes its origin as a browser does', function (string $url, string $origin): void {
    config(['app.url' => $url]);

    expect(app(AppUrl::class)->origin())->toBe($origin);
})->with([
    ['HTTPS://Books.Example.org/path', 'https://books.example.org'], ['https://books.example.org:443', 'https://books.example.org'],
    ['http://localhost:80', 'http://localhost'], ['http://localhost:443', 'http://localhost:443'], ['https://books.example.org:8443', 'https://books.example.org:8443'],
]);

it('has none of the routes of the package (example 36)', function (): void {
    expect(array_filter(Route::getRoutes()->getRoutes(), fn (Illuminate\Routing\Route $route): bool => str_starts_with($route->getActionName(), 'Laravel\\')))->toBe([]);
});

it('is for guests on the screen only', function (): void {
    $answer = $this->passkey->answer(($this->start)());
    $person = new Requester(RequesterKind::User, (string) $this->anna->id);
    $refusal = fn (string $action, array $input, Requester $who, EntryPoint $entryPoint): string => $this->refusal(fn () => $this->askOutside($who, $action, $input, $entryPoint))->refusal;

    foreach ([[StartPasskey::class, []], [SignInWithPasskey::class, ['answer' => $answer]]] as [$action, $input]) {
        expect($refusal($action, $input, $this->guest(), EntryPoint::Api))->toBe(Refused::FORBIDDEN)->and($refusal($action, $input, $person, EntryPoint::Screen))->toBe(Refused::FORBIDDEN);
    }
});

it('removes challenges that nobody answered', function (): void {
    ($this->start)();
    $this->travel(4)->minutes();
    ($this->start)();
    $this->travel(1)->minutes();
    $this->artisan('openbalans:clean-sign-ins')->assertSuccessful();

    expect(DB::table('passkey_challenges')->count())->toBe(1);
});
