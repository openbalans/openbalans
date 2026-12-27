<?php

declare(strict_types=1);

namespace Openbalans\Core\Runner;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use LogicException;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Administrations\NoCurrentAdministration;
use Openbalans\Core\Administrations\WriteAccess;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\OutcomeUnknown;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Extensions\ExtensionPermissions;
use Openbalans\Core\Trace;
use Openbalans\Core\Transaction;
use SensitiveParameter;
use Throwable;

/** The only way to run an action: permission, input, work and log entry in one transaction (ARC-2, AUD-1). */
final class ActionRunner implements Runner
{
    private const int ATTEMPTS = 3;

    private ?Run $current = null;

    public function __construct(
        private readonly CurrentAdministration $administration,
        private readonly Trace $trace,
        private readonly WriteAccess $access,
        private readonly ActionLog $log,
    ) {}

    /**
     * @template TInput of Input
     * @template TOutput of Output
     *
     * @param  class-string<Action<TInput, TOutput>>  $action
     * @param  TInput|array<mixed>  $input
     * @return TOutput
     */
    public function run(string $action, #[SensitiveParameter] Input|array $input, ?string $reason = null): Output
    {
        $call = new Call(
            Str::uuid()->toString(),
            Definition::of($action),
            $input,
            $reason,
            $this->administration->find(),
            Requester::parse($this->trace->requester(), $this->trace->onBehalfOf(), $this->trace->extension()),
            $this->trace->entryPoint(),
            $this->trace->correlationId(),
            Date::now('UTC')->toImmutable(),
        );

        try {
            /** @var TOutput $output Definition checks the type that the action promises */
            $output = $this->current instanceof Run ? $this->nested($this->current, $call) : $this->outermost($call);

            return $output;
        } finally {
            // Callbacks after the commit run without the lock, so one of them can have switched the administration.
            $this->administration->set($call->administration);
        }
    }

    private function outermost(Call $call): Output
    {
        if (Transaction::isRunning()) {
            throw new LogicException('An action cannot run inside another transaction. Put the work in an outer action instead.');
        }

        $run = new Run($call);

        try {
            return Transaction::run(function () use (&$run, $call): Output {
                $run = $this->current = new Run($call);

                try {
                    return $run->output = $this->administration->lock(fn (): Output => $this->complete($run, $call));
                } finally {
                    // Before the commit, because a job that starts right after it is not part of this run.
                    $this->current = null;
                }
            }, self::ATTEMPTS);
        } catch (Throwable $exception) {
            return $this->settle($run, $call, $exception);
        }
    }

    /** An error after the work says nothing about the commit: a callback after it can also have failed. */
    private function settle(Run $run, Call $call, Throwable $exception): Output
    {
        if ($run->output instanceof Output && $this->isCommitted($call, $exception)) {
            report($exception);

            return $run->output;
        }

        $exception = $this->translate($exception);
        $run->add($call, $exception);
        $this->log->problemsAfterRollback($run->problems());

        throw $exception;
    }

    private function isCommitted(Call $call, Throwable $exception): bool
    {
        try {
            $isCommitted = $this->log->isCommitted($call);

            // After a lost connection the server may still be busy with the commit, so no log entry proves nothing yet.
            if ($isCommitted || ! Transaction::isLostConnection($exception)) {
                return $isCommitted;
            }
        } catch (Throwable $lookup) {
            report($lookup);
        }

        report($exception);

        throw new OutcomeUnknown($call->definition->operation->name, $call->id);
    }

    private function complete(Run $run, Call $call): Output
    {
        $output = $this->perform($run, $call);
        $this->log->problems($run->problems());

        return $output;
    }

    private function nested(Run $run, Call $call): Output
    {
        try {
            return Transaction::run(fn (): Output => $this->perform($run, $call));
        } catch (Throwable $exception) {
            $exception = $this->translate($exception);
            $run->add($call, $exception);

            throw $exception;
        }
    }

    private function perform(Run $run, Call $call): Output
    {
        $this->authorize($run, $call);
        $definition = $call->definition;
        $reason = InputReader::reason($call->reason, $definition->operation->needsReason);
        $input = $call->input instanceof $definition->input ? get_object_vars($call->input) : $call->input;

        if (! is_array($input)) {
            throw new LogicException("{$definition->operation->name} does not take ".$input::class.'.');
        }

        $changes = new Changes;
        $input = InputReader::read($definition->input, $input);
        $isReading = $definition->operation->permission === Permission::Read;
        $output = $this->access->during(! $isReading, fn (): Output => $definition->run($input, $changes));

        if ($changes->subject()[0] === null) {
            throw new LogicException("{$definition->operation->name} does not name its subject.");
        }

        if ($isReading && $changes->values() !== []) {
            throw new LogicException("{$definition->operation->name} may only read, but names a change.");
        }

        if ($call === $run->outermost) {
            $run->throwHiddenFailure();
        }

        $this->log->succeeded($call, $changes, $reason);

        return $output;
    }

    private function authorize(Run $run, Call $call): void
    {
        $operation = $call->definition->operation;
        $requester = $call->requester;

        if (! $run->isSameCaller($call)) {
            throw new LogicException("{$operation->name} is nested, so it needs the requester, entry point and administration of the outermost action.");
        }

        if ($operation->scope === Scope::Administration && $call->administration === null) {
            throw new NoCurrentAdministration;
        }

        if ($operation->scope !== Scope::Administration && $call->administration !== null) {
            throw new LogicException("{$operation->name} works outside an administration. Use Entrance::enterInstallation().");
        }

        if (! $requester instanceof Requester || ! $call->entryPoint instanceof EntryPoint) {
            throw new Refused(Refused::NO_REQUESTER);
        }

        if (! $requester->kind->mayUse($call->entryPoint) || ! app(Permissions::class)->allows($requester, $call->administration, $operation)) {
            throw new Refused(Refused::FORBIDDEN);
        }

        // Here and not in Permissions, so no other set of permissions can forget it.
        if ($requester->extension !== null && ! app(ExtensionPermissions::class)->allows($requester->extension, $call->administration, $operation)) {
            throw new Refused(Refused::FORBIDDEN);
        }

        $this->askPerson($run, $call, $requester);
    }

    /** What the person has to do first, next to having the permission (MCP-3, SEC-3). */
    private function askPerson(Run $run, Call $call, Requester $requester): void
    {
        $operation = $call->definition->operation;
        // Through an extension, the screen is that of the extension, which the core cannot trust to ask.
        $isUserOnScreen = $requester->kind === RequesterKind::User && $call->entryPoint === EntryPoint::Screen && $requester->extension === null;
        $isFinal = in_array($operation->permission, [Permission::Post, Permission::Manage], true);

        // The screen or the command asked for the outermost action only.
        $isAsked = ($isUserOnScreen || $this->isServer($call, $requester)) && $run->outermost->definition->operation->needsConfirmation;

        if (($operation->needsConfirmation && ! $isAsked) || ($isFinal && $requester->kind === RequesterKind::Ai)) {
            throw new Refused(Refused::NEEDS_CONFIRMATION);
        }

        if ($operation->needsFreshSignIn && ! $this->isServer($call, $requester) && ! app(FreshSignIn::class)->isFresh($requester)) {
            throw new Refused(Refused::NEEDS_FRESH_SIGN_IN);
        }
    }

    /**
     * Somebody on the server, who proved more than a sign-in can and confirms in the command itself (ADR-0017). Only
     * outside an administration, where the system runs a fixed list of actions, for itself or for a person (ADR-0018).
     */
    private function isServer(Call $call, Requester $requester): bool
    {
        return $requester->kind === RequesterKind::System && $call->entryPoint === EntryPoint::Command && $call->administration === null
            && in_array($requester->onBehalfOf?->kind, [null, RequesterKind::User], true) && $requester->extension === null;
    }

    /** Without the id, so a record of another administration cannot be told from one that does not exist (DATA-1). */
    private function translate(Throwable $exception): Throwable
    {
        return $exception instanceof ModelNotFoundException ? new Refused(Refused::NOT_FOUND) : $exception;
    }
}
