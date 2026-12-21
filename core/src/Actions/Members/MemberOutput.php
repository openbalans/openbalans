<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Members;

use Openbalans\Core\Contracts\Actions\Output;

/** Without the email address, because every member and later AI can read this (MCP-6). */
final readonly class MemberOutput implements Output
{
    /**
     * @param  string|null  $expiresAt  ISO 8601 in UTC, the first moment without access
     * @param  bool  $isSuspendedByRecovery  somebody got this account back without proof, so check with the person before resuming
     */
    public function __construct(
        public int $user,
        public string $name,
        public Role $role,
        public Purpose $purpose,
        public ?string $expiresAt,
        public bool $isSuspended,
        public bool $isSuspendedByRecovery,
    ) {}
}
