<?php

declare(strict_types=1);

namespace Openbalans\Core;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Openbalans\Core\Actions\EntryPoint;

/**
 * Who asked for the current request or job, on whose behalf, through which entry point and extension, and the number
 * that connects its log lines (QUE-2).
 */
final class Trace
{
    private ?string $requester = null;

    private ?string $correlationId = null;

    private ?string $onBehalfOf = null;

    private ?EntryPoint $entryPoint = null;

    private ?string $extension = null;

    public function set(?string $requester, ?string $correlationId, ?string $onBehalfOf = null, ?EntryPoint $entryPoint = null, ?string $extension = null): void
    {
        $this->requester = $requester;
        $this->correlationId = $correlationId;
        $this->onBehalfOf = $onBehalfOf;
        $this->entryPoint = $entryPoint;
        $this->extension = $extension;

        // Not removed when null: the worker reports the exception of a job after the job has ended.
        if ($correlationId !== null) {
            Context::add('correlation_id', $correlationId);
        }
    }

    public function requester(): ?string
    {
        return $this->requester;
    }

    public function onBehalfOf(): ?string
    {
        return $this->onBehalfOf;
    }

    public function entryPoint(): ?EntryPoint
    {
        return $this->entryPoint;
    }

    public function extension(): ?string
    {
        return $this->extension;
    }

    public function correlationId(): string
    {
        if ($this->correlationId === null) {
            $this->set($this->requester, Str::uuid()->toString(), $this->onBehalfOf, $this->entryPoint, $this->extension);
        }

        return (string) $this->correlationId;
    }

    /** @return array{?string, ?string, ?string, ?EntryPoint, ?string} */
    public function snapshot(): array
    {
        return [$this->requester, $this->correlationId, $this->onBehalfOf, $this->entryPoint, $this->extension];
    }
}
