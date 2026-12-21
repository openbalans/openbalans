<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\SignIns;

use Openbalans\Core\Actions\NoInput;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Members\CurrentUser;
use Openbalans\Core\Models\SignIn;
use Openbalans\Core\SignIns\SignIns;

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
