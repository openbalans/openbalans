<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Actions\Administrations\Person;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Members\Members;
use Openbalans\Core\Models\User;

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
