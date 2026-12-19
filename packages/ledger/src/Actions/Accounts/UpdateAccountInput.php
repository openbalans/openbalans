<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Accounts;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Text;
use Openbalans\Ledger\Actions\MaxLength;

/** Takes all values, so the caller also sends those that stay the same. */
final readonly class UpdateAccountInput implements Input
{
    public function __construct(
        #[Text(MaxLength::ID)] public string $account,
        #[Text(MaxLength::CODE)] public string $code,
        #[Text(MaxLength::NAME)] public string $name,
        public AccountType $type,
        public NormalSide $normalSide,
    ) {}
}
