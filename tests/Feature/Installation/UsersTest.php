<?php

declare(strict_types=1);

use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Administrations\Person;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Installation\InstallationRefusal;
use Openbalans\Platform\Actions\Installation\StartInstallation;
use Openbalans\Platform\Actions\Invitations\LinkFailure;
use Openbalans\Platform\Actions\Invitations\OpenInvitation;
use Openbalans\Platform\Actions\Members\ChangeRole;
use Openbalans\Platform\Actions\Members\LeaveAdministration;
use Openbalans\Platform\Actions\Members\MemberRefusal;
use Openbalans\Platform\Actions\Probes\UseLink;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Actions\Users\BlockedUser;
use Openbalans\Platform\Actions\Users\BlockUser;
use Openbalans\Platform\Actions\Users\ListUsers;
use Openbalans\Platform\Actions\Users\OpenRecovery;
use Openbalans\Platform\Actions\Users\RevokeRight;
use Openbalans\Platform\Actions\Users\UnblockUser;
use Openbalans\Platform\Actions\Users\UserList;
use Openbalans\Platform\Actions\Users\UserSummary;
use Openbalans\Platform\Models\User;
use Openbalans\Platform\Runner\FreshSignIn;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Members\NoFreshSignIn;
use Tests\Support\SignIns\RecoversAccounts;

pest()->use(RecoversAccounts::class);

beforeEach(function (): void {
    $this->setUpInvitations();
    $this->list = fn (?int $after = null): UserList => $this->askOutside($this->eva, ListUsers::class, ['after' => $after]);
    $this->block = fn (User $user, ?User $by = null): BlockedUser => $this->askOutside($by ?? $this->eva, BlockUser::class, ['user' => $user->id]);
    $this->unblock = fn (User $user): BlockedUser => $this->askOutside($this->eva, UnblockUser::class, ['user' => $user->id]);
    $this->changes = fn (): array => json_decode((string) $this->securityLog()->last()->changes, true);
});

it('behaves the same through every entry point (ARC-2)', function (): void {
    $eva = new Requester(RequesterKind::User, (string) $this->eva->id);
    Event::listen(JobProcessing::class, fn () => $this->visit());
    $summary = fn (User $user, bool $isAdministrator = false): UserSummary => new UserSummary($user->id, $user->name, $user->email, $isAdministrator, $isAdministrator, false, null);

    SameEverywhere::prove(ListUsers::class, [], new UserList([
        $summary($this->anna), $summary($this->bram), $summary($this->cas), $summary($this->dina), $summary($this->eva, true),
    ], null), requester: $eva);
    SameEverywhere::prove(BlockUser::class, ['user' => $this->bram->id], new BlockedUser($this->bram->id, true), requester: $eva);
    SameEverywhere::prove(UnblockUser::class, ['user' => $this->bram->id], new BlockedUser($this->bram->id, false), requester: $eva);
});

it('lists people with who invited them', function (): void {
    $this->accept($this->withPasskey($this->link()));
    ($this->block)($this->bram);
    $users = collect(($this->list)()->users)->keyBy('name');

    expect($users['Frits']->invitedBy)->toEqual(new Person($this->anna->id, 'Anna'))
        ->and([$users['Bram']->isBlocked, $users['Anna']->isBlocked])->toBe([true, false])
        ->and([$users['Eva']->createAdministrations, $users['Eva']->manageInstallation, $users['Eva']->invitedBy])->toBe([true, true, null]);
});

it('lists fifty people a page', function (): void {
    foreach (range(1, 46) as $number) {
        $this->person("Invented{$number}");
    }

    $first = ($this->list)();
    $second = ($this->list)($first->next);
    expect($first->users)->toHaveCount(50)->and($first->next)->toBe($first->users[49]->user)
        ->and($second->users)->toHaveCount(1)->and($second->next)->toBeNull();
});

it('lets administrators of the installation only do this, and change it only when fresh (SEC-5, SEC-3)', function (): void {
    foreach ([ListUsers::class => [], BlockUser::class => ['user' => $this->cas->id], UnblockUser::class => ['user' => $this->cas->id]] as $action => $input) {
        expect($this->refusal(fn () => $this->askOutside($this->anna, $action, $input))->refusal)->toBe(Refused::FORBIDDEN);
    }

    app()->instance(FreshSignIn::class, new NoFreshSignIn);
    expect($this->refusal(fn () => ($this->block)($this->cas))->refusal)->toBe(Refused::NEEDS_FRESH_SIGN_IN)
        ->and($this->refusal(fn () => ($this->unblock)($this->cas))->refusal)->toBe(Refused::NEEDS_FRESH_SIGN_IN);
});

