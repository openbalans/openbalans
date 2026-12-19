<?php

declare(strict_types=1);

namespace Tests\Support\Members;

use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Models\User;
use Openbalans\Platform\Runner\FreshSignIn;
use Tests\Support\Actions\ActsOnNotes;

/** Anna owns administration A. Bram is bookkeeper, Cas preparer and Dina viewer in A. */
trait HasMembers
{
    use ActsOnNotes;
    use MakesMembers;

    protected User $anna;

    protected User $bram;

    protected User $cas;

    protected User $dina;

    protected function setUpMembers(): void
    {
        foreach (['Anna' => Role::Owner, 'Bram' => Role::Bookkeeper, 'Cas' => Role::Preparer, 'Dina' => Role::Viewer] as $name => $role) {
            $this->{strtolower($name)} = $this->person($name);
            $this->enroll($this->a, $this->{strtolower($name)}, $role);
        }
    }

    protected function signInFreshly(): void
    {
        app()->instance(FreshSignIn::class, new AlwaysFresh);
    }

    /**
     * With the real permissions.
     *
     * @param  class-string  $action
     * @param  array<mixed>  $input
     */
    protected function ask(User|Requester $who, string $action, array $input = [], EntryPoint $entryPoint = EntryPoint::Screen, ?int $administration = null): mixed
    {
        $requester = $who instanceof User ? new Requester(RequesterKind::User, (string) $who->id) : $who;

        return app(Entrance::class)->enter(
            $entryPoint, $requester, $administration ?? $this->a->id, fn (): mixed => app(Runner::class)->run($action, $input, 'Invented reason'),
        );
    }

    /** Reads around the model, to see what is really stored. */
    protected function storedRole(User $user, ?int $administration = null): ?string
    {
        return DB::table('memberships')->where('administration_id', $administration ?? $this->a->id)->where('user_id', $user->id)->value('role');
    }
}
