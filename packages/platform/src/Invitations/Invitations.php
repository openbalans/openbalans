<?php

declare(strict_types=1);

namespace Openbalans\Platform\Invitations;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Invitations\InvitationOutput;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Administrations\WriteAccess;
use Openbalans\Platform\Members\CurrentUser;
use Openbalans\Platform\Models\Administration;
use Openbalans\Platform\Models\Invitation;
use Openbalans\Platform\Models\User;
use SensitiveParameter;

/** Makes and withdraws invitations. The link is shown once, and only its hash is stored (SEC-12). InvitationLinks uses them. */
final readonly class Invitations
{
    public function __construct(private CurrentUser $user, private WriteAccess $writes) {}

    public function forMember(int $administration, Role $role, #[SensitiveParameter] string $email): InvitationOutput
    {
        return $this->make($role === Role::Owner ? Date::now()->toImmutable()->addDay() : Date::now()->toImmutable()->addDays(7), [
            'purpose' => InvitationPurpose::Member, 'administration_id' => $administration, 'role' => $role, 'email' => $this->address($email, 'email'),
        ]);
    }

    /** From whoever made the administration for another. Earlier links for its first owner stop working. */
    public function forFirstOwner(int $administration, #[SensitiveParameter] string $email, string $field = 'email'): InvitationOutput
    {
        $address = $this->address($email, $field);
        $this->withdrawOpen(['purpose' => InvitationPurpose::FirstOwner, 'administration_id' => $administration]);

        return $this->make(Date::now()->toImmutable()->addDay(), [
            'purpose' => InvitationPurpose::FirstOwner, 'administration_id' => $administration, 'role' => Role::Owner, 'email' => $address,
        ]);
    }

    /** @param  list<string>  $rights  values of InstallationRight */
    public function forAccount(#[SensitiveParameter] string $email, array $rights): InvitationOutput
    {
        return $this->make($rights === [] ? Date::now()->toImmutable()->addDays(7) : Date::now()->toImmutable()->addDay(), [
            'purpose' => InvitationPurpose::Account, 'installation_rights' => $rights, 'email' => $this->address($email, 'email'),
        ]);
    }

    /** Without an address: the first administrator fills it in. Every earlier link stops working. */
    public function forFirstAdministrator(): InvitationOutput
    {
        $this->withdrawOpen(['purpose' => InvitationPurpose::Install]);

        return $this->make(Date::now()->toImmutable()->addHour(), ['purpose' => InvitationPurpose::Install, 'installation_rights' => array_column(InstallationRight::cases(), 'value')]);
    }

    /** Whether this person made the administration for another, which nobody has had yet. */
    public function canInviteFirstOwner(int $administration, int $user): bool
    {
        return Invitation::query()->where('purpose', InvitationPurpose::FirstOwner)->where('administration_id', $administration)->where('invited_by', $user)->exists()
            && Administration::query()->lockForNoKeyUpdate()->findOrFail($administration)->first_member_at === null;
    }

    /** Only an invitation of this administration (DATA-1). */
    public function withdraw(int $administration, int $invitation): Invitation
    {
        return $this->withdrawOne($invitation, ['administration_id' => $administration]);
    }

    public function withdrawForAccount(int $invitation): Invitation
    {
        return $this->withdrawOne($invitation, ['purpose' => InvitationPurpose::Account]);
    }

    public function withdrawForFirstOwner(int $invitation, int $invitedBy): Invitation
    {
        return $this->withdrawOne($invitation, ['purpose' => InvitationPurpose::FirstOwner, 'invited_by' => $invitedBy]);
    }

    /** When somebody is no longer an owner, so their links do not work again after a later promotion. */
    public function withdrawOfOwner(int $administration, int $user, Changes $changes): void
    {
        $this->withdrawOpen(['purpose' => InvitationPurpose::Member, 'administration_id' => $administration, 'invited_by' => $user], $changes);
    }

    public function withdrawOfRight(InstallationRight $right, int $user, Changes $changes): void
    {
        $purpose = match ($right) {
            InstallationRight::CreateAdministrations => InvitationPurpose::FirstOwner,
            InstallationRight::ManageInstallation => InvitationPurpose::Account,
        };
        $this->withdrawOpen(['purpose' => $purpose, 'invited_by' => $user], $changes);
    }

    public function withdrawOfAdministration(int $administration, Changes $changes): void
    {
        $this->withdrawOpen(['administration_id' => $administration], $changes);
    }

    /** @param  array<string, mixed>  $where */
    private function withdrawOne(int $invitation, array $where): Invitation
    {
        $this->writes->check();
        $found = Invitation::query()->where($where)->whereNull('used_at')->whereNull('revoked_at')->lockForUpdate()->findOrFail($invitation);
        $found->update(['revoked_at' => Date::now()]);

        return $found;
    }

    /** @param  array<string, mixed>  $where */
    private function withdrawOpen(array $where, ?Changes $changes = null): void
    {
        $this->writes->check();
        $withdrawn = Invitation::query()->where($where)->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', Date::now())->update(['revoked_at' => Date::now()]);

        if ($withdrawn > 0) {
            $changes?->changed('open_invitations', $withdrawn, 0);
        }
    }

    /** @param  array<string, mixed>  $values */
    private function make(CarbonImmutable $expiresAt, array $values): InvitationOutput
    {
        $this->writes->check();
        $token = bin2hex(random_bytes(32));
        $invitation = Invitation::query()->create([
            ...$values, 'token_hash' => hash('sha256', $token), 'invited_by' => $this->user->find(), 'expires_at' => $expiresAt,
        ]);

        return new InvitationOutput($invitation->id, $token, $expiresAt->toIso8601ZuluString());
    }

    private function address(#[SensitiveParameter] string $email, string $field): string
    {
        try {
            return User::normalizeEmail($email);
        } catch (InvalidArgumentException) {
            throw new Refused(Refused::INVALID_INPUT, [$field => 'invalid']);
        }
    }
}
