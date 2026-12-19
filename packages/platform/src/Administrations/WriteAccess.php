<?php

declare(strict_types=1);

namespace Openbalans\Platform\Administrations;

use Closure;
use LogicException;
use Openbalans\Platform\Transaction;

/** Administration data changes in an action only (ARC-2): the runner opens it for the work, the log for its own rows. */
final class WriteAccess
{
    private bool $isAllowed = false;

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function during(bool $isAllowed, Closure $callback): mixed
    {
        $previous = $this->isAllowed;
        $this->isAllowed = $isAllowed;

        try {
            return $callback();
        } finally {
            $this->isAllowed = $previous;
        }
    }

    public function check(): void
    {
        if (! $this->isAllowed) {
            throw new LogicException('Administration data cannot be written outside an action, or in an action that only reads.');
        }

        Transaction::throwHiddenLoss();
    }
}
