<?php

declare(strict_types=1);

use Illuminate\Encryption\Encrypter;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\Actions\SignIns\SignInWithPassword;
use Openbalans\Platform\SignIns\Visitor;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\SignIns\HasSignIns;

pest()->use(HasSignIns::class);

beforeEach(fn () => $this->setUpSignIns());

$failed = fn (): SignInOutcome => new SignInOutcome(null, SignInOutcome::FAILED, null);

it('behaves the same through every entry point (ARC-2)', function () use ($failed): void {
    $input = ['email' => 'anna@example.org', 'password' => self::PASSWORD, 'code' => $this->code()];

    // A job has no visitor, so it gets one here to compare the rest.
    Event::listen(JobProcessing::class, fn () => $this->visit());
    SameEverywhere::prove(SignInWithPassword::class, $input, new SignInOutcome('', null, null), generated: ['token']);
    SameEverywhere::prove(SignInWithPassword::class, [...$input, 'password' => 'wrong'], $failed());
});

it('signs a person in with a password and a code', function (): void {
    $outcome = $this->tryToSignIn(email: ' ANNA@example.org ');
    $row = DB::table('sign_ins')->sole();
    $log = $this->securityLog()->sole();

    expect($outcome)->toEqual(new SignInOutcome($outcome->token, null, null))->and($outcome->token)->toMatch('/^[0-9a-f]{64}$/')
        ->and([(int) $row->user_id, $row->token_hash, $row->method, $row->ip, $row->device, $row->revoked_at])
        ->toBe([$this->anna->id, hash('sha256', (string) $outcome->token), 'password', '192.0.2.1', 'Invented browser', null])
        ->and([substr((string) $row->confirmed_at, 0, 19), substr((string) $row->expires_at, 0, 19)])->toBe(['2026-12-19 12:00:00', '2026-12-20 00:00:00'])
        ->and([$log->kind, $log->action, $log->result, $log->outcome, $log->requester, $log->subject_type, $log->subject_id, $log->ip, $log->device, $log->changes, substr((string) $log->delete_after, 0, 19)])
        ->toBe(['sign_in', 'sign_in.with_password', 'succeeded', 'accepted', 'guest:guest', 'user', (string) $this->anna->id, '192.0.2.1', 'Invented browser', null, '2027-12-19 12:00:00']);
});

it('tells nobody why it failed, with the same fields and the same work, and logs the reason (example 23)', function (Closure $arrange, array $input, string $reason) use ($failed): void {
    $arrange->call($this);
    $counter = $this->countHashChecks();
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });
    $outcome = $this->tryToSignIn(...$input);
    $work = $queries;
    $log = $this->securityLog()->last();

    // What somebody with a wrong password costs.
    $queries = [];
    $this->visit(ip: '192.0.2.2');
    $this->tryToSignIn('wrong', email: 'bram@example.org');

    expect($outcome)->toEqual($failed())->and($counter->checks)->toBe(2)->and($work)->toBe($queries)
        ->and([$log->result, $log->refusal, $log->outcome])->toBe(['succeeded', null, $reason])
        ->and(DB::table('sign_ins')->count())->toBe(0);
})->with([
    'unknown email address' => [fn (): null => null, ['email' => 'nobody@example.org'], 'unknown_email'],
    'no email address' => [fn (): null => null, ['email' => 'my secret in the wrong field'], 'unknown_email'],
    'wrong password' => [fn (): null => null, ['password' => 'wrong'], 'wrong_password'],
    'wrong code' => [fn (): null => null, ['code' => '000000'], 'wrong_code'],
    'blocked' => [fn () => $this->giveMethod($this->anna, ['blocked_at' => now()]), [], 'blocked'],
    'no password' => [fn () => $this->giveMethod($this->anna, ['password' => null]), [], 'no_method'],
    'no app' => [fn () => $this->giveMethod($this->anna, ['totp_secret' => null]), [], 'no_method'],
    'app never confirmed' => [fn () => $this->giveMethod($this->anna, ['totp_confirmed_at' => null]), [], 'no_method'],
    'waiting' => [fn () => $this->giveMethod($this->anna, ['password_failures' => 5, 'password_wait_until' => now()->addMinute()]), [], 'user_waits'],
    'app secret that is damaged' => [fn () => DB::table('users')->where('id', $this->anna->id)->update(['totp_secret' => 'damaged']), [], 'no_method'],
    'app secret that is no secret' => [fn () => $this->giveMethod($this->anna, ['totp_secret' => 'JBSWY3DP']), [], 'no_method'],
    'too many codes' => [fn () => $this->giveMethod($this->anna, ['code_failures' => 10]), [], 'too_many_codes'],
]);

it('keeps an unknown email address out of the log, and names the installation instead', function (): void {
    $this->tryToSignIn(email: 'nobody@example.org');
    $row = $this->securityLog()->sole();

    expect([$row->subject_type, $row->subject_id, $row->ip])->toBe(['installation', '1', '192.0.2.1'])->and(json_encode($row))->not->toContain('nobody');
});

