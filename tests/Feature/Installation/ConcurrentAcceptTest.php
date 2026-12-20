<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Invitations\AcceptAsNew;
use Openbalans\Platform\Actions\Invitations\AcceptedAsNew;
use Openbalans\Platform\Actions\Invitations\LinkFailure;
use Openbalans\Platform\Actions\Users\Recover;
use Openbalans\Platform\Actions\Users\Recovered;
use Openbalans\Platform\Models\GrantedRight;
use Openbalans\Platform\Models\SecurityEvent;
use Openbalans\Platform\SignIns\NewMethods;
use Openbalans\Platform\SignIns\SetupFor;
use Openbalans\Platform\SignIns\Visitor;
use Symfony\Component\Process\Process;
use Tests\Support\Members\CommitsChanges;
use Tests\Support\Members\MakesMembers;
use Tests\Support\SignIns\MakesSignInMethods;

pest()->use(CommitsChanges::class, MakesMembers::class, MakesSignInMethods::class);

beforeEach(function (): void {
    $this->useCheapHashes();
    $this->eva = $this->person('Eva');

    $this->invite = function (string $purpose, ?string $email): string {
        $token = bin2hex(random_bytes(32));
        DB::table('invitations')->insert([
            'purpose' => $purpose, 'email' => $email, 'installation_rights' => '["manage_installation"]', 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHour(),
            'invited_by' => $purpose === 'install' ? null : $this->eva->id,
        ]);

        return $token;
    };
    $this->input = function (string $token, string $email): array {
        $app = app(NewMethods::class)->startApp(SetupFor::link($token), 'Frits', $email, self::PASSWORD);

        return ['token' => $token, 'name' => 'Frits', 'email' => $email, 'password' => self::PASSWORD, 'appSecret' => $app->sealedSecret, 'code' => $this->code(secret: $app->secret)];
    };

    // Accepts, and starts the second in another process right before the first one commits. Returns both answers.
    $this->race = function (array $first, array $second, string $ip, string $action = AcceptAsNew::class): array {
        $process = new Process(
            [PHP_BINARY, base_path('tests/Support/Members/run-action.php'), $action, '0', 'guest', json_encode($second)],
            env: [...$this->databaseOfProcess, 'VISITOR_IP' => $ip], timeout: 20,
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
        $outcome = app(Entrance::class)->enterInstallation(EntryPoint::Screen, app(Visitor::class)->requester(), fn (): AcceptedAsNew|Recovered => app(Runner::class)->run($action, $first));
        $process->wait();
        expect($hasWaited)->toBeTrue('The second did not wait: '.$process->getOutput());

        return [$outcome->failure?->code, $process->getOutput().$process->getErrorOutput()];
    };
});

$addresses = ['same IP address' => ['192.0.2.1'], 'other IP address' => ['192.0.2.2']];

it('makes one account when a link is accepted twice at the same time', function (string $ip): void {
    GrantedRight::query()->create(['user_id' => $this->eva->id, 'right' => InstallationRight::ManageInstallation]);
    $input = ($this->input)(($this->invite)('user', 'frits@example.org'), 'frits@example.org');

    expect(($this->race)($input, $input, $ip))->toBe([null, "waiting\n".LinkFailure::INVALID_LINK])
        ->and(DB::table('users')->count())->toBe(2)->and(DB::table('recovery_codes')->count())->toBe(10)->and(DB::table('sign_ins')->count())->toBe(1);
})->with($addresses);

it('uses a recovery link once when it is used twice at the same time', function (string $ip): void {
    $token = ($this->invite)('recovery', null);
    $anna = $this->person('Anna');
    DB::table('invitations')->update(['user_id' => $anna->id, 'installation_rights' => null, 'invited_by' => null]);
    $app = app(NewMethods::class)->startApp(SetupFor::link($token), 'Anna', 'anna@example.org', self::PASSWORD);
    $input = ['token' => $token, 'withoutProof' => true, 'password' => self::PASSWORD, 'appSecret' => $app->sealedSecret, 'code' => $this->code(secret: $app->secret)];

    expect(($this->race)($input, $input, $ip, Recover::class))->toBe([null, "waiting\n".LinkFailure::INVALID_LINK])
        ->and(DB::table('recovery_codes')->count())->toBe(10)->and(DB::table('sign_ins')->whereNull('revoked_at')->count())->toBe(1);
})->with($addresses);

it('makes one first administrator when two people open the link at the same time', function (string $ip): void {
    $token = ($this->invite)('install', null);

    expect(($this->race)(($this->input)($token, 'frits@example.org'), ($this->input)($token, 'greet@example.org'), $ip))->toBe([null, "waiting\n".LinkFailure::INVALID_LINK])
        ->and(DB::table('users')->pluck('email')->all())->toBe(['eva@example.org', 'frits@example.org'])->and(DB::table('installation_rights')->count())->toBe(1);
})->with($addresses);

it('makes one account for an address with two links at the same time', function (): void {
    GrantedRight::query()->create(['user_id' => $this->eva->id, 'right' => InstallationRight::ManageInstallation]);
    $inputs = array_map(fn (): array => ($this->input)(($this->invite)('user', 'frits@example.org'), 'frits@example.org'), [1, 2]);

    expect(($this->race)(...[...$inputs, '192.0.2.2']))->toBe([null, "waiting\n".LinkFailure::SIGN_IN_FIRST])
        ->and(DB::table('users')->count())->toBe(2)->and(DB::table('invitations')->whereNotNull('used_at')->count())->toBe(1);
});
