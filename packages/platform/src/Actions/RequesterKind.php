<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions;

enum RequesterKind: string
{
    case User = 'user';
    case ApiKey = 'api_key';
    case Ai = 'ai';
    case System = 'system';

    /** Somebody who has not signed in. */
    case Guest = 'guest';

    /** Whether this kind can ask anything at all here. Permissions decides what. */
    public function mayUse(EntryPoint $entryPoint): bool
    {
        return match ($this) {
            self::Ai => true,
            self::System => $entryPoint === EntryPoint::Command,
            self::Guest => $entryPoint === EntryPoint::Screen,
            self::User, self::ApiKey => $entryPoint !== EntryPoint::Mcp,
        };
    }
}
