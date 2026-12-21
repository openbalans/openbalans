<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Accounts;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;
use Openbalans\Core\Ledger\Actions\MaxLength;

final readonly class RemoveRgsCodeInput implements Input
{
    public function __construct(
        #[Text(MaxLength::ID)] public string $account,
        #[Text(max: 5)] public string $version,
    ) {}
}
