<?php

declare(strict_types=1);

namespace Tests\Support\Members;

use Openbalans\Core\Actions\Members\Role;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Administrations\WriteAccess;
use Openbalans\Core\Models\Administration;
use Openbalans\Core\Models\Membership;
use Openbalans\Core\Models\User;

/** Invented people. */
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
