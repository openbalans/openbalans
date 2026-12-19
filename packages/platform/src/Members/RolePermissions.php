<?php

declare(strict_types=1);

namespace Openbalans\Platform\Members;

use Openbalans\Contracts\Actions\Operation;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Models\Membership;
use Openbalans\Platform\Runner\Permissions;

/** Reads the role again for every action, so a change applies from the next call on (SEC-5). */
final readonly class RolePermissions implements Permissions
{
    public function __construct(private CurrentAdministration $administration, private Members $members) {}

    public function allows(Requester $requester, int $administration, Operation $operation): bool
    {
        $user = $this->user($requester);

        if ($user === null) {
            return false;
        }

        $membership = $this->administration->run($administration, fn (): ?Membership => Membership::query()->where('user_id', $user)->first());

        if (! $this->grants($membership, $operation)) {
            return false;
        }

        // Another owner may be taking this role away right now. Asked after the first check, so nobody without access takes a lock.
        return ! $operation->needsOwner || $this->grants($this->members->lock($administration, $user), $operation);
    }

    private function grants(?Membership $membership, Operation $operation): bool
    {
        return $membership instanceof Membership
            && $membership->isActive()
            && in_array($operation->permission, $membership->role->permissions(), true)
            && (! $operation->needsOwner || $membership->role === Role::Owner);
    }

    /** Only people who ask for themselves. API keys, AI and the system get nothing until they have limits of their own (MCP-2). */
    private function user(Requester $requester): ?int
    {
        $isPerson = $requester->kind === RequesterKind::User && ! $requester->onBehalfOf instanceof Requester;

        // One spelling per user, so the log always names the same requester.
        return $isPerson && (string) (int) $requester->id === $requester->id ? (int) $requester->id : null;
    }
}
