<?php

declare(strict_types=1);

namespace Openbalans\Platform\Installation;

use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Accounts\RightOutput;
use Openbalans\Platform\Actions\Installation\InstallationRefusal;
use Openbalans\Platform\Administrations\WriteAccess;
use Openbalans\Platform\Members\CurrentUser;
use Openbalans\Platform\Models\GrantedRight;
use Openbalans\Platform\Models\Installation;
use Openbalans\Platform\Models\User;

final readonly class InstallationRights
{
    public function __construct(private CurrentUser $user, private WriteAccess $writes) {}

    /** @param  bool  $isFinal  waits for somebody who is changing this right, so the answer holds until the end of the action */
    public function holds(int $user, InstallationRight $right, bool $isFinal = false): bool
    {
        $query = GrantedRight::query()->where('user_id', $user)->where('right', $right);

        return ($isFinal ? $query->lockForUpdate() : $query)->first() !== null;
    }

    public function describe(int $user): RightOutput
    {
        return new RightOutput(
            $user, $this->holds($user, InstallationRight::CreateAdministrations), $this->holds($user, InstallationRight::ManageInstallation),
        );
    }

    /** @param  int|null  $except  somebody who does not count */
    public function hasAdministrator(?int $except = null, bool $isFinal = false): bool
    {
        $query = GrantedRight::query()->where('right', InstallationRight::ManageInstallation)->where('user_id', '!=', $except ?? 0);

        return ($isFinal ? $query->lockForUpdate() : $query)->first() !== null;
    }

    /** Tells whether the user had the right before. The lock keeps two grants from storing it twice, and two administrators from stepping down together. */
    public function set(int $user, InstallationRight $right, bool $isGranted): bool
    {
        $this->writes->check();
        Installation::lock();
        User::query()->findOrFail($user);
        $hadRight = $this->holds($user, $right, isFinal: true);

        if ($isGranted && ! $hadRight) {
            GrantedRight::query()->create(['user_id' => $user, 'right' => $right, 'granted_by' => $this->user->find()]);
        }

        if (! $isGranted && $hadRight) {
            if ($right === InstallationRight::ManageInstallation && ! $this->hasAdministrator(except: $user, isFinal: true)) {
                throw new Refused(InstallationRefusal::LAST_ADMINISTRATOR);
            }

            GrantedRight::query()->where('user_id', $user)->where('right', $right)->delete();
        }

        return $hadRight;
    }
}
