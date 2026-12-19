<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Accounts;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Text;
use Openbalans\Ledger\Actions\MaxLength;

final readonly class CreateAccountInput implements Input
{
    public function __construct(
        #[Text(MaxLength::CODE)] public string $code,
        #[Text(MaxLength::NAME)] public string $name,
        public AccountType $type,
        public NormalSide $normalSide,
    ) {}
}
