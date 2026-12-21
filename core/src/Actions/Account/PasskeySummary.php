<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class PasskeySummary implements Output
{
    /**
     * @param  string  $name  empty until the person gives it one
     * @param  string  $addedAt  ISO 8601 in UTC
     * @param  string|null  $lastUsedAt  ISO 8601 in UTC
     */
    public function __construct(public int $passkey, public string $name, public string $addedAt, public ?string $lastUsedAt) {}
}
