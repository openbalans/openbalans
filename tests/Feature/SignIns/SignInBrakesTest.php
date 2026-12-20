<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\Models\User;
use Openbalans\Platform\SignIns\Brakes;
use Openbalans\Platform\SignIns\Limit;
use Openbalans\Platform\SignIns\Visitor;
use Tests\Support\SignIns\HasSignIns;

pest()->use(HasSignIns::class);

beforeEach(function (): void {
    $this->setUpSignIns();
    $this->ipFailures = fn (): array => json_decode((string) DB::table('sign_in_brakes')->where('id', 'like', 'ip:%')->sole()->failures, true);
    $this->reasons = fn (): array => $this->securityLog()->pluck('outcome')->all();
    $this->failures = fn (User $user): array => [(int) $this->stored($user)->password_failures, (int) $this->stored($user)->code_failures];
});

it('makes the sixth try wait, also with the right password and an empty cache (example 26)', function (): void {
    foreach (range(1, 5) as $ignored) {
        $this->tryToSignIn('wrong');
    }

    Cache::flush();
    $this->travel(59)->seconds();
    expect($this->tryToSignIn()->failure)->toBe(SignInOutcome::FAILED)->and(($this->reasons)())->toBe([...array_fill(0, 5, 'wrong_password'), 'user_waits']);

    $this->travel(1)->seconds();
    expect($this->tryToSignIn()->token)->not->toBeNull()
        ->and(($this->failures)($this->anna))->toBe([0, 0])->and($this->stored($this->anna)->password_wait_until)->toBeNull();
});

it('doubles the wait with every wrong password, to at most 15 minutes', function (int $failures, int $seconds): void {
    $this->giveMethod($this->anna, ['password_failures' => $failures - 1]);
    $this->tryToSignIn('wrong');
    $wait = $this->stored($this->anna)->password_wait_until;

    expect($wait === null ? 0 : (int) now()->diffInSeconds($wait))->toBe($seconds);
})->with([[4, 0], [5, 60], [6, 120], [7, 240], [8, 480], [9, 900], [10, 900], [400, 900]]);

it('does not count or lengthen while the user waits', function (): void {
    $this->giveMethod($this->anna, ['password_failures' => 5, 'password_wait_until' => now()->addMinute()]);
    $this->tryToSignIn('wrong');

    expect(($this->failures)($this->anna))->toBe([5, 0])->and(substr((string) $this->stored($this->anna)->password_wait_until, 0, 19))->toBe('2026-12-19 12:01:00');
});

it('starts counting wrong passwords again after a right one, and wrong codes only after signing in', function (): void {
    $this->giveMethod($this->anna, ['password_failures' => 4, 'code_failures' => 8]);
    $this->tryToSignIn(code: '000000');
    expect(($this->failures)($this->anna))->toBe([0, 9]);

    $this->tryToSignIn('wrong');
    expect(($this->failures)($this->anna))->toBe([1, 9]);

    $this->tryToSignIn();
    expect(($this->failures)($this->anna))->toBe([0, 0]);
});

it('closes the password for good after ten wrong codes', function (): void {
    foreach (range(1, 10) as $ignored) {
        $this->tryToSignIn(code: '000000');
    }

    $this->travel(2)->days();
    expect($this->tryToSignIn()->failure)->toBe(SignInOutcome::FAILED)
        ->and(($this->reasons)())->toBe([...array_fill(0, 10, 'wrong_code'), 'too_many_codes'])
        ->and(($this->failures)($this->anna))->toBe([0, 10]);
});

it('stops one IP address after 20 failures in 15 minutes, whoever they tried', function (): void {
    foreach (range(1, 20) as $number) {
        $this->travel(1)->seconds();
        $this->tryToSignIn(email: "nobody{$number}@example.org");
    }

    Cache::flush();
    $counter = $this->countHashChecks();
    expect($this->tryToSignIn())->toEqual(new SignInOutcome(null, SignInOutcome::TOO_MANY, 15 * 60 - 19))
        ->and($counter->checks)->toBe(0)->and($this->securityLog()->last()->outcome)->toBe('ip_waits')->and($this->securityLog()->last()->subject_type)->toBe('installation');

    $this->visit(ip: '192.0.2.2');
    expect($this->tryToSignIn()->token)->not->toBeNull();

    // The oldest failure no longer counts, so there is room for one more.
    $this->visit();
    $this->travel(15 * 60 - 19)->seconds();
    expect($this->tryToSignIn('wrong')->failure)->toBe(SignInOutcome::FAILED)->and($this->tryToSignIn())->toEqual(new SignInOutcome(null, SignInOutcome::TOO_MANY, 1));
});

it('does not count signing in as a failure of the IP address, nor forgets the failures for it', function (): void {
    $this->tryToSignIn('wrong');
    $this->tryToSignIn();

    expect(($this->ipFailures)())->toBe([now()->getTimestamp()]);
});

