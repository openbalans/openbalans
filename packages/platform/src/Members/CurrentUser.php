<?php

declare(strict_types=1);

namespace Openbalans\Platform\Members;

use LogicException;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Trace;

/** The person who asks, or for whom AI or a key asks, for an action that has to store that. It does not tell through which entry point they came. */
final readonly class CurrentUser
{
    public function __construct(private Trace $trace) {}

    /** Null when the system or a guest asks. */
    public function find(): ?int
    {
        $requester = Requester::parse($this->trace->requester(), $this->trace->onBehalfOf());

        return ($requester->onBehalfOf ?? $requester)?->user();
    }

    public function id(): int
    {
        return $this->find() ?? throw new LogicException('No person asks for this.');
    }
}
