<?php

declare(strict_types=1);

namespace Openbalans\Platform\Queue;

use Illuminate\Queue\Console\RetryCommand;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Openbalans\Platform\Administrations\NoCurrentAdministration;
use stdClass;
use Throwable;

/** Laravel restores the models of a failed job before queueing it again, which needs its administration. */
final class RetryInAdministration extends RetryCommand
{
    /**
     * Leaves out jobs that cannot be restored, because Laravel would stop there or forget them.
     *
     * @return list<int|string>
     */
    protected function getJobIds(): array
    {
        /** @var array<int|string> $ids */
        $ids = parent::getJobIds();

        return array_values(array_filter($ids, $this->hasAdministration(...)));
    }

    /** @param  stdClass&object{payload: string}  $job */
    protected function retryJob($job): void
    {
        app(JobContext::class)->during($job->payload, fn () => parent::retryJob($job));
    }

    private function hasAdministration(int|string $id): bool
    {
        $payload = data_get(app(FailedJobProviderInterface::class)->find($id), 'payload');

        if (! is_string($payload)) {
            return true;
        }

        try {
            app(JobContext::class)->during($payload, fn () => $this->refreshRetryUntil($payload));
        } catch (NoCurrentAdministration) {
            $this->components->error("Failed job {$id} has no administration and cannot be retried.");

            return false;
        } catch (Throwable) {
            // Laravel reports any other problem itself.
        }

        return true;
    }
}