it('only takes a password with exactly the same spaces (example 21)', function (): void {
    $this->giveMethod($this->anna, ['password' => Hash::make('  invented horses  ')]);

    expect($this->tryToSignIn('invented horses')->failure)->toBe(SignInOutcome::FAILED)
        ->and($this->tryToSignIn('  invented horses  ')->token)->not->toBeNull();
});

it('takes every code once, and no code before it after that (example 24)', function (): void {
    expect($this->tryToSignIn()->token)->not->toBeNull()
        ->and($this->tryToSignIn()->failure)->toBe(SignInOutcome::FAILED)
        ->and($this->tryToSignIn(code: $this->code(-1))->failure)->toBe(SignInOutcome::FAILED)
        ->and($this->securityLog()->pluck('outcome')->all())->toBe(['accepted', 'wrong_code', 'wrong_code']);

    $this->travel(30)->seconds();
    expect($this->tryToSignIn()->token)->not->toBeNull();
});

it('renews the hash when the cost changed, and only after signing in', function (): void {
    $old = $this->stored($this->anna)->password;
    config(['hashing.argon.time' => 2]);
    Hash::forgetDrivers();
    $this->tryToSignIn(code: '000000');
    expect($this->stored($this->anna)->password)->toBe($old);

    $this->tryToSignIn();
    expect($this->stored($this->anna)->password)->toStartWith('$argon2id$v=19$m=8,t=2,p=1$')
        ->and(Hash::check(self::PASSWORD, $this->stored($this->anna)->password))->toBeTrue();
});

it('reports an app secret that cannot be read, without its value (SEC-12)', function (): void {
    Exceptions::fake();
    DB::table('users')->where('id', $this->anna->id)->update(['totp_secret' => 'damaged']);
    $this->tryToSignIn();

    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === "The app secret of user {$this->anna->id} cannot be read. Is its key in APP_PREVIOUS_KEYS?" && ! $exception->getPrevious() instanceof Throwable);
});

it('encrypts the app secret with the new APP_KEY at the next sign-in (SEC-7)', function (): void {
    $old = new Encrypter(random_bytes(32), config('app.cipher'));
    DB::table('users')->where('id', $this->anna->id)->update(['totp_secret' => $old->encryptString(self::SECRET)]);
    Crypt::previousKeys([$old->getKey()]);

    $this->tryToSignIn('wrong');
    expect($old->decryptString($this->stored($this->anna)->totp_secret))->toBe(self::SECRET);

    expect($this->tryToSignIn()->token)->not->toBeNull();
    Crypt::previousKeys([]);
    expect(Crypt::decryptString($this->stored($this->anna)->totp_secret))->toBe(self::SECRET);
});

it('does not log invalid input of a guest, or a stranger could fill the log', function (array $input): void {
    expect($this->refusal(fn () => $this->askOutside($this->guest(), SignInWithPassword::class, $input))->refusal)->toBe(Refused::INVALID_INPUT)
        ->and($this->securityLog())->toHaveCount(0);
})->with([[[]], [['email' => 'anna@example.org', 'password' => str_repeat('a', 129), 'code' => '000000']]]);

it('signs in and counts with any name of a device', function (string $device): void {
    app(Visitor::class)->arrive('192.0.2.1', $device);
    expect($this->tryToSignIn('wrong')->failure)->toBe(SignInOutcome::FAILED)->and((int) $this->stored($this->anna)->password_failures)->toBe(1)
        ->and($this->tryToSignIn()->token)->not->toBeNull()
        ->and($this->securityLog()->pluck('device')->unique()->all())->toBe([app(Visitor::class)->device()])
        ->and(mb_check_encoding((string) app(Visitor::class)->device(), 'UTF-8'))->toBeTrue()
        ->and(strlen(mb_convert_encoding((string) app(Visitor::class)->device(), 'UTF-16LE')))->toBeGreaterThan(506)->toBeLessThanOrEqual(510);
})->with(['emoji' => [str_repeat('😀', 300)], 'emoji after a letter' => ['a'.str_repeat('😀', 300)], 'not UTF-8' => [str_repeat("\xff", 300)]]);

it('is for guests on the screen only', function (): void {
    $input = ['email' => 'anna@example.org', 'password' => self::PASSWORD, 'code' => $this->code()];
    $refusal = fn (Requester $who, EntryPoint $entryPoint): string => $this->refusal(fn () => $this->askOutside($who, SignInWithPassword::class, $input, $entryPoint))->refusal;
    $person = new Requester(RequesterKind::User, (string) $this->anna->id);

    expect($refusal($this->guest(), EntryPoint::Api))->toBe(Refused::FORBIDDEN)
        ->and($refusal($person, EntryPoint::Screen))->toBe(Refused::FORBIDDEN)
        ->and($refusal($this->command(), EntryPoint::Command))->toBe(Refused::FORBIDDEN)
        ->and($refusal(new Requester(RequesterKind::Ai, 'assistant', $person), EntryPoint::Mcp))->toBe(Refused::FORBIDDEN)
        ->and(DB::table('sign_ins')->count())->toBe(0);
});
