<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Accounts\RevokeRight;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Installation\InstallationRefusal;
use Openbalans\Platform\Actions\Installation\StartInstallation;
use Openbalans\Platform\Actions\Members\ChangeRole;
use Openbalans\Platform\Actions\Members\InviteMember;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Actions\Probes\UseLink;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Invitations\InvitationLinks;
use Openbalans\Platform\Models\Administration;
use Openbalans\Platform\Models\GrantedRight;
use Openbalans\Platform\Models\LoggedAction;
use Openbalans\Platform\Models\SecurityEvent;
use Openbalans\Platform\Models\User;
use Openbalans\Platform\Runner\FreshSignIn;
use Symfony\Component\Process\Process;
use Tests\Support\Installation\GuestActions;
use Tests\Support\Members\AlwaysFresh;
use Tests\Support\Members\CommitsChanges;
use Tests\Support\Members\MakesMembers;

require_once __DIR__.'/../../Support/Installation/probes.php';

pest()->use(CommitsChanges::class, MakesMembers::class);

beforeEach(function (): void {
    app()->instance(FreshSignIn::class, new AlwaysFresh);
    GuestActions::allow(app(), ['probes.use_link']);
    $this->a = Administration::query()->create(['name' => 'Bakkerij A']);
    [$this->anna, $this->bram, $this->eva] = [$this->person('Anna'), $this->person('Bram'), $this->person('Eva')];
    $this->enroll($this->a, $this->anna, Role::Owner);
    $this->enroll($this->a, $this->eva, Role::Owner);
    GrantedRight::query()->create(['user_id' => $this->eva->id, 'right' => InstallationRight::ManageInstallation]);

    $this->ask = fn (User $who, string $action, array $input): mixed => app(Entrance::class)->enter(
        EntryPoint::Screen, new Requester(RequesterKind::User, (string) $who->id), $this->a->id, fn (): mixed => app(Runner::class)->run($action, $input),
    );
    $this->askOutside = fn (Requester $who, string $action, array $input): mixed => app(Entrance::class)->enterInstallation(
        $who->kind === RequesterKind::System ? EntryPoint::Command : EntryPoint::Screen, $who, fn (): mixed => app(Runner::class)->run($action, $input),
    );
    $this->guest = new Requester(RequesterKind::Guest, 'guest');

    // Runs the first action, and starts the second in another process right before the first one commits.
    $this->race = function (string $log, Closure $first, string $action, int $administration, string $who, array $input): string {
        $process = new Process([PHP_BINARY, base_path('tests/Support/Members/run-action.php'), $action, $administration, $who, json_encode($input)], env: $this->databaseOfProcess, timeout: 20);
        $hasWaited = false;
        $log::creating(function () use ($process, &$hasWaited): void {
            $process->start();
            $process->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'waiting'));

            // Only to catch a lock that does not hold; a lock that works always passes.
            for ($i = 0; $i < 30 && $process->isRunning(); $i++) {
                usleep(10_000);
            }

            $hasWaited = $process->isRunning();
        });
        $first();
        $process->wait();
        expect($hasWaited)->toBeTrue('The second did not wait: '.$process->getOutput());

        return $process->getOutput().$process->getErrorOutput();
    };
    $this->link = fn (): array => [
        'token' => ($this->ask)($this->anna, InviteMember::class, ['email' => 'frits@example.org', 'role' => 'viewer'])->token, 'email' => 'frits@example.org',
    ];
});

it('lets one of two people use a link at the same time', function (): void {
    $link = ($this->link)();
    $answer = ($this->race)(SecurityEvent::class, fn () => ($this->askOutside)($this->guest, UseLink::class, $link), UseLink::class, 0, 'guest', $link);

    expect($answer)->toBe("waiting\n".InvitationLinks::INVALID_LINK)
        ->and(DB::table('security_log')->orderBy('id')->pluck('result')->all())->toBe(['succeeded', 'refused']);
});

it('refuses a link of an owner who is demoted at that moment', function (): void {
    $link = ($this->link)();
    $demote = fn () => ($this->ask)($this->eva, ChangeRole::class, ['user' => $this->anna->id, 'role' => 'viewer']);

    expect(($this->race)(LoggedAction::class, $demote, UseLink::class, 0, 'guest', $link))->toBe("waiting\n".InvitationLinks::INVALID_LINK)
        ->and(DB::table('invitations')->value('used_at'))->toBeNull();
});

it('demotes an owner after a link of theirs was used', function (): void {
    $link = ($this->link)();
    $answer = ($this->race)(
        SecurityEvent::class, fn () => ($this->askOutside)($this->guest, UseLink::class, $link),
        ChangeRole::class, $this->a->id, (string) $this->eva->id, ['user' => $this->anna->id, 'role' => 'viewer'],
    );

    expect($answer)->toBe("waiting\nsucceeded")->and(DB::table('invitations')->value('revoked_at'))->toBeNull()->and(DB::table('memberships')->where('user_id', $this->anna->id)->value('role'))->toBe('viewer');
});

it('leaves one link when two installations start at the same time', function (): void {
    GrantedRight::query()->delete();
    $answer = ($this->race)(
        SecurityEvent::class, fn () => ($this->askOutside)(new Requester(RequesterKind::System, 'command'), StartInstallation::class, []), StartInstallation::class, 0, 'command', [],
    );

    expect($answer)->toBe("waiting\nsucceeded")
        ->and(DB::table('invitations')->count())->toBe(2)->and(DB::table('invitations')->whereNull('revoked_at')->count())->toBe(1);
});

it('keeps one of two administrators at the same time', function (string $first, string $second, string $refusal): void {
    GrantedRight::query()->create(['user_id' => $this->bram->id, 'right' => InstallationRight::ManageInstallation]);
    $input = fn (string $name): array => ['user' => $this->{$name}->id, 'right' => 'manage_installation'];
    $answer = ($this->race)(
        SecurityEvent::class, fn () => ($this->askOutside)(new Requester(RequesterKind::User, (string) $this->eva->id), RevokeRight::class, $input($first)), RevokeRight::class, 0, (string) $this->bram->id, $input($second),
    );

    expect($answer)->toBe("waiting\n{$refusal}")
        ->and(DB::table('installation_rights')->where('right', 'manage_installation')->count())->toBe(1);
})->with([
    'both step down' => ['eva', 'bram', InstallationRefusal::LAST_ADMINISTRATOR],
    'they revoke each other' => ['bram', 'eva', 'forbidden'],
]);
