<?php

declare(strict_types=1);

namespace Tests\Support\Installation;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Models\GrantedRight;
use Openbalans\Platform\Models\User;
use stdClass;
use Tests\Support\Members\HasMembers;

require_once __DIR__.'/probes.php';

/** Eva has both installation rights and no membership. Anna owns administration A, see HasMembers. */
trait HasInstallation
{
    use HasMembers;

    protected User $eva;

    protected function setUpInstallation(): void
    {
        $this->setUpMembers();
        $this->signInFreshly();
        $this->eva = $this->person('Eva');

        foreach (InstallationRight::cases() as $right) {
            $this->give($this->eva, $right);
        }
    }

    protected function give(User $user, InstallationRight $right): void
    {
        GrantedRight::query()->create(['user_id' => $user->id, 'right' => $right]);
    }

    /**
     * Outside every administration, with the real permissions.
     *
     * @param  class-string  $action
     * @param  array<mixed>  $input
     */
    protected function askOutside(User|Requester $who, string $action, array $input = [], EntryPoint $entryPoint = EntryPoint::Screen, ?string $reason = null): mixed
    {
        $requester = $who instanceof User ? new Requester(RequesterKind::User, (string) $who->id) : $who;

        return app(Entrance::class)->enterInstallation($entryPoint, $requester, fn (): mixed => app(Runner::class)->run($action, $input, $reason));
    }

    protected function command(): Requester
    {
        return new Requester(RequesterKind::System, 'command');
    }

    protected function guest(): Requester
    {
        return new Requester(RequesterKind::Guest, 'guest');
    }

    /** The list of actions for a guest is empty until signing in exists. */
    protected function allowGuests(): void
    {
        GuestActions::allow(app(), ['probes.guest', 'probes.use_link']);
    }

    /** @return Collection<int, stdClass> */
    protected function securityLog(): Collection
    {
        return DB::table('security_log')->orderBy('id')->get();
    }
}
