<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Accounts;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Text;
use Openbalans\Ledger\Actions\MaxLength;

final readonly class MapAccountToRgsInput implements Input
{
    public function __construct(
        #[Text(MaxLength::ID)] public string $account,
        #[Text(max: 5)] public string $version,
        #[Text(max: 13)] public string $code,
    ) {}
}
