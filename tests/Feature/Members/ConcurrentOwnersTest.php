<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Members\ChangeRole;
use Openbalans\Platform\Actions\Members\LeaveAdministration;
use Openbalans\Platform\Actions\Members\RemoveMember;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Models\Administration;
use Openbalans\Platform\Models\LoggedAction;
use Openbalans\Platform\Models\SecurityEvent;
use Openbalans\Platform\Runner\FreshSignIn;
use Symfony\Component\Process\Process;
use Tests\Support\Members\AlwaysFresh;
use Tests\Support\Members\CommitsChanges;
use Tests\Support\Members\MakesMembers;

pest()->use(CommitsChanges::class, MakesMembers::class);

beforeEach(function (): void {
    app()->instance(FreshSignIn::class, new AlwaysFresh);
    $this->administration = Administration::query()->create(['name' => 'Bakkerij A']);
    [$this->anna, $this->bram, $this->cas] = [$this->person('Anna'), $this->person('Bram'), $this->person('Cas')];
    $this->enroll($this->administration, $this->anna, Role::Owner);
    $this->enroll($this->administration, $this->bram, Role::Owner);
    $this->enroll($this->administration, $this->cas, Role::Preparer);
    $this->roles = fn (): array => DB::table('memberships')->join('users', 'users.id', '=', 'user_id')->orderBy('user_id')->pluck('role', 'name')->all();

    // Call it inside the transaction of Anna: when it returns, Bram waits for her. See run-action.php for what he has read by then.
    $this->startBram = function (string $action, array $input, ?int $administration = null): void {
        $this->process = new Process([
            PHP_BINARY, base_path('tests/Support/Members/run-action.php'), $action, $administration ?? $this->administration->id, $this->bram->id, json_encode($input),
        ], env: $this->databaseOfProcess, timeout: 20);
        $this->process->start();
        $this->process->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'waiting'));

        // Only to catch a lock that does not hold; a lock that works always passes.
        for ($i = 0; $i < 30 && $this->process->isRunning(); $i++) {
            usleep(10_000);
        }

        $this->hasWaited = $this->process->isRunning();
    };

    $this->answerOfBram = function (): string {
        $this->process->wait();
        expect($this->hasWaited)->toBeTrue('Bram did not wait for Anna: '.$this->process->getOutput());

        return $this->process->getOutput().$this->process->getErrorOutput();
    };

    $this->race = function (string $action, array $input, string $actionOfBram, array $inputOfBram): string {
        LoggedAction::creating(fn () => ($this->startBram)($actionOfBram, $inputOfBram));
        app(Entrance::class)->enter(
            EntryPoint::Screen, new Requester(RequesterKind::User, (string) $this->anna->id), $this->administration->id,
            fn () => app(Runner::class)->run($action, $input),
        );

        return ($this->answerOfBram)();
    };
});

it('keeps one owner when two leave at the same time in two connections', function (string $action, array $input, array $roles): void {
    $answer = ($this->race)($action, ['user' => $this->anna->id, ...$input], $action, ['user' => $this->bram->id, ...$input]);

    expect($answer)->toBe("waiting\nlast_owner")
        ->and(($this->roles)())->toBe($roles)
        ->and(DB::table('action_log')->orderBy('id')->pluck('result')->all())->toBe(['succeeded', 'refused']);
})->with([
    'demoted' => [ChangeRole::class, ['role' => 'bookkeeper'], ['Anna' => 'bookkeeper', 'Bram' => 'owner', 'Cas' => 'preparer']],
    'removed' => [RemoveMember::class, [], ['Bram' => 'owner', 'Cas' => 'preparer']],
]);

it('keeps one owner when two leave by themselves at the same time (DATA-1)', function (): void {
    $input = ['administration' => $this->administration->id];
    SecurityEvent::creating(fn () => ($this->startBram)(LeaveAdministration::class, $input, 0));
    app(Entrance::class)->enterInstallation(
        EntryPoint::Screen, new Requester(RequesterKind::User, (string) $this->anna->id), fn () => app(Runner::class)->run(LeaveAdministration::class, $input),
    );

    expect(($this->answerOfBram)())->toBe("waiting\nlast_owner")
        ->and(($this->roles)())->toBe(['Bram' => 'owner', 'Cas' => 'preparer'])
        ->and(DB::table('security_log')->orderBy('id')->pluck('result')->all())->toBe(['succeeded', 'refused']);
});

it('changes the members of an administration one at a time', function (): void {
    $answer = ($this->race)(ChangeRole::class, ['user' => $this->anna->id, 'role' => 'viewer'], ChangeRole::class, ['user' => $this->cas->id, 'role' => 'viewer']);

    expect($answer)->toBe("waiting\nsucceeded")
        ->and(($this->roles)())->toBe(['Anna' => 'viewer', 'Bram' => 'owner', 'Cas' => 'viewer']);
});

it('refuses an owner who loses that role while waiting (SEC-5)', function (string $action, array $input, string $changedByBram, array $roles): void {
    $answer = ($this->race)($action, ['user' => $this->bram->id, ...$input], ChangeRole::class, ['user' => $this->{$changedByBram}->id, 'role' => 'owner']);

    expect($answer)->toBe("waiting\nforbidden")
        ->and(($this->roles)())->toBe($roles)
        ->and(DB::table('action_log')->orderBy('id')->pluck('refusal')->all())->toBe([null, 'forbidden']);
})->with([
    'demoted, and undoes that' => [ChangeRole::class, ['role' => 'bookkeeper'], 'bram', ['Anna' => 'owner', 'Bram' => 'bookkeeper', 'Cas' => 'preparer']],
    'demoted, and promotes another' => [ChangeRole::class, ['role' => 'bookkeeper'], 'cas', ['Anna' => 'owner', 'Bram' => 'bookkeeper', 'Cas' => 'preparer']],
    'removed, and promotes another' => [RemoveMember::class, [], 'cas', ['Anna' => 'owner', 'Cas' => 'preparer']],
]);

it('refuses an owner who is suspended while waiting (SEC-5)', function (): void {
    // Without an action, because nothing suspends a member yet.
    DB::transaction(function (): void {
        DB::table('administrations')->where('id', $this->administration->id)->lockForNoKeyUpdate()->first();
        DB::table('memberships')->where('user_id', $this->bram->id)->update(['suspended_at' => '2026-12-19 12:00:00']);
        ($this->startBram)(ChangeRole::class, ['user' => $this->cas->id, 'role' => 'owner']);
    });

    expect(($this->answerOfBram)())->toBe("waiting\nforbidden")
        ->and(($this->roles)())->toBe(['Anna' => 'owner', 'Bram' => 'owner', 'Cas' => 'preparer']);
});
