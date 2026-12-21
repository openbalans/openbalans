<?php

declare(strict_types=1);

namespace Openbalans\Core\Members;

use Openbalans\Core\Actions\Members\Role;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Installation\InstallationPermissions;
use Openbalans\Core\Models\Membership;
use Openbalans\Core\Models\User;
use Openbalans\Core\Runner\Permissions;

/** Reads the role again for every action, so a change applies from the next call on (SEC-5). */
final readonly class RolePermissions implements Permissions
{
    public function __construct(private CurrentAdministration $administration, private Access $access, private InstallationPermissions $installation) {}

    public function allows(Requester $requester, ?int $administration, Operation $operation): bool
    {
        if ($administration === null || $operation->scope !== Scope::Administration) {
            return $administration === null && $this->installation->allows($requester, $operation);
        }

        // Only people who ask for themselves. API keys, AI and the system get nothing until they have limits of their own (MCP-2).
        $user = $requester->user();

        if ($user === null || ! User::mayAct($user)) {
            return false;
        }

        $membership = $this->administration->run($administration, fn (): ?Membership => Membership::query()->where('user_id', $user)->first());

        if (! $this->grants($membership, $operation)) {
            return false;
        }

        // Another owner may be taking this role away right now. Asked after the first check, so nobody without access takes a lock.
        return ! $operation->needsOwner || $this->grants($this->access->lock($administration, $user), $operation);
    }

    private function grants(?Membership $membership, Operation $operation): bool
    {
        return $membership instanceof Membership
            && $membership->isActive()
            && in_array($operation->permission, $membership->role->permissions(), true)
            && (! $operation->needsOwner || $membership->role === Role::Owner);
    }
}
