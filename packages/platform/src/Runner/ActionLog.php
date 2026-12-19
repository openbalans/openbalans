<?php

declare(strict_types=1);

namespace Openbalans\Platform\Runner;

use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Administrations\WriteAccess;
use Openbalans\Platform\Models\LoggedAction;
use Openbalans\Platform\Transaction;
use RuntimeException;
use Throwable;

/** Writes who did what (AUD-1). A refused or failed call is logged without its input, reason and error message (SEC-12). */
final readonly class ActionLog
{
    public function __construct(private CurrentAdministration $administration, private WriteAccess $access) {}

    public function succeeded(Call $call, Changes $changes, ?string $reason): void
    {
        [$type, $id] = $changes->subject();

        $this->write($call, 'succeeded', [
            'subject_type' => $type,
            'subject_id' => $id,
            'changes' => $changes->values() ?: null,
            'reason' => $reason,
        ]);
    }

    /** @param  list<array{Call, Throwable}>  $problems */
    public function problems(array $problems): void
    {
        foreach ($problems as [$call, $problem]) {
            $this->write($call, $problem instanceof Refused ? 'refused' : 'failed', [
                'refusal' => $problem instanceof Refused ? $problem->refusal : null,
            ]);
        }
    }

    /**
     * Everything was undone already, so a log that cannot be written must not hide why.
     *
     * @param  list<array{Call, Throwable}>  $problems
     */
    public function problemsAfterRollback(array $problems): void
    {
        try {
            Transaction::run(fn () => $this->problems($problems), 3);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** Asks the connection that writes, because a replica can be behind. Throws when the database does not answer. */
    public function isCommitted(Call $call): bool
    {
        return $this->administration->run($call->administration, fn (): bool => LoggedAction::query()
            ->useWritePdo()
            ->where('call_id', $call->id)
            ->where('result', 'succeeded')
            ->exists());
    }

    /** @param  array<string, mixed>  $values */
    private function write(Call $call, string $result, array $values): void
    {
        // Otherwise the entry could be stored on its own, as proof of work that was undone.
        Transaction::ensureIntact();
        $action = $call->definition->operation->name;

        try {
            $this->administration->run($call->administration, fn (): LoggedAction => $this->access->during(true, fn (): LoggedAction => LoggedAction::query()->create([
                'call_id' => $call->id,
                'correlation_id' => $call->correlationId,
                'requester' => $call->requester?->__toString(),
                'on_behalf_of' => $call->requester?->onBehalfOf?->__toString(),
                'entry_point' => $call->entryPoint?->value,
                'action' => $action,
                'result' => $result,
                'occurred_at' => $call->at,
                ...$values,
            ])));
        } catch (Throwable $exception) {
            // Databases repeat values in their messages, so only a lock, which is tried again, passes unchanged (SEC-12).
            throw Transaction::isLock($exception) ? $exception : new RuntimeException(
                "The log entry of {$action} could not be written: ".$exception::class.", code {$exception->getCode()}.",
            );
        }
    }
}
