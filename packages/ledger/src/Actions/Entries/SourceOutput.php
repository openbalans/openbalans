<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Entries;

use Openbalans\Contracts\Actions\Output;

/** What caused the entry, and the posting rule that made it (LED-9, AUD-2). */
final readonly class SourceOutput implements Output
{
    public function __construct(
        public string $type,
        public string $id,
        public string $version,
        public string $part,
        public ?string $ruleCode,
        public ?string $ruleVersion,
    ) {}
}
