<?php

declare(strict_types=1);

namespace Openbalans\Core\Invitations;

use Illuminate\Support\Facades\Date;
use InvalidArgumentException;
use Openbalans\Core\Actions\Invitations\InvitationDetails;
use Openbalans\Core\Actions\Invitations\LinkFailure;
use Openbalans\Core\Actions\Members\Role;
use Openbalans\Core\Administrations\AcrossAdministrations;
use Openbalans\Core\Administrations\WriteAccess;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Installation\InstallationRights;
use Openbalans\Core\Members\Access;
use Openbalans\Core\Models\Administration;
use Openbalans\Core\Models\Installation;
use Openbalans\Core\Models\Invitation;
use Openbalans\Core\Models\Membership;
use Openbalans\Core\Models\User;
use SensitiveParameter;

/** Checks and uses up the links that Invitations made. */
final readonly class InvitationLinks
{
    public function __construct(private Access $access, private InstallationRights $rights, private WriteAccess $writes, private AcrossAdministrations $across) {}

    /** What the link gives, without using it up, because mail scanners open links too. It locks nothing, so only consume() is certain. */
    public function open(#[SensitiveParameter] string $token): Invitation
    {
        $invitation = $this->find($token);
        $administration = (int) $invitation->administration_id;
        $isGiven = $invitation->isOpen() && ! $invitation->hasBlockedInviter() && match ($invitation->purpose) {
            InvitationPurpose::FirstOwner => $this->hadNoMember(Administration::query()->find($administration)) && $this->mayInvite($invitation, false),
            InvitationPurpose::Member => $this->isOwner($this->access->find($administration, (int) $invitation->invited_by)),
            InvitationPurpose::Install, InvitationPurpose::User => $this->mayInvite($invitation, false),
            InvitationPurpose::Recovery => false,
        };

        return $isGiven ? $invitation : throw new Refused(LinkFailure::INVALID_LINK);
    }

    /**
     * Uses the link up. Call it in the action that gives what was promised, so both happen or neither.
     * The locks are in the order of every other action: the installation or the administration, and then the invitation.
     *
     * @param  string  $email  of the account that accepts
     */
    public function consume(#[SensitiveParameter] string $token, #[SensitiveParameter] string $email): Invitation
    {
        $this->writes->check();
        $address = $this->address($email);
        $found = $this->find($token);
        $isGiven = $this->lock($found) && ! $found->hasBlockedInviter();

        return $this->across->run(function () use ($found, $isGiven, $address): Invitation {
            $invitation = Invitation::query()->lockForUpdate()->findOrFail($found->id);

            if (! $isGiven || ! $invitation->isOpen() || ! $invitation->isFor($address)) {
                throw new Refused(LinkFailure::INVALID_LINK);
            }

            $invitation->update(['used_at' => Date::now()]);

            return $invitation;
        });
    }

    /** What open() allowed, for a screen. */
    public function describe(Invitation $invitation): InvitationDetails
    {
        $promise = $this->promise($invitation);

        return new InvitationDetails(
            $invitation->purpose,
            $invitation->email,
            User::query()->find($invitation->invited_by ?? 0)?->name,
            Administration::query()->find($promise->administration ?? 0)?->name,
            $promise->role,
            in_array(InstallationRight::CreateAdministrations, $promise->rights, true),
            in_array(InstallationRight::ManageInstallation, $promise->rights, true),
            $invitation->email !== null && User::isTaken($invitation->email),
        );
    }

    /** Tells whether this is the first time, also for two at the same time. Call it last, because it locks the invitation. */
    public function markOpened(Invitation $invitation): bool
    {
        return $this->across->run(fn (): int => Invitation::query()->whereKey($invitation->id)->whereNull('opened_at')->update(['opened_at' => Date::now()])) === 1;
    }

    /**
     * What was promised, after consume().
     *
     * @return int|null the administration that the user is in now
     */
    public function give(Invitation $invitation, int $user, Changes $changes): ?int
    {
        $promise = $this->promise($invitation);

        if ($promise->administration !== null && $promise->role instanceof Role) {
            $this->access->add($promise->administration, $user, $promise->role, $invitation->invited_by);
            $changes->changed('administration', null, $promise->administration)->changed('role', null, $promise->role->value);
        }

        foreach ($promise->rights as $right) {
            $changes->changed($right->value, $this->rights->grant($user, $right, $invitation->invited_by), true);
        }

        return $promise->administration;
    }

    /** For the log: the number of the invitation, whether the link works or not. Null when there never was one. */
    public function number(#[SensitiveParameter] string $token): ?int
    {
        return $this->across->run(fn (): ?Invitation => Invitation::query()->where('token_hash', hash('sha256', $token))->first())?->id;
    }

    private function promise(Invitation $invitation): Promise
    {
        return Promise::of($invitation->purpose, $invitation->administration_id, $invitation->role, $invitation->installation_rights);
    }

    private function find(#[SensitiveParameter] string $token): Invitation
    {
        return $this->across->run(fn (): ?Invitation => Invitation::query()->where('token_hash', hash('sha256', $token))->first()) ?? throw new Refused(LinkFailure::INVALID_LINK);
    }

    /** Makes whoever changes the rights or the members wait, and tells whether the inviter can still give this. */
    private function lock(Invitation $invitation): bool
    {
        $administration = (int) $invitation->administration_id;

        if ($invitation->purpose === InvitationPurpose::Member) {
            return $this->isOwner($this->access->lock($administration, (int) $invitation->invited_by));
        }

        Installation::lock();

        return $this->mayInvite($invitation, true)
            && ($invitation->purpose !== InvitationPurpose::FirstOwner || $this->hadNoMember(Administration::query()->lockForNoKeyUpdate()->find($administration)));
    }

    private function mayInvite(Invitation $invitation, bool $isFinal): bool
    {
        $inviter = (int) $invitation->invited_by;

        return match ($invitation->purpose) {
            InvitationPurpose::Install => ! $this->rights->hasAdministrator(isFinal: $isFinal),
            InvitationPurpose::User => $this->rights->holds($inviter, InstallationRight::ManageInstallation, $isFinal),
            InvitationPurpose::FirstOwner => $this->rights->holds($inviter, InstallationRight::CreateAdministrations, $isFinal),
            InvitationPurpose::Member, InvitationPurpose::Recovery => false,
        };
    }

    private function isOwner(?Membership $inviter): bool
    {
        return $inviter?->isActiveOwner() === true;
    }

    private function hadNoMember(?Administration $administration): bool
    {
        return $administration instanceof Administration && $administration->first_member_at === null;
    }

    private function address(#[SensitiveParameter] string $email): string
    {
        try {
            return User::normalizeEmail($email);
        } catch (InvalidArgumentException) {
            throw new Refused(Refused::INVALID_INPUT, ['email' => 'invalid']);
        }
    }
}
