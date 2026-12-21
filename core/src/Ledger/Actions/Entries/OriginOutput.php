<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Entries;

use Openbalans\Core\Contracts\Actions\Output;

/** Who made the draft and how, each as text such as "user:5" (AUD-1). */
final readonly class OriginOutput implements Output
{
    /** @param  string|null  $proposedBy  only when AI made it */
    public function __construct(
        public string $createdBy,
        public ?string $proposedBy,
        public ?string $onBehalfOf,
        public string $channel,
    ) {}
}
