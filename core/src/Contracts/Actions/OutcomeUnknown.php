<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Actions;

use RuntimeException;

/**
 * The database could not tell whether the work was committed, for example after a lost connection. Look for the call id in
 * the log before trying again, because the action may have been carried out. Jobs with this exception are not retried.
 */
final class OutcomeUnknown extends RuntimeException
{
    public function __construct(string $operation, public readonly string $callId)
    {
        parent::__construct("It is unknown whether {$operation} was carried out, call id {$callId}.");
    }
}
