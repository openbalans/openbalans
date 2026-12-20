<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Account\AccountRefusal;
use Openbalans\Platform\Actions\Account\ChangePassword;
use Openbalans\Platform\Actions\Account\RemovePasskey;
use Openbalans\Platform\Actions\Account\RemovePassword;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\Models\SecurityEvent;
use Openbalans\Platform\Models\SignIn;
use Openbalans\Platform\SignIns\SignIns;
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
    $this->passkey = new FakePasskey()->belongsTo($this->anna);
    $this->open = fn (): SignIn => SignIn::query()->where('token_hash', hash('sha256', app(SignIns::class)->open($this->anna->id, 'passkey')))->sole();
    $this->signIn = ($this->open)();

    // Does the first, and starts the second in another process right before the first one commits. Returns the answer of the second.
    $this->race = function (array $first, array $second, SignIn $signInOfSecond): string {
        $process = new Process(
            [PHP_BINARY, base_path('tests/Support/Members/run-action.php'), $second[0], '0', (string) $this->anna->id, json_encode($second[1])],
            env: [...$this->databaseOfProcess, 'VISITOR_IP' => '192.0.2.2', 'VISITOR_SIGN_IN' => (string) $signInOfSecond->id, 'APP_URL' => 'http://localhost'], timeout: 20,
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
        app(Visitor::class)->arrive('192.0.2.1', null, $this->signIn);
        $outcome = app(Entrance::class)->enterInstallation(EntryPoint::Screen, app(Visitor::class)->requester(), fn (): SignInOutcome => app(Runner::class)->run(...$first));
        $process->wait();
        expect($hasWaited)->toBeTrue('The second did not wait: '.$process->getOutput())->and($outcome->token)->not->toBeNull();

        return $process->getOutput().$process->getErrorOutput();
    };
});

it('keeps one passkey when the last two are removed at the same time (SEC-1)', function (): void {
    $other = new FakePasskey()->belongsTo($this->anna);

    expect(($this->race)([RemovePasskey::class, ['passkey' => $this->passkey->id]], [RemovePasskey::class, ['passkey' => $other->id]], $this->signIn))->toBe("waiting\n".AccountRefusal::LAST_METHOD)
        ->and(DB::table('passkeys')->pluck('id')->map(fn (mixed $number): int => (int) $number)->all())->toBe([$other->id]);
});

it('keeps the passkey or the password when both are removed at the same time (SEC-1)', function (bool $isPasskeyFirst): void {
    $this->giveMethod($this->anna);
    $removals = [[RemovePasskey::class, ['passkey' => $this->passkey->id]], [RemovePassword::class, []]];

    expect(($this->race)(...[...$isPasskeyFirst ? $removals : array_reverse($removals), $this->signIn]))->toBe("waiting\n".AccountRefusal::LAST_METHOD)
        ->and(DB::table('passkeys')->count())->toBe($isPasskeyFirst ? 0 : 1)->and(DB::table('users')->value('password') !== null)->toBe($isPasskeyFirst);
})->with(['passkey first' => [true], 'password first' => [false]]);

it('does nothing for a sign-in that another one ended at the same time', function (): void {
    $this->giveMethod($this->anna);
    $first = [ChangePassword::class, ['password' => 'the first invented horse']];
    $second = [ChangePassword::class, ['password' => 'the second invented horse']];

    expect(($this->race)($first, $second, ($this->open)()))->toBe("waiting\n".Refused::NOT_FOUND)
        ->and(password_verify('the first invented horse', (string) DB::table('users')->value('password')))->toBeTrue();
});
