<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Entries;

use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Text;
use Openbalans\Core\Ledger\Actions\MaxLength;

final readonly class PostEntryInput implements Input
{
    /** @param  string  $seen  the fingerprint of the entry as the person saw it, from EntryOutput */
    public function __construct(
        #[Text(MaxLength::ID)] public string $entry,
        #[Text(MaxLength::FINGERPRINT)] public string $seen,
    ) {}
}