it('ends every sign-in and link of whoever is blocked at once, and gives nothing back', function (): void {
    $this->signedIn($this->anna);
    $ofBram = $this->signedIn($this->bram);
    $link = $this->link();
    $recovery = $this->recoveryLink($this->anna);
    $forBram = $this->recoveryLink($this->bram);
    ($this->block)($this->anna);

    expect(($this->changes)())->toBe(['open_invitations' => ['old' => 2, 'new' => 0], 'blocked' => ['old' => false, 'new' => true]])
        ->and($this->securityLog()->last()->delete_after)->toBeNull()
        ->and(DB::table('sign_ins')->whereNull('revoked_at')->pluck('id')->map(fn (mixed $number): int => (int) $number)->all())->toBe([$ofBram->id])
        ->and($this->tryToSignIn()->token)->toBeNull();

    ($this->unblock)($this->anna);
    $open = fn (string $token): ?string => $this->askOutside($this->guest(), OpenRecovery::class, ['token' => $token])->failure?->code;
    expect(($this->changes)())->toBe(['blocked' => ['old' => true, 'new' => false]])
        ->and($this->accept(['token' => $link, 'name' => 'Frits', 'email' => self::FRITS, 'passkey' => 'x'])->failure?->code)->toBe(LinkFailure::INVALID_LINK)
        ->and([$open($recovery), $open($forBram)])->toBe([LinkFailure::INVALID_LINK, null])
        ->and(DB::table('sign_ins')->where('user_id', $this->anna->id)->whereNull('revoked_at')->count())->toBe(0)
        ->and($this->tryToSignIn()->token)->not->toBeNull();
});

it('keeps the first moment when somebody is blocked twice', function (): void {
    ($this->block)($this->bram);
    $this->travel(1)->hours();
    ($this->block)($this->bram);

    expect((string) $this->stored($this->bram)->blocked_at)->toStartWith('2026-12-19 12:00:00')->and(($this->changes)())->toBe(['blocked' => ['old' => true, 'new' => true]]);
});

it('keeps an administrator who is not blocked', function (): void {
    expect($this->refusal(fn () => ($this->block)($this->eva))->refusal)->toBe(InstallationRefusal::LAST_ADMINISTRATOR);
    $this->give($this->bram, InstallationRight::ManageInstallation);
    ($this->block)($this->bram);

    // Bram has the right, but cannot use it.
    expect($this->refusal(fn () => ($this->block)($this->eva))->refusal)->toBe(InstallationRefusal::LAST_ADMINISTRATOR)
        ->and($this->refusal(fn () => $this->askOutside($this->eva, RevokeRight::class, ['user' => $this->eva->id, 'right' => 'manage_installation']))->refusal)->toBe(InstallationRefusal::LAST_ADMINISTRATOR);
    ($this->unblock)($this->bram);
    expect(($this->block)($this->eva, $this->bram)->isBlocked)->toBeTrue();
});

it('does not count blocked administrators when the server asks for a first one', function (): void {
    DB::table('users')->where('id', $this->eva->id)->update(['blocked_at' => now()]);

    expect($this->askOutside($this->command(), StartInstallation::class, [], EntryPoint::Command)->token)->not->toBeEmpty();
});

it('does not count a blocked owner when the last other one leaves', function (): void {
    $this->ask($this->anna, ChangeRole::class, ['user' => $this->bram->id, 'role' => 'owner']);
    ($this->block)($this->bram);
    $leave = fn (): mixed => $this->askOutside($this->anna, LeaveAdministration::class, ['administration' => $this->a->id]);

    expect($this->refusal($leave)->refusal)->toBe(MemberRefusal::LAST_OWNER);
    ($this->unblock)($this->bram);
    $leave();
    expect($this->storedRole($this->anna))->toBeNull();
});

it('gives no use to a link of somebody who is blocked, also one that was made at that moment (SEC-5)', function (): void {
    $accept = array_map(fn (string $purpose): array => $this->withPasskey($this->link($purpose)), ['member', 'first_owner', 'user']);
    $recovery = $this->recoveryLink($this->bram);
    $method = $this->newAppFor($recovery);
    // As if blocking could not see the links yet.
    DB::table('users')->whereIn('id', [$this->anna->id, $this->eva->id])->update(['blocked_at' => now()]);

    foreach ($accept as $input) {
        expect($this->askOutside($this->guest(), OpenInvitation::class, ['token' => $input['token']])->failure?->code)->toBe(LinkFailure::INVALID_LINK)
            ->and($this->accept($input)->failure?->code)->toBe(LinkFailure::INVALID_LINK);
    }

    expect($this->recover($recovery, [...$method, 'withoutProof' => true])->failure?->code)->toBe(LinkFailure::INVALID_LINK);

    // The check that counts, behind the lock.
    $this->allowGuests();
    foreach ($accept as $input) {
        expect($this->refusal(fn () => $this->askOutside($this->guest(), UseLink::class, ['token' => $input['token'], 'email' => self::FRITS]))->refusal)->toBe(LinkFailure::INVALID_LINK);
    }
});

it('withdraws what was made at the moment of blocking when somebody is unblocked', function (): void {
    ($this->block)($this->anna);
    DB::table('users')->where('id', $this->anna->id)->update(['blocked_at' => null]);
    $token = $this->link();
    DB::table('users')->where('id', $this->anna->id)->update(['blocked_at' => now()]);
    ($this->unblock)($this->anna);
    $changes = ($this->changes)();
    $open = fn (string $token): ?string => $this->askOutside($this->guest(), OpenInvitation::class, ['token' => $token])->failure?->code;

    expect($open($token))->toBe(LinkFailure::INVALID_LINK)
        ->and($changes)->toBe(['open_invitations' => ['old' => 1, 'new' => 0], 'blocked' => ['old' => true, 'new' => false]]);

    // Somebody who was not blocked keeps their links.
    $new = $this->link();
    ($this->unblock)($this->anna);
    expect($open($new))->toBeNull();
});
