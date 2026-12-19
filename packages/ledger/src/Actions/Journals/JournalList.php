<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Journals;

use Openbalans\Contracts\Actions\Output;

final readonly class JournalList implements Output
{
    /** @param  list<JournalOutput>  $journals */
    public function __construct(public array $journals) {}
}
