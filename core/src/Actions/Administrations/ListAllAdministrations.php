<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Administrations;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Members\Access;
use Openbalans\Core\Models\Administration;
use Openbalans\Core\Models\User;

/** @implements Action<ListAllInput, AdministrationList> */
#[Operation('administrations.list_all', Permission::Read, scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation)]
final readonly class ListAllAdministrations implements Action
{
    private const int PAGE = 50;

    public function __construct(private Access $access) {}

    protected function handle(ListAllInput $input, Changes $changes): AdministrationList
    {
        $changes->of('installation', 1);
        $found = Administration::query()->where('id', '>', $input->after ?? 0)->orderBy('id')->limit(self::PAGE + 1)->get();
        $page = $found->take(self::PAGE);
        $overview = $this->access->overview(array_values($page->map(fn (Administration $administration): int => $administration->id)->all()));
        $owners = array_map(fn (array $row): array => array_keys(array_filter($row['owners'])), $overview);
        $users = User::query()->findMany(array_merge(...$owners));
        $summaries = [];

        foreach ($page as $administration) {
            $summaries[] = new AdministrationSummary(
                $administration->id,
                $administration->name,
                array_values($users->only($owners[$administration->id] ?? [])->map(fn (User $owner): string => $owner->name)->all()),
                $overview[$administration->id]['members'] ?? 0,
            );
        }

        return new AdministrationList($summaries, $found->count() > self::PAGE ? $page->last()?->id : null);
    }
}
