<?php

declare(strict_types=1);

namespace Openbalans\Core\Runner;

use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Refused;
use Throwable;

/** One try of an outermost action, with the nested actions in it. */
final class Run
{
    /** Set when the work and its log are done, but maybe not committed yet. */
    public ?Output $output = null;

    /** @var list<array{Call, Throwable}> */
    private array $problems = [];

    private ?Throwable $failure = null;

    public function __construct(public readonly Call $outermost) {}

    public function add(Call $call, Throwable $problem): void
    {
        $this->problems[] = [$call, $problem];

        if (! $problem instanceof Refused) {
            $this->failure ??= $problem;
        }
    }

    /** @return list<array{Call, Throwable}> */
    public function problems(): array
    {
        return $this->problems;
    }

    /** One requester, entry point and administration hold for the whole run, so the log is right for every part. */
    public function isSameCaller(Call $call): bool
    {
        return $call->requester == $this->outermost->requester
            && $call->entryPoint === $this->outermost->entryPoint
            && $call->administration === $this->outermost->administration;
    }

    /** An action can handle a refusal of a nested one. After a failure the database may have undone more than the nested part. */
    public function throwHiddenFailure(): void
    {
        if ($this->failure instanceof Throwable) {
            throw $this->failure;
        }
    }
}