it('counts the addresses of one network together in IPv6 only', function (string $first, string $second, string $stored, int $rows): void {
    foreach ([$first, $second] as $ip) {
        $this->visit(ip: $ip);
        $this->tryToSignIn('wrong');
    }

    expect(DB::table('sign_in_brakes')->where('id', "ip:password:{$stored}")->exists())->toBeTrue()->and(DB::table('sign_in_brakes')->where('id', 'like', 'ip:%')->count())->toBe($rows);
})->with([
    'same /64' => ['2001:db8:1:2:3:4:5:6', '2001:DB8:1:2::1', '2001:db8:1:2::', 1],
    'other /64' => ['2001:db8::1', '2001:db8:0:1::1', '2001:db8::', 2],
    'IPv4' => ['192.0.2.1', '192.0.2.2', '192.0.2.1', 2],
    'IPv4 written as IPv6' => ['192.0.2.1', '::ffff:192.0.2.1', '192.0.2.1', 1],
]);

it('logs once per waiting period that an IP address waits, or a stranger could fill the log', function (): void {
    $try = function (): void {
        foreach (range(1, 3) as $ignored) {
            expect($this->tryToSignIn()->failure)->toBe(SignInOutcome::TOO_MANY);
            $this->travel(1)->seconds();
        }
    };

    foreach (range(1, 20) as $ignored) {
        $this->tryToSignIn('wrong', email: 'nobody@example.org');
    }

    $try();
    expect(($this->reasons)())->toBe([...array_fill(0, 20, 'unknown_email'), 'ip_waits']);

    $this->travel(15)->minutes();

    foreach (range(1, 20) as $ignored) {
        $this->tryToSignIn('wrong', email: 'nobody@example.org');
    }

    $try();
    expect(array_count_values(($this->reasons)()))->toBe(['unknown_email' => 40, 'ip_waits' => 2]);
});

it('counts each purpose apart, with its own limit and period', function (): void {
    $links = new Limit('links', 10, 3600);
    $brakes = app(Brakes::class);

    foreach (range(1, 10) as $ignored) {
        expect($brakes->secondsToWait($links, $brakes->lockIp($links)))->toBe(0);
        $brakes->countFailure($links, $brakes->lockIp($links));
    }

    expect($brakes->secondsToWait($links, $brakes->lockIp($links)))->toBe(3600)->and($this->tryToSignIn()->token)->not->toBeNull();
    $this->travel(3600 - 1)->seconds();
    $this->artisan('openbalans:clean-sign-ins')->assertSuccessful()->run();
    expect(DB::table('sign_in_brakes')->pluck('id')->all())->toBe(['ip:links:192.0.2.1']);

    $this->travel(1)->seconds();
    $this->artisan('openbalans:clean-sign-ins')->assertSuccessful()->run();
    expect(DB::table('sign_in_brakes')->count())->toBe(0);
});

it('keeps a brake for the whole period after the last failure', function (): void {
    $this->tryToSignIn('wrong');
    $this->travel(10)->minutes();
    $this->tryToSignIn('wrong');
    $this->travel(14)->minutes();
    $this->artisan('openbalans:clean-sign-ins')->assertSuccessful()->run();

    expect(($this->ipFailures)())->toHaveCount(2);
});

it('keeps no readable email address in the brakes', function (): void {
    $this->tryToSignIn(email: ' Nobody@Example.org ');
    $this->tryToSignIn(email: 'nobody@example.org');
    $ids = DB::table('sign_in_brakes')->where('id', 'like', 'email:%')->pluck('id');

    expect($ids->all())->toBe(['email:'.hash_hmac('sha256', 'nobody@example.org', (string) config('app.key'))]);
});

it('cleans up in portions', function (): void {
    foreach (range(1, 11) as $portion) {
        DB::table('sign_in_brakes')->insert(array_map(fn (int $i): array => ['id' => "ip:x:{$portion}-{$i}", 'failures' => '[]', 'expires_at' => '2026-01-01 00:00:00'], range(1, 100)));
    }

    DB::enableQueryLog();
    $this->artisan('openbalans:clean-sign-ins')->assertSuccessful()->run();
    DB::disableQueryLog();
    $deletes = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query): bool => str_starts_with($query, 'delete') && str_contains($query, 'sign_in_brakes'));

    expect(DB::table('sign_in_brakes')->count())->toBe(0)->and($deletes)->toHaveCount(2)->and($deletes->every(fn (string $query): bool => str_contains($query, 'expires_at')))->toBeTrue();
});

it('counts visitors without a known address together', function (?string $ip): void {
    app(Visitor::class)->arrive($ip, null);
    $this->tryToSignIn('wrong');

    expect(DB::table('sign_in_brakes')->where('id', 'like', 'ip:%')->value('id'))->toBe('ip:password:unknown');
})->with([null, 'not an address']);

it('forgets addresses and sign-ins that ended, every day', function (): void {
    $this->tryToSignIn('wrong');
    $this->tryToSignIn();
    $clean = fn (): array => [$this->artisan('openbalans:clean-sign-ins')->assertSuccessful()->run(), DB::table('sign_in_brakes')->count(), DB::table('sign_ins')->count()];

    $this->travel(15 * 60 - 1)->seconds();
    expect($clean())->toBe([0, 2, 1]);
    $this->travel(1)->seconds();
    expect($clean())->toBe([0, 0, 1]);
    $this->travelTo('2026-12-20 00:00:00 UTC');
    expect($clean())->toBe([0, 0, 0]);

    $events = array_filter(app(Schedule::class)->events(), fn (Event $event): bool => str_contains((string) $event->command, 'openbalans:clean-sign-ins'));
    expect(array_column($events, 'expression'))->toBe(['0 0 * * *']);
});
