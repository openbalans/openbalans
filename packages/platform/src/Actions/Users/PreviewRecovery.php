<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Users;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\Administrations\Person;
use Openbalans\Platform\Members\Members;
use Openbalans\Platform\Models\User;

/**
 * Whose account StartRecovery is about, to look at before confirming. Without an installation right, so only the system can run it.
 *
 * @implements Action<RecoveryInput, RecoveryPreview>
 */
#[Operation('users.preview_recovery', Permission::Read, scope: Scope::Installation)]
final readonly class PreviewRecovery implements Action
{
    public function __construct(private Members $members) {}

    protected function handle(RecoveryInput $input, Changes $changes): RecoveryPreview
    {
        $user = $this->members->account($input->email);
        $inviter = User::query()->find($user->invited_by ?? 0);
        $changes->of('user', $user->id);

        return new RecoveryPreview(new Person($user->id, $user->name), $user->created_at->format('Y-m-d'), $inviter instanceof User ? new Person($inviter->id, $inviter->name) : null);
    }
}
