<?php

declare(strict_types=1);

namespace Tests\Support\Actions\EntryPoints;

use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;

final class JobFixture implements EntryPointFixture
{
    public function entryPoint(): EntryPoint
    {
        return EntryPoint::Job;
    }

    public function send(ProvenCall $call): array
    {
        // Dispatched from a screen, so the entry point has to come from the queue itself.
        app(Entrance::class)->enter(EntryPoint::Screen, $call->requester, $call->administration, function () use ($call): void {
            // The proof rolls its own transaction back, so a job that waits for a commit would never run.
            dispatch(new ActInJob($call))->onConnection('sync')->beforeCommit();
        });

        return ActInJob::$answer;
    }
}
