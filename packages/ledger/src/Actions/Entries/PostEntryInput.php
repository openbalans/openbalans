<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Entries;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Text;
use Openbalans\Ledger\Actions\MaxLength;

final readonly class PostEntryInput implements Input
{
    /** @param  string  $seen  the fingerprint of the entry as the person saw it, from EntryOutput */
    public function __construct(
        #[Text(MaxLength::ID)] public string $entry,
        #[Text(MaxLength::FINGERPRINT)] public string $seen,
    ) {}
}
