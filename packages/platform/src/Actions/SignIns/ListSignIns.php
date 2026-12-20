<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\SignIns;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\NoInput;
use Openbalans\Platform\Members\CurrentUser;
use Openbalans\Platform\Models\SignIn;
use Openbalans\Platform\SignIns\SignIns;

/**
 * Where the person who asks is signed in, the newest first.
 *
 * @implements Action<NoInput, SignInList>
 */
#[Operation('sign_in.list', Permission::Read, scope: Scope::Account)]
final readonly class ListSignIns implements Action
{
    public function __construct(private SignIns $signIns, private CurrentUser $user) {}

    protected function handle(NoInput $input, Changes $changes): SignInList
    {
        $changes->of('user', $this->user->id());

        return new SignInList(array_map($this->describe(...), $this->signIns->all()));
    }

    private function describe(SignIn $signIn): SignInSummary
    {
        return new SignInSummary(
            $signIn->id, $this->signIns->isCurrent($signIn), $signIn->method, $signIn->ip, $signIn->device,
            $signIn->created_at->toIso8601ZuluString(), $signIn->last_seen_at->toIso8601ZuluString(),
        );
    }
}
