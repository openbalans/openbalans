<?php

declare(strict_types=1);

namespace Openbalans\Platform\Runner;

use Carbon\CarbonImmutable;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Installation\SecurityEventKind;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Administrations\WriteAccess;
use Openbalans\Platform\Models\Administration;
use Openbalans\Platform\Models\LoggedAction;
use Openbalans\Platform\Models\SecurityEvent;
use Openbalans\Platform\Transaction;
use RuntimeException;
use Throwable;

/**
 * Writes who did what (AUD-1): in the action log of the administration, or in the security log when there is none.
 * A refused or failed call is logged without its input, reason and error message (SEC-12).
 */
final readonly class ActionLog
{
    private const string UNKNOWN_ADMINISTRATION = 'unknown_administration';

    public function __construct(private CurrentAdministration $administration, private WriteAccess $access) {}

    public function succeeded(Call $call, Changes $changes, ?string $reason): void
    {
        [$type, $id] = $changes->subject();

        $this->write($call, 'succeeded', [
            'subject_type' => $type,
            'subject_id' => $id,
            ...BankAccountMask::in(['changes' => $changes->values() ?: null, 'reason' => $reason]),
        ]);
    }

    /**
     * @param  list<array{Call, Throwable}>  $problems
     * @param  bool  $isUnknown  their administration does not exist
     */
    public function problems(array $problems, bool $isUnknown = false): void
    {
        foreach ($problems as [$call, $problem]) {
            $this->write($call, $problem instanceof Refused ? 'refused' : 'failed', [
                'refusal' => $problem instanceof Refused ? $problem->refusal : null,
                ...($isUnknown ? ['subject_type' => 'administration', 'subject_id' => (string) $call->administration, 'outcome' => self::UNKNOWN_ADMINISTRATION] : []),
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
            $this->problemsElsewhere($problems, $exception);
        }
    }

    /**
     * The action log only takes administrations that exist, so other calls go to the security log. The caller is told nothing.
     *
     * @param  list<array{Call, Throwable}>  $problems  all of one administration
     */
    private function problemsElsewhere(array $problems, Throwable $exception): void
    {
        $administration = $problems[0][0]->administration ?? null;

        try {
            if ($administration !== null && ! Administration::query()->whereKey($administration)->exists()) {
                Transaction::run(fn () => $this->problems($problems, isUnknown: true), 3);

                return;
            }
        } catch (Throwable $second) {
            report($second);
        }

        report($exception);
    }

    /** Asks the connection that writes, because a replica can be behind. Throws when the database does not answer. */
    public function isCommitted(Call $call): bool
    {
        if ($call->administration === null) {
            return SecurityEvent::query()->useWritePdo()->where('call_id', $call->id)->where('result', 'succeeded')->exists();
        }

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
        $values = [
            'call_id' => $call->id,
            'correlation_id' => $call->correlationId,
            'requester' => $call->requester?->__toString(),
            'on_behalf_of' => $call->requester?->onBehalfOf?->__toString(),
            'entry_point' => $call->entryPoint?->value,
            'action' => $action,
            'result' => $result,
            'occurred_at' => $call->at,
            ...$values,
        ];

        try {
            $call->administration === null || isset($values['outcome'])
                ? SecurityEvent::query()->create([...$values, 'kind' => SecurityEventKind::Access, 'delete_after' => $this->deleteAfter($call, $result)])
                : $this->administration->run($call->administration, fn (): LoggedAction => $this->access->during(true, fn (): LoggedAction => LoggedAction::query()->create($values)));
        } catch (Throwable $exception) {
            // Databases repeat values in their messages, so only a lock, which is tried again, passes unchanged (SEC-12).
            throw Transaction::isLock($exception) ? $exception : new RuntimeException(
                "The log entry of {$action} could not be written: ".$exception::class.", code {$exception->getCode()}.",
            );
        }
    }

    /** What changed shows later who had access, so it stays until somebody knows when that ended. The rest goes after a year. */
    private function deleteAfter(Call $call, string $result): ?CarbonImmutable
    {
        $hasChanged = $result === 'succeeded' && $call->definition->operation->permission !== Permission::Read;

        return $hasChanged ? null : $call->at->addYear();
    }
}
