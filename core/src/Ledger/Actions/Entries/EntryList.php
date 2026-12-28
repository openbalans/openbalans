<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Entries;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class EntryList implements Output
{
    /**
     * @param  list<EntrySummary>  $entries
     * @param  string|null  $next  to ask for the next page with, null on the last one
     * @param  string  $baseCurrency  that the administration books in, also when the page is empty
     */
    public function __construct(public array $entries, public ?string $next, public string $baseCurrency, public int $baseExponent) {}
}
