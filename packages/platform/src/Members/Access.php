<?php

declare(strict_types=1);

namespace Openbalans\Platform\Members;

use Illuminate\Support\Facades\DB;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Models\Membership;

/**
 * The only class that looks outside the current administration (DATA-1): always for one given user, and with plain values back.
 * It helps to choose an administration. What the user may do there is asked again for every action, see RolePermissions.
 */
final class Access
{
    /** @return array<int, Role> the role now, by administration */
    public function of(int $user): array
    {
        $rows = DB::table('memberships')->where('user_id', $user)->orderBy('administration_id')->get()->all();
        $roles = [];

        foreach (Membership::hydrate($rows) as $membership) {
            if ($membership->isActive()) {
                $roles[$membership->administration_id] = $membership->role;
            }
        }

        return $roles;
    }
}
