<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Accounts;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;
use Openbalans\Core\Ledger\Actions\MaxLength;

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
