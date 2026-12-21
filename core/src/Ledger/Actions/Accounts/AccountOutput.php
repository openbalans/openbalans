<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Accounts;

use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Ledger\Models\Account;
use Openbalans\Core\Ledger\Models\AccountRgsMapping;

use function array_values;

final readonly class AccountOutput implements Output
{
    /** @param  list<RgsCodeOutput>  $rgsCodes  at most one per version, the oldest version first */
    public function __construct(
        public string $id,
        public string $code,
        public string $name,
        public AccountType $type,
        public bool $isBalanceSheet,
        public NormalSide $normalSide,
        public bool $isBlocked,
        public array $rgsCodes,
    ) {}

    public static function of(Account $account): self
    {
        $rgsCodes = $account->rgsMappings->sortBy('rgs_version', SORT_NATURAL)
            ->map(fn (AccountRgsMapping $mapping): RgsCodeOutput => new RgsCodeOutput($mapping->rgs_version, $mapping->rgs_code));

        return new self(
            $account->uuid,
            $account->code,
            $account->name,
            $account->type,
            $account->type->isBalanceSheet(),
            $account->normal_side,
            $account->blocked_at !== null,
            array_values($rgsCodes->all()),
        );
    }
}
