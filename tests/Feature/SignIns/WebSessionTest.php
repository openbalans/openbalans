<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\SignIns\ConfirmSignIn;
use Openbalans\Platform\Actions\SignIns\SignInWithPassword;
use Openbalans\Platform\Actions\SignIns\SignOut;
use Openbalans\Platform\Http\SignInSession;
use Openbalans\Platform\SignIns\Visitor;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\Support\SignIns\HasSignIns;

use function Pest\Laravel\get;

pest()->use(HasSignIns::class);

// Stands in for the screens, which wait for a design.
beforeEach(function (): void {
    $this->setUpSignIns();
    config(['session.driver' => 'database']);
    $run = fn (string $action, array $input): mixed => app(Entrance::class)->enterInstallation(EntryPoint::Screen, app(Visitor::class)->requester(), fn (): mixed => app(Runner::class)->run($action, $input));
    Route::middleware('web')->group(function () use ($run): void {
        Route::get('/fixture/who', fn (): string => app(Visitor::class)->requester().' from '.app(Visitor::class)->ip().' with '.app(Visitor::class)->device());
        Route::post('/fixture/sign-in', fn (Request $request) => app(SignInSession::class)->start($run(SignInWithPassword::class, $request->only(['email', 'password', 'code']))));
        Route::post('/fixture/confirm', fn (Request $request) => app(SignInSession::class)->start($run(ConfirmSignIn::class, $request->only(['password', 'code']))));
        Route::post('/fixture/sign-out', function () use ($run): void {
            $run(SignOut::class, []);
            app(SignInSession::class)->end();
        });
    });

    $this->sessionId = fn (TestResponse $response): string => $response->getCookie(config('session.cookie'))->getValue();
    $this->who = fn (string $session): string => explode(' ', (string) $this->browse($session)->get('https://localhost/fixture/who')->assertOk()->getContent())[0];
    $this->signInAs = fn (?string $session = null, array $input = []): string => ($this->sessionId)($this->browse($session)
        ->post('https://localhost/fixture/sign-in', ['email' => 'anna@example.org', 'password' => self::PASSWORD, 'code' => $this->code(), ...$input])->assertOk());
});

it('knows a guest, with the address and device', function (): void {
    expect(get('/fixture/who', ['User-Agent' => "Browser\u{202E}\n".str_repeat('é', 300)])->getContent())->toBe('guest:guest from 127.0.0.1 with Browser  '.str_repeat('é', 246));
});

it('gives the session a new number after signing in, and the old one is worth nothing (ASVS 7.2.4)', function (): void {
    $before = ($this->sessionId)(get('/fixture/who'));
    $after = ($this->signInAs)($before);

    expect($after)->not->toBe($before)->and(DB::table('sessions')->where('id', $before)->exists())->toBeFalse()->and(($this->who)($after))->toBe("user:{$this->anna->id}")->and(($this->who)($before))->toBe('guest:guest');
});

it('gives the session a new number after confirming too', function (): void {
    $before = ($this->signInAs)();
    $this->travel(30)->seconds();
    $after = ($this->sessionId)($this->browse($before)->post('/fixture/confirm', ['password' => self::PASSWORD, 'code' => $this->code()])->assertOk());

    expect($after)->not->toBe($before)->and(($this->who)($after))->toBe("user:{$this->anna->id}")->and(($this->who)($before))->toBe('guest:guest');
});

it('signs nobody in after a wrong password', function (): void {
    expect(($this->who)(($this->signInAs)(input: ['password' => 'wrong'])))->toBe('guest:guest');
});

it('keeps the spaces around a password on the way in (example 21)', function (): void {
    $this->giveMethod($this->anna, ['password' => Hash::make('  invented horses  ')]);

    expect(($this->who)(($this->signInAs)(input: ['password' => '  invented horses  '])))->toBe("user:{$this->anna->id}");
});

it('ends after an hour of silence or twelve hours in total (example 27)', function (): void {
    $session = ($this->signInAs)();
    $anna = "user:{$this->anna->id}";

    $this->travel(59)->minutes();
    expect(($this->who)($session))->toBe($anna);
    $this->travel(60)->minutes();
    expect(($this->who)($session))->toBe('guest:guest');

    $session = ($this->signInAs)();

    foreach (range(1, 14) as $ignored) {
        $this->travel(51)->minutes();
        expect(($this->who)($session))->toBe($anna);
    }

    $this->travel(6)->minutes();
    expect(($this->who)($session))->toBe('guest:guest');
});

it('ends at once when the person is blocked or the sign-in is revoked (example 27)', function (Closure $end): void {
    $session = ($this->signInAs)();
    $other = ($this->signInAs)(input: ['email' => 'bram@example.org']);
    expect(($this->who)($session))->toBe("user:{$this->anna->id}");
    $end->call($this);

    expect(($this->who)($session))->toBe('guest:guest')->and(($this->who)($other))->toBe("user:{$this->bram->id}");
})->with([
    'blocked' => [fn () => $this->anna->forceFill(['blocked_at' => now()])->save()],
    'revoked' => [fn () => DB::table('sign_ins')->where('user_id', $this->anna->id)->update(['revoked_at' => now()])],
]);

it('signs out', function (): void {
    $before = ($this->signInAs)();
    $after = ($this->sessionId)($this->browse($before)->post('/fixture/sign-out')->assertOk());

    expect($after)->not->toBe($before)->and(($this->who)($before))->toBe('guest:guest')->and(($this->who)($after))->toBe('guest:guest');
});

