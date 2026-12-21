<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Entries;

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Text;
use Openbalans\Ledger\Actions\MaxLength;

/** Amounts are whole minor units, positive for debit and negative for credit. */
final readonly class LineInput implements Input
{
    public function __construct(
        #[Text(MaxLength::ID)] public string $account,
        public int $amount,
        public int $baseAmount,
        #[Text(MaxLength::CURRENCY)] public string $currency,
        public LineKind $kind = LineKind::Ordinary,
        #[Text(MaxLength::RATE)] public ?string $rate = null,
        public ?RateBasis $rateBasis = null,
        #[Text(MaxLength::DATE)] public ?string $rateDate = null,
        #[Text(MaxLength::SOURCE)] public ?string $rateSource = null,
        #[Text(MaxLength::NAME)] public ?string $description = null,
    ) {}
}
