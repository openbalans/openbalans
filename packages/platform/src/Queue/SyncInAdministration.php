<?php

declare(strict_types=1);

namespace Openbalans\Platform\Queue;

use Illuminate\Queue\Connectors\ConnectorInterface;
use Illuminate\Queue\SyncQueue;

/** Laravel makes the payload of a synchronous job at the commit, when another administration can be current. */
final class SyncInAdministration extends SyncQueue implements ConnectorInterface
{
    /** @param  array<mixed>  $config */
    public function connect(array $config): self
    {
        return new self((bool) ($config['after_commit'] ?? false));
    }

    public function push($job, $data = '', $queue = null): int
    {
        if (! $this->shouldDispatchAfterCommit($job)) {
            parent::push($job, $data, $queue);

            return 0;
        }

        $context = app(JobContext::class)->capture();
        $this->registerRollbackCallbacksForJobsThatDispatchAfterCommit($job);

        $this->container->make('db.transactions')->addCallback(
            fn () => app(JobContext::class)->during($context, fn () => $this->executeJob($job, $data, $queue)),
        );

        return 0;
    }
}