it('stores nothing in the session table that works as a sign-in (example 19)', function (): void {
    $session = ($this->signInAs)();
    $this->browse($session)->get('/fixture/who');
    $token = app(SignInSession::class)->token();

    expect($token)->toMatch('/^[0-9a-f]{64}$/')
        ->and(base64_decode((string) DB::table('sessions')->where('id', $session)->value('payload')))->not->toBe('')->not->toContain((string) $token);
});

it('sends only cookies that scripts and other sites cannot use', function (): void {
    $cookies = get('https://localhost/fixture/who')->headers->getCookies();

    expect($cookies)->not->toBe([]);

    foreach ($cookies as $cookie) {
        expect([$cookie->isHttpOnly(), $cookie->isSecure(), $cookie->getSameSite()])->toBe([true, true, Cookie::SAMESITE_LAX], $cookie->getName());
    }
});

it('refuses to work without HTTPS in production, except on the own computer', function (string $environment, string $appUrl, string $url, int $status): void {
    app()->detectEnvironment(fn (): string => $environment);
    config(['app.url' => $appUrl]);

    $response = get("{$url}/fixture/who")->assertStatus($status);
    expect($response->headers->getCookies() === [])->toBe($status === 403);
})->with([
    ['production', 'https://books.example.org', 'https://books.example.org', 200], ['production', 'https://books.example.org', 'http://books.example.org', 403],
    'host name that is made up' => ['production', 'https://books.example.org', 'http://localhost', 403],
    ['production', 'http://localhost:8000', 'http://localhost:8000', 200], ['production', 'http://127.0.0.1', 'http://127.0.0.1', 200], ['production', 'http://[::1]', 'http://[::1]', 200],
    ['production', 'http://localhost', 'http://192.0.2.1', 403], ['production', 'http://localhost', 'http://localhost.example.org', 403], ['local', 'https://books.example.org', 'http://books.example.org', 200],
]);

it('believes only the proxies of TRUSTED_PROXIES about the address and HTTPS', function (?string $trusted, string $ip, int $status): void {
    app()->detectEnvironment(fn (): string => 'production');
    config(['trustedproxy.proxies' => $trusted, 'app.url' => 'https://books.example.org']);

    $response = get('http://books.example.org/fixture/who', ['X-Forwarded-For' => '192.0.2.7', 'X-Forwarded-Proto' => 'https'])->assertStatus($status);
    expect($status === 200 ? $response->getContent() : 'guest:guest from 127.0.0.1')->toContain("from {$ip}");
})->with([[null, '127.0.0.1', 403], ['127.0.0.1', '192.0.2.7', 200], ['192.0.2.8', '127.0.0.1', 403]]);

it('does not believe a proxy about the host name', function (): void {
    config(['trustedproxy.proxies' => '*']);
    Route::get('/fixture/url', fn (Request $request): string => $request->url());

    expect(get('http://books.example.org/fixture/url', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'evil.example.com', 'X-Forwarded-Prefix' => '/evil'])->getContent())
        ->toBe('https://books.example.org/fixture/url');
});

it('binds the cookie to exactly this host when it has HTTPS (ASVS 3.3.1)', function (string $url, array $expected): void {
    $before = $_SERVER;
    $_SERVER = [...$before, 'APP_NAME' => 'Openbalans', 'APP_URL' => $url, 'SESSION_DOMAIN' => 'example.org', 'SESSION_PATH' => '/books', 'SESSION_ENCRYPT' => 'false'];
    $config = require config_path('session.php');
    $_SERVER = $before;

    expect([$config['cookie'], $config['secure'], $config['path'], $config['domain'], $config['encrypt']])->toBe([...$expected, '/', null, true]);
})->with([
    ['https://books.example.org', ['__Host-openbalans-session', true]], ['HTTPS://books.example.org', ['__Host-openbalans-session', true]],
    ['http://localhost:8000', ['openbalans-session', null]],
]);

it('gives a new CSRF token when the sign-in ended', function (): void {
    Route::middleware('web')->get('/fixture/token', fn (): string => csrf_token());
    $session = ($this->signInAs)();
    $token = fn (): string => (string) $this->browse($session)->get('https://localhost/fixture/token')->assertOk()->getContent();
    $before = $token();
    DB::table('sign_ins')->update(['revoked_at' => now()]);

    expect($before)->toHaveLength(40)->and($token())->toHaveLength(40)->not->toBe($before);
});

it('writes when it last saw somebody at most once a minute', function (): void {
    $session = ($this->signInAs)();
    $seen = function (int $seconds) use ($session): string {
        $this->travel($seconds)->seconds();
        ($this->who)($session);

        return substr((string) DB::table('sign_ins')->value('last_seen_at'), 11, 8);
    };

    expect([$seen(60), $seen(1), $seen(60)])->toBe(['12:00:00', '12:01:01', '12:01:01']);
});

it('does not give the visitor to a job (QUE-2)', function (string $connection, bool $isAfterCommit): void {
    $signIn = $this->signedIn($this->anna);
    $visitor = fn (): array => [app(Visitor::class)->ip(), app(Visitor::class)->device(), app(Visitor::class)->signIn()];
    $seen = null;
    Event::listen(JobProcessing::class, function () use (&$seen, $visitor): void {
        $seen = $visitor();
    });
    DB::transaction(function () use ($connection, $isAfterCommit): void {
        $job = dispatch(static fn (): null => null)->onConnection($connection);
        $isAfterCommit ? $job->afterCommit() : $job->beforeCommit();
    });

    if ($connection === 'database') {
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->run();
    }

    expect($seen)->toBe([null, null, null])->and($visitor())->toBe(['192.0.2.1', 'Invented browser', $signIn->id]);
})->with([['sync', false], ['sync', true], ['database', false]]);
