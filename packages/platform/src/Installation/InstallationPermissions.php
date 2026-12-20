<?php

declare(strict_types=1);

namespace Openbalans\Platform\Installation;

use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Models\Installation;
use Openbalans\Platform\Models\User;

/** Who may do what outside an administration (SEC-5). API keys and AI get nothing. */
final readonly class InstallationPermissions
{
    /** For whoever can reach the server, because nobody in the app may do this. */
    private const array SYSTEM = ['administrations.assign_owner', 'administrations.preview_owner', 'installation.start'];

    /** @param  list<string>  $guest  names of the only actions without signing in */
    public function __construct(private InstallationRights $rights, private array $guest = ['sign_in.start_passkey', 'sign_in.with_passkey', 'sign_in.with_password']) {}

    public function allows(Requester $requester, Operation $operation): bool
    {
        if ($requester->onBehalfOf instanceof Requester) {
            return false;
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

        // Somebody may be taking the right away right now. Asked after the first check, so nobody without it takes a lock.
        Installation::lock();

        return $this->rights->holds($user, $right, isFinal: true);
    }
}
