<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Entries;

use Openbalans\Contracts\Actions\Output;

final readonly class EntryList implements Output
{
    /**
     * @param  list<EntrySummary>  $entries
     * @param  string|null  $next  to ask for the next page with, null on the last one
     */
    public function __construct(public array $entries, public ?string $next) {}
}
