<?php

declare(strict_types=1);

namespace Example\Ping\Actions;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;

/** @implements Action<PingInput, Pong> */
#[Operation('ping.read', Permission::Read)]
final readonly class Ping implements Action
{
    protected function handle(PingInput $input, Changes $changes): Pong
    {
        $changes->of('ping', $input->number);

        return new Pong($input->number);
    }
}
