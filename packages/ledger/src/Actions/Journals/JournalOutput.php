<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Journals;

use Openbalans\Contracts\Actions\Output;
use Openbalans\Ledger\Models\Journal;

final readonly class JournalOutput implements Output
{
    /** @param  string|null  $account  the id of the bank or cash account */
    public function __construct(
        public string $id,
        public string $code,
        public string $name,
        public JournalType $type,
        public ?string $account,
        public ?string $currency,
        public bool $isBlocked,
    ) {}

    public static function of(Journal $journal): self
    {
        return new self(
            $journal->uuid,
            $journal->code,
            $journal->name,
            $journal->type,
            $journal->offsetAccount?->uuid,
            $journal->fixed_currency,
            $journal->blocked_at !== null,
        );
    }
}
