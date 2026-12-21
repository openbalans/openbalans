<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Installation;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class SecurityLogEntry implements Output
{
    /**
     * @param  string  $at  ISO 8601 in UTC
     * @param  string|null  $outcome  a fixed code for what the caller was not told
     * @param  array<string, array{old: string|int|bool|null, new: string|int|bool|null}>  $changes
     */
    public function __construct(
        public int $id,
        public string $at,
        public SecurityEventKind $kind,
        public string $action,
        public string $result,
        public ?string $refusal,
        public ?string $outcome,
        public ?string $requester,
        public ?string $onBehalfOf,
        public ?string $entryPoint,
        public ?string $subjectType,
        public ?string $subjectId,
        public array $changes,
        public ?string $reason,
    ) {}
}
