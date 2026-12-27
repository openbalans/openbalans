<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

/** The codes with which agent connections refuse, next to those of Refused. */
final class AgentRefusal
{
    /** Proposing and posting through an agent are turned on by an owner (MCP-2). */
    public const string OWNER_ONLY = 'owner_only';

    /** The token is unknown or revoked, or its person may not act. One code for all, so a stranger learns nothing. */
    public const string UNKNOWN_AGENT = 'unknown_agent';

    /** Too many wrong tokens from this IP address. */
    public const string TOO_MANY_TRIES = 'too_many_tries';
}
