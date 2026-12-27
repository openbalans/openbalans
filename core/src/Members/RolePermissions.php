<?php

declare(strict_types=1);

namespace Openbalans\Core\Members;

use Openbalans\Core\Actions\Members\Role;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Agents\AgentConnections;
use Openbalans\Core\Agents\AgentTools;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Installation\InstallationPermissions;
use Openbalans\Core\Models\Membership;
use Openbalans\Core\Models\User;
use Openbalans\Core\Runner\Permissions;

/** Reads the role again for every action, so a change applies from the next call on (SEC-5). */
final readonly class RolePermissions implements Permissions
{
    public function __construct(private CurrentAdministration $administration, private Access $access, private InstallationPermissions $installation, private AgentConnections $connections, private AgentTools $tools) {}

    public function allows(Requester $requester, ?int $administration, Operation $operation): bool
    {
        if ($administration === null || $operation->scope !== Scope::Administration) {
            return $administration === null && $this->installation->allows($requester, $operation);
        }

        // People who ask for themselves, and AI within what its connection grants (MCP-2). API keys and the system get nothing until they have limits of their own.
        $user = $requester->kind === RequesterKind::Ai ? $this->agent($requester, $administration, $operation) : $requester->user();

        if ($user === null || ! User::mayAct($user)) {
            return false;
        }

        $membership = $this->administration->run($administration, fn (): ?Membership => Membership::query()->where('user_id', $user)->first());

        if (! $this->grants($membership, $operation)) {
            return false;
        }

        // An owner turned on proposing, and it lapses while the person is no owner (MCP-2).
        if ($requester->kind === RequesterKind::Ai && $operation->permission !== Permission::Read && $membership?->role !== Role::Owner) {
            return false;
        }

        // Another owner may be taking this role away right now. Asked after the first check, so nobody without access takes a lock.
        return ! $operation->needsOwner || $this->grants($this->access->lock($administration, $user), $operation);
    }

    /**
     * The person behind the AI, when its connection grants this and it is a tool for agents (MCP-6); what that person may
     * do now still counts (ADR-0007).
     */
    private function agent(Requester $requester, int $administration, Operation $operation): ?int
    {
        $isGranted = ! $operation->needsOwner && in_array($operation->name, $this->tools->names(), true)
            && in_array($operation->permission, $this->connections->grants($requester, $administration), true);

        return $isGranted ? $requester->onBehalfOf?->user() : null;
    }

    private function grants(?Membership $membership, Operation $operation): bool
    {
        return $membership instanceof Membership
            && $membership->isActive()
            && in_array($operation->permission, $membership->role->permissions(), true)
            && (! $operation->needsOwner || $membership->role === Role::Owner);
    }
}
