<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class AccountOverview implements Output
{
    /**
     * @param  bool  $hasPassword  with an app
     * @param  string|null  $passwordSetAt  ISO 8601 in UTC; null without a password, or when nobody knows
     * @param  string|null  $appSetAt  ISO 8601 in UTC; null without a password
     * @param  list<PasskeySummary>  $passkeys  the oldest first
     * @param  int  $recoveryCodesLeft  that still work
     */
    public function __construct(
        public bool $hasPassword,
        public ?string $passwordSetAt,
        public ?string $appSetAt,
        public array $passkeys,
        public int $recoveryCodesLeft,
    ) {}
}
