<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\FiscalYears;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class PeriodOutput implements Output
{
    public function __construct(public int $number, public string $startsOn, public string $endsOn) {}
}
