<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\FiscalYears;

use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Ledger\Models\FiscalYear;
use Openbalans\Core\Ledger\Models\Period;

use function array_values;

final readonly class FiscalYearOutput implements Output
{
    public const string LONGER_THAN_TWELVE_MONTHS = 'longer_than_twelve_months';

    /**
     * @param  list<PeriodOutput>  $periods
     * @param  string|null  $warning  a code: the year was created, but check whether this is meant
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $startsOn,
        public string $endsOn,
        public array $periods,
        public ?string $warning,
    ) {}

    public static function of(FiscalYear $year): self
    {
        return new self(
            $year->uuid,
            $year->label(),
            $year->starts_on,
            $year->ends_on,
            array_values($year->periods->map(fn (Period $period): PeriodOutput => new PeriodOutput($period->number, $period->starts_on, $period->ends_on))->all()),
            $year->isLongerThan(years: 1) ? self::LONGER_THAN_TWELVE_MONTHS : null,
        );
    }
}
