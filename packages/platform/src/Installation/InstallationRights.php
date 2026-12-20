<?php

declare(strict_types=1);

namespace Openbalans\Platform\Installation;

use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Installation\InstallationRefusal;
use Openbalans\Platform\Actions\Users\RightOutput;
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

    /**
     * For a page of a list.
     *
     * @param  list<int>  $users
     * @return array<int, list<InstallationRight>> by user, only those with a right
     */
    public function of(array $users): array
    {
        $rights = [];

        foreach (GrantedRight::query()->whereIn('user_id', $users)->get() as $granted) {
            $rights[$granted->user_id][] = $granted->right;
        }

        return $rights;
    }

    /** Before taking the right away from this person, or blocking them. Lock the installation first. */
    public function refuseLastAdministrator(int $user): void
    {
        if (! $this->hasAdministrator(except: $user, isFinal: true)) {
            throw new Refused(InstallationRefusal::LAST_ADMINISTRATOR);
        }
    }

    public function describe(int $user): RightOutput
    {
        return new RightOutput(
            $user, $this->holds($user, InstallationRight::CreateAdministrations), $this->holds($user, InstallationRight::ManageInstallation),
        );
    }

    /**
     * One who is not blocked, because others cannot do anything.
     *
     * @param  int|null  $except  somebody who does not count
     */
    public function hasAdministrator(?int $except = null, bool $isFinal = false): bool
    {
        $query = GrantedRight::query()->where('right', InstallationRight::ManageInstallation)->where('user_id', '!=', $except ?? 0)
            ->whereIn('user_id', User::query()->whereNull('blocked_at')->select('id'));

        return ($isFinal ? $query->lockForUpdate() : $query)->first() !== null;
    }

    /** Tells whether the user had the right before. */
    public function grant(int $user, InstallationRight $right, ?int $grantedBy): bool
    {
        $this->writes->check();
        Installation::lock();
        $hadRight = $this->holds($user, $right, isFinal: true);

        if (! $hadRight) {
            GrantedRight::query()->create(['user_id' => $user, 'right' => $right, 'granted_by' => $grantedBy]);
        }

        return $hadRight;
    }

    /** Tells whether the user had the right before. The lock keeps two grants from storing it twice, and two administrators from stepping down together. */
    public function set(int $user, InstallationRight $right, bool $isGranted): bool
    {
        User::query()->findOrFail($user);

        if ($isGranted) {
            return $this->grant($user, $right, $this->user->find());
        }

        $this->writes->check();
        Installation::lock();
        $hadRight = $this->holds($user, $right, isFinal: true);

        if ($hadRight) {
            if ($right === InstallationRight::ManageInstallation) {
                $this->refuseLastAdministrator($user);
            }

            GrantedRight::query()->where('user_id', $user)->where('right', $right)->delete();
        }

        return $hadRight;
    }
}
