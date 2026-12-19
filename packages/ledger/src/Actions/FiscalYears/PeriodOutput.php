<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\FiscalYears;

use Openbalans\Contracts\Actions\Output;

final readonly class PeriodOutput implements Output
{
    public function __construct(public int $number, public string $startsOn, public string $endsOn) {}
}
