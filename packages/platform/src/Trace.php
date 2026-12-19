<?php

declare(strict_types=1);

namespace Openbalans\Platform;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/** Who asked for the current request or job, and the number that connects its log lines (QUE-2). */
final class Trace
{
    private ?string $requester = null;

    private ?string $correlationId = null;

    public function set(?string $requester, ?string $correlationId): void
    {
        $this->requester = $requester;
        $this->correlationId = $correlationId;

        // Not removed when null: the worker reports the exception of a job after the job has ended.
        if ($correlationId !== null) {
            Context::add('correlation_id', $correlationId);
        }
    }

    public function requester(): ?string
    {
        return $this->requester;
    }

    public function correlationId(): string
    {
        if ($this->correlationId === null) {
            $this->set($this->requester, Str::uuid()->toString());
        }

        return (string) $this->correlationId;
    }

    /** @return array{?string, ?string} */
    public function snapshot(): array
    {
        return [$this->requester, $this->correlationId];
    }
}
