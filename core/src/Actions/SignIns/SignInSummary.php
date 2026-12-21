<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\SignIns;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class SignInSummary implements Output
{
    /**
     * @param  string|null  $device  as the browser calls itself, so it can be anything
     * @param  string  $since  ISO 8601 in UTC
     * @param  string  $lastSeen  ISO 8601 in UTC
     */
    public function __construct(
        public int $signIn,
        public bool $isCurrent,
        public string $method,
        public ?string $ip,
        public ?string $device,
        public string $since,
        public string $lastSeen,
    ) {}
}
