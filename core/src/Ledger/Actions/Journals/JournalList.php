<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Journals;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class JournalList implements Output
{
    /** @param  list<JournalOutput>  $journals */
    public function __construct(public array $journals) {}
}
