<?php

declare(strict_types=1);

namespace Openbalans\Core\Installation;

use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Models\Installation;
use Openbalans\Core\Models\User;

/** Who may do what outside an administration (SEC-5). API keys and AI get nothing. */
final readonly class InstallationPermissions
{
    /** For whoever can reach the server, because nobody in the app may do this. */
    private const array SYSTEM = [
        'administrations.assign_owner', 'administrations.preview_owner', 'installation.start', 'users.preview_recovery', 'users.start_recovery',
        // Until there are screens for it, and for whoever installs an extension on the server (ADR-0017).
        'extensions.disable', 'extensions.enable', 'extensions.list', 'extensions.view',
        // Until the screen to connect an agent exists (ADR-0018).
        'agents.preview_person',
    ];

    /** For whoever can reach the server, as the person named in the command, who must be allowed it too (ADR-0018). */
    private const array SYSTEM_FOR_PERSON = ['agents.connect', 'agents.disconnect'];

    /**
     * Proving who you are, and what somebody with a link has to do before they can. And revoking the grant of a token
     * that came again, which only one who has that token can ask (ADR-0021).
     */
    private const array GUEST = [
        'agents.revoke_reused', 'invitations.accept_as_new', 'invitations.open', 'invitations.start_app', 'invitations.start_passkey',
        'sign_in.start_passkey', 'sign_in.with_passkey', 'sign_in.with_password',
        'users.open_recovery', 'users.recover', 'users.start_recovery_app', 'users.start_recovery_passkey',
    ];

    /** @param  list<string>  $guest  names of the only actions without signing in */
    public function __construct(private InstallationRights $rights, private array $guest = self::GUEST) {}

    public function allows(Requester $requester, Operation $operation): bool
    {
        if ($requester->onBehalfOf instanceof Requester) {
            return $requester->kind === RequesterKind::System && $requester->onBehalfOf->kind === RequesterKind::User
                && $operation->scope === Scope::Account && in_array($operation->name, self::SYSTEM_FOR_PERSON, true)
                && $this->allowsUser($requester->onBehalfOf->user(), $operation);
        }

        return match ($requester->kind) {
            RequesterKind::Guest => in_array($operation->name, $this->guest, true),
            RequesterKind::System => in_array($operation->name, self::SYSTEM, true),
            RequesterKind::User => $this->allowsUser($requester->user(), $operation),
            RequesterKind::ApiKey, RequesterKind::Ai => false,
        };
    }

    private function allowsUser(?int $user, Operation $operation): bool
    {
        if ($user === null || ! User::mayAct($user)) {
            return false;
        }

        if ($operation->scope === Scope::Account) {
            return true;
        }

        $right = $operation->installationRight;

        if (! $right instanceof InstallationRight || ! $this->rights->holds($user, $right)) {
            return false;
        }

        if ($operation->permission === Permission::Read) {
            return true;
        }

        // Somebody may be blocking this person or taking the right away right now. Asked after the first check, so nobody without it takes a lock.
        Installation::lock();

        return User::mayAct($user) && $this->rights->holds($user, $right, isFinal: true);
    }
}
