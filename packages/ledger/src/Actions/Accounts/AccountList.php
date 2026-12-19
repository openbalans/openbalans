<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Accounts;

use Openbalans\Contracts\Actions\Output;

final readonly class AccountList implements Output
{
    /** @param  list<AccountOutput>  $accounts */
    public function __construct(public array $accounts) {}
}
