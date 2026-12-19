<?php

declare(strict_types=1);

namespace Openbalans\Platform\Invitations;

use Illuminate\Support\Facades\Date;
use InvalidArgumentException;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Administrations\WriteAccess;
use Openbalans\Platform\Installation\InstallationRights;
use Openbalans\Platform\Members\Access;
use Openbalans\Platform\Models\Administration;
use Openbalans\Platform\Models\Installation;
use Openbalans\Platform\Models\Invitation;
use Openbalans\Platform\Models\Membership;
use Openbalans\Platform\Models\User;
use SensitiveParameter;

/** Checks and uses up the links that Invitations made. */
final readonly class InvitationLinks
{
    /** One code for every reason, so nobody learns whether a link ever existed. */
    public const string INVALID_LINK = 'invalid_link';

    public function __construct(private Access $access, private InstallationRights $rights, private WriteAccess $writes) {}

    /** What the link gives, without using it up, because mail scanners open links too. It locks nothing, so only consume() is certain. */
    public function open(#[SensitiveParameter] string $token): Invitation
    {
        $invitation = $this->find($token);
        $administration = (int) $invitation->administration_id;
        $isGiven = $invitation->isOpen() && match ($invitation->purpose) {
            InvitationPurpose::FirstOwner => $this->hadNoMember(Administration::query()->find($administration)) && $this->mayInvite($invitation, false),
            InvitationPurpose::Member => $this->isOwner($this->access->find($administration, (int) $invitation->invited_by)),
            InvitationPurpose::Install, InvitationPurpose::Account => $this->mayInvite($invitation, false),
        };

        return $isGiven ? $invitation : throw new Refused(self::INVALID_LINK);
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
        $isGiven = $this->lock($found);
        $invitation = Invitation::query()->lockForUpdate()->findOrFail($found->id);

        if (! $isGiven || ! $invitation->isOpen() || ! in_array($invitation->email, [null, $address], true)) {
            throw new Refused(self::INVALID_LINK);
        }

        $invitation->update(['used_at' => Date::now()]);

        return $invitation;
    }

    private function find(#[SensitiveParameter] string $token): Invitation
    {
        return Invitation::query()->where('token_hash', hash('sha256', $token))->first() ?? throw new Refused(self::INVALID_LINK);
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
            InvitationPurpose::Account => $this->rights->holds($inviter, InstallationRight::ManageInstallation, $isFinal),
            InvitationPurpose::FirstOwner => $this->rights->holds($inviter, InstallationRight::CreateAdministrations, $isFinal),
            InvitationPurpose::Member => false,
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
