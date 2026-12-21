<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Entries;

use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Ledger\Models\JournalLine;

final readonly class LineOutput implements Output
{
    public function __construct(
        public int $number,
        public string $account,
        public string $accountCode,
        public LineKind $kind,
        public int $amount,
        public string $currency,
        public int $currencyExponent,
        public int $baseAmount,
        public ?string $rate,
        public ?RateBasis $rateBasis,
        public ?string $rateDate,
        public ?string $rateSource,
        public ?string $description,
    ) {}

    public static function of(JournalLine $line): self
    {
        return new self(
            $line->line_no,
            $line->account->uuid,
            $line->account->code,
            $line->line_kind,
            $line->amount,
            $line->currency,
            $line->currency_exponent,
            $line->base_amount,
            $line->rate,
            $line->rate_basis,
            $line->rate_date,
            $line->rate_source,
            $line->description,
        );
    }
}
