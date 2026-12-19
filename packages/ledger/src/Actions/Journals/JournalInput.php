<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Journals;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Text;
use Openbalans\Ledger\Actions\MaxLength;

final readonly class JournalInput implements Input
{
    public function __construct(
        #[Text(MaxLength::ID)] public string $journal,
    ) {}
}
