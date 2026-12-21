<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Journals;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;
use Openbalans\Core\Ledger\Actions\MaxLength;

final readonly class JournalInput implements Input
{
    public function __construct(
        #[Text(MaxLength::ID)] public string $journal,
    ) {}
}
