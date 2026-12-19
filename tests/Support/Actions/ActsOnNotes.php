<?php

declare(strict_types=1);

namespace Tests\Support\Actions;

use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Runner\Permissions;
use stdClass;
use Tests\Support\Administrations\UsesNotes;

trait ActsOnNotes
{
    use UsesNotes;

    protected function grant(Permission ...$permissions): void
    {
        app()->instance(Permissions::class, new FixedPermissions(array_values($permissions)));
    }

    /**
     * @param  class-string  $action
     * @param  array<mixed>  $input
     */
    protected function act(
        string $action,
        array $input,
        ?string $reason = null,
        EntryPoint $entryPoint = EntryPoint::Screen,
        Requester $requester = new Requester(RequesterKind::User, '1'),
    ): mixed {
        return app(Entrance::class)->enter(
            $entryPoint, $requester, $this->a->id, fn (): mixed => app(Runner::class)->run($action, $input, $reason),
        );
    }

    protected function probe(Closure $work): void
    {
        app()->instance('probe', $work);
    }

    protected function refusal(Closure $callback): Refused
    {
        try {
            $callback();
        } catch (Refused $refused) {
            return $refused;
        }

        $this->fail('The action was not refused.');
    }

    /** @return Collection<int, stdClass> */
    protected function logged(): Collection
    {
        return DB::table('action_log')->orderBy('id')->get();
    }

    protected function bodyOfA(): string
    {
        return (string) DB::table('notes')->where('id', $this->noteOfA->id)->value('body');
    }
}
