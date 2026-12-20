<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\Actions\SignIns\SignInWithPasskey;
use Openbalans\Platform\Actions\SignIns\SignInWithPassword;
use Openbalans\Platform\Models\SecurityEvent;
use Openbalans\Platform\SignIns\PasskeyRoute;
use Openbalans\Platform\SignIns\RecoveryCodes;
use Openbalans\Platform\SignIns\Visitor;
use Symfony\Component\Process\Process;
use Tests\Support\Members\CommitsChanges;
use Tests\Support\Members\MakesMembers;
use Tests\Support\SignIns\FakePasskey;
use Tests\Support\SignIns\MakesSignInMethods;

pest()->use(CommitsChanges::class, MakesMembers::class, MakesSignInMethods::class);

beforeEach(function (): void {
    $this->useCheapHashes();
    config(['app.url' => 'http://localhost']);
    $this->anna = $this->person('Anna');
    $this->giveMethod($this->anna);

    // Signs in, and starts the second try in another process right before the first one commits. Returns both answers.
    $this->race = function (array $first, array $second, string $ip, string $action = SignInWithPassword::class): array {
        $complete = fn (array $input): array => $action !== SignInWithPassword::class ? $input : ['email' => 'anna@example.org', 'password' => self::PASSWORD, 'code' => $this->code(), ...$input];
        $process = new Process(
            [PHP_BINARY, base_path('tests/Support/Members/run-action.php'), $action, '0', 'guest', json_encode($complete($second))],
            env: [...$this->databaseOfProcess, 'VISITOR_IP' => $ip, 'APP_URL' => 'http://localhost'], timeout: 20,
        );
        $hasWaited = false;
        SecurityEvent::creating(function () use ($process, &$hasWaited): void {
            $process->start();
            $process->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'waiting'));

            // Only to catch a lock that does not hold; a lock that works always passes.
            for ($i = 0; $i < 30 && $process->isRunning(); $i++) {
                usleep(10_000);
            }

            $hasWaited = $process->isRunning();
        });
        app(Visitor::class)->arrive('192.0.2.1', null);
        $outcome = app(Entrance::class)->enterInstallation(EntryPoint::Screen, app(Visitor::class)->requester(), fn (): SignInOutcome => app(Runner::class)->run($action, $complete($first)));
        $process->wait();
        expect($hasWaited)->toBeTrue('The second did not wait: '.$process->getOutput());

        return [$outcome->failure, $process->getOutput().$process->getErrorOutput()];
    };
    $this->reasons = fn (): array => DB::table('security_log')->orderBy('id')->pluck('outcome')->all();
});

// Another IP address has another brake, so then only the lock on the email address is left.
$addresses = ['same IP address' => ['192.0.2.1'], 'other IP address' => ['192.0.2.2']];

it('takes a code once, also in two connections at the same time (example 24)', function (string $ip): void {
    // The window must not end between the two.
    if (time() % 30 > 25) {
        sleep(30 - time() % 30);
    }

    expect(($this->race)([], [], $ip))->toBe([null, "waiting\n".SignInOutcome::FAILED])
        ->and(($this->reasons)())->toBe(['accepted', 'wrong_code'])->and(DB::table('sign_ins')->count())->toBe(1);
})->with($addresses);

it('takes a recovery code once, also in two connections at the same time (example 25)', function (string $ip): void {
    $input = ['code' => app(RecoveryCodes::class)->renew($this->anna->id)[0]];

    expect(($this->race)($input, $input, $ip))->toBe([null, "waiting\n".SignInOutcome::FAILED])
        ->and(($this->reasons)())->toBe(['accepted', 'wrong_code'])->and(DB::table('recovery_codes')->whereNotNull('used_at')->count())->toBe(1);
})->with($addresses);

it('takes a passkey challenge once, also in two connections at the same time (example 32)', function (string $ip): void {
    $passkey = new FakePasskey;
    $passkey->belongsTo($this->anna);
    $input = ['answer' => $passkey->answer(app(PasskeyRoute::class)->ask())];

    expect(($this->race)($input, $input, $ip, SignInWithPasskey::class))->toBe([null, "waiting\n".SignInOutcome::FAILED])
        ->and(($this->reasons)())->toBe(['accepted', 'no_challenge'])->and(DB::table('sign_ins')->count())->toBe(1);
})->with($addresses);

it('does not let two wrong passwords at the same time pass the limit of a user', function (string $ip): void {
    $this->giveMethod($this->anna, ['password_failures' => 4]);

    expect(($this->race)(['password' => 'wrong'], ['password' => 'wrong'], $ip))->toBe([SignInOutcome::FAILED, "waiting\n".SignInOutcome::FAILED])
        ->and(($this->reasons)())->toBe(['wrong_password', 'user_waits'])->and((int) DB::table('users')->value('password_failures'))->toBe(5);
})->with($addresses);

it('makes tries for one email address wait for each other, whether somebody has it or not', function (string $email): void {
    expect(($this->race)(['email' => $email, 'password' => 'wrong'], ['email' => $email, 'password' => 'wrong'], '192.0.2.2'))->toBe([SignInOutcome::FAILED, "waiting\n".SignInOutcome::FAILED]);
})->with(['known' => ['anna@example.org'], 'unknown' => ['nobody@example.org']]);

it('does not let two tries at the same time pass the limit of an IP address', function (): void {
    DB::table('sign_in_brakes')->insert(['id' => 'ip:password:192.0.2.1', 'failures' => json_encode(array_fill(0, 19, time())), 'expires_at' => now()->addHour()]);

    expect(($this->race)(['email' => 'nobody@example.org'], ['email' => 'nobody2@example.org'], '192.0.2.1'))->toBe([SignInOutcome::FAILED, "waiting\n".SignInOutcome::TOO_MANY])
        ->and(($this->reasons)())->toBe(['unknown_email', 'ip_waits']);
});

it('counts two first failures of an IP address at the same time', function (): void {
    expect(($this->race)(['email' => 'nobody@example.org'], ['email' => 'nobody2@example.org'], '192.0.2.1'))->toBe([SignInOutcome::FAILED, "waiting\n".SignInOutcome::FAILED])
        ->and(json_decode((string) DB::table('sign_in_brakes')->where('id', 'ip:password:192.0.2.1')->sole()->failures, true))->toHaveCount(2);
});
