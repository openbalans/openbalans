<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Entries;

enum EntryStatus: string
{
    case Draft = 'draft';
    case Final = 'final';
}
