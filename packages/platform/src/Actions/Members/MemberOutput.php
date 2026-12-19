<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Members;

use Openbalans\Contracts\Actions\Output;

/** Without the email address, because every member and later AI can read this (MCP-6). */
final readonly class MemberOutput implements Output
{
    /** @param  string|null  $expiresAt  ISO 8601 in UTC, the first moment without access */
    public function __construct(
        public int $user,
        public string $name,
        public Role $role,
        public Purpose $purpose,
        public ?string $expiresAt,
        public bool $isSuspended,
    ) {}
}
