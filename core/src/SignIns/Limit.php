<?php

declare(strict_types=1);

namespace Openbalans\Core\SignIns;

/** How many failures one IP address gets in a period, counted apart for each purpose. */
final readonly class Limit
{
    /** @param  string  $purpose  at most 20 characters */
    public function __construct(public string $purpose, public int $failures, public int $seconds) {}

    public static function password(): self
    {
        return new self('password', 20, 15 * 60);
    }

    public static function passkey(): self
    {
        return new self('passkey', 20, 15 * 60);
    }

    /** Wrong tokens of agents (ADR-0018). */
    public static function agent(): self
    {
        return new self('agent', 20, 15 * 60);
    }

    /** Calls of one agent connection, which is let in, as many as a person could follow (ADR-0019). */
    public static function agentCalls(): self
    {
        return new self('agent_calls', 60, 60);
    }

    /** Opening and accepting an invitation together. */
    public static function link(): self
    {
        return new self('link', 10, 60 * 60);
    }
}
