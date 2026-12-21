<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Users;

use Openbalans\Core\Actions\Administrations\Person;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Installation\InstallationRights;
use Openbalans\Core\Models\User;

/**
 * Everybody with an account, a page at a time.
 *
 * @implements Action<ListUsersInput, UserList>
 */
#[Operation('users.list', Permission::Read, scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation)]
final readonly class ListUsers implements Action
{
    private const int PAGE = 50;

    public function __construct(private InstallationRights $rights) {}

    protected function handle(ListUsersInput $input, Changes $changes): UserList
    {
        $changes->of('installation', 1);
        $found = User::query()->where('id', '>', $input->after ?? 0)->orderBy('id')->limit(self::PAGE + 1)->get();
        $page = $found->take(self::PAGE);
        $rights = $this->rights->of(array_values($page->map(fn (User $user): int => $user->id)->all()));
        $inviters = User::query()->findMany($page->map(fn (User $user): ?int => $user->invited_by)->filter()->unique()->all())->keyBy('id');
        $summaries = [];

        foreach ($page as $user) {
            $inviter = $inviters->get($user->invited_by ?? 0);
            $summaries[] = new UserSummary(
                $user->id, $user->name, $user->email,
                in_array(InstallationRight::CreateAdministrations, $rights[$user->id] ?? [], true),
                in_array(InstallationRight::ManageInstallation, $rights[$user->id] ?? [], true),
                $user->blocked_at !== null,
                $inviter instanceof User ? new Person($inviter->id, $inviter->name) : null,
            );
        }

        return new UserList($summaries, $found->count() > self::PAGE ? $page->last()?->id : null);
    }
}
