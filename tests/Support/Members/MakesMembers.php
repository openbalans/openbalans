<?php

declare(strict_types=1);

namespace Tests\Support\Members;

use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Administrations\WriteAccess;
use Openbalans\Platform\Models\Administration;
use Openbalans\Platform\Models\Membership;
use Openbalans\Platform\Models\User;

/** Invented people, written without an action because inviting does not exist yet. */
trait MakesMembers
{
    protected function person(string $name): User
    {
        return User::query()->create(['name' => $name, 'email' => strtolower($name).'@example.org']);
    }

    /** @param  array<string, mixed>  $values */
    protected function enroll(Administration $administration, User $user, Role $role, array $values = []): Membership
    {
        return app(CurrentAdministration::class)->run($administration->id, fn (): Membership => app(WriteAccess::class)->during(
            true, fn (): Membership => Membership::query()->create(['user_id' => $user->id, 'role' => $role, ...$values]),
        ));
    }
}
