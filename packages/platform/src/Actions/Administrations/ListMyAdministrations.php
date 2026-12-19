<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Administrations;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\NoInput;
use Openbalans\Platform\Members\Access;
use Openbalans\Platform\Members\CurrentUser;
use Openbalans\Platform\Models\Administration;

/**
 * The administrations that the person can open now.
 *
 * @implements Action<NoInput, MyAdministrations>
 */
#[Operation('administrations.list_mine', Permission::Read, scope: Scope::Account)]
final readonly class ListMyAdministrations implements Action
{
    public function __construct(private Access $access, private CurrentUser $user) {}

    protected function handle(NoInput $input, Changes $changes): MyAdministrations
    {
        $user = $this->user->id();
        $changes->of('user', $user);
        $roles = $this->access->of($user);

        return new MyAdministrations(array_values(Administration::query()->whereKey(array_keys($roles))->orderBy('id')->get()
            ->map(fn (Administration $administration): MyAdministration => new MyAdministration($administration->id, $administration->name, $roles[$administration->id]))
            ->all()));
    }
}
