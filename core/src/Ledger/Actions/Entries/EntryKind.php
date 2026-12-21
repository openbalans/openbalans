<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Entries;

/** Opening, closing and reversing entries follow with their own actions. */
enum EntryKind: string
{
    case Ordinary = 'ordinary';
}
