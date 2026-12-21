<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Administrations;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Members\Access;
use Openbalans\Core\Members\Members;
use Openbalans\Core\Models\Administration;
use Openbalans\Core\Models\User;

/**
 * What AssignOwner will do, to look at before confirming. Without an installation right, so only the system can run it.
 *
 * @implements Action<OwnerInput, OwnerPreview>
 */
#[Operation('administrations.preview_owner', Permission::Read, scope: Scope::Installation)]
final readonly class PreviewOwner implements Action
{
    public function __construct(private Access $access, private Members $members) {}

    protected function handle(OwnerInput $input, Changes $changes): OwnerPreview
    {
        $administration = Administration::query()->findOrFail($input->administration);
        $changes->of('administration', $administration->id);
        $user = $this->members->account($input->email);
        $inviter = User::query()->find($user->invited_by ?? 0);
        $owners = $this->access->overview([$administration->id])[$administration->id]['owners'] ?? [];

        return new OwnerPreview(
            $administration->name,
            array_values(User::query()->whereKey(array_keys($owners))->orderBy('id')->get()
                ->map(fn (User $owner): CurrentOwner => new CurrentOwner($owner->id, $owner->name, ! $owners[$owner->id]))->all()),
            new Person($user->id, $user->name),
            $user->created_at->format('Y-m-d'),
            $inviter instanceof User ? new Person($inviter->id, $inviter->name) : null,
        );
    }
}
