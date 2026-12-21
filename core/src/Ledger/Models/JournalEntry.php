<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Openbalans\Core\Administrations\BelongsToAdministration;
use Openbalans\Core\Ledger\Actions\Entries\EntryKind;
use Openbalans\Core\Ledger\Actions\Entries\EntryStatus;

use function sprintf;

/**
 * @property int $id
 * @property int $administration_id
 * @property string $uuid
 * @property int $journal_id
 * @property int $fiscal_year_id
 * @property int $period_id
 * @property EntryStatus $status
 * @property EntryKind $kind
 * @property int|null $number within its journal and fiscal year, only when final
 * @property string $entry_date as YYYY-MM-DD
 * @property string|null $document_date
 * @property string $description
 * @property string $source_type
 * @property string $source_id
 * @property string $source_version
 * @property string $source_part
 * @property string $source_hash see EntrySource
 * @property string|null $rule_code
 * @property string|null $rule_version
 * @property string $created_by
 * @property string|null $proposed_by
 * @property string|null $approved_by
 * @property string|null $on_behalf_of
 * @property string $channel
 * @property CarbonImmutable|null $posted_at
 * @property-read Journal $journal
 * @property-read FiscalYear $fiscalYear
 * @property-read Collection<int, JournalLine> $lines
 */
final class JournalEntry extends Model
{
    use BelongsToAdministration;

    /** What EntryOutput needs, and checking the lines. */
    public const array DETAILS = ['journal', 'fiscalYear', 'lines.account.rgsMappings'];

    public $timestamps = false;

    protected $guarded = [];

    /** @return BelongsTo<Journal, $this> */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /** @return BelongsTo<FiscalYear, $this> */
    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('line_no');
    }

    /** Such as 2026-MEM-00001. A code of a journal may hold a dash, the prefix of a year never does, so no two entries share it. */
    public function displayNumber(): ?string
    {
        return $this->number === null ? null : sprintf('%s-%s-%05d', $this->fiscalYear->number_prefix, $this->journal->code, $this->number);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'journal_id' => 'integer', 'fiscal_year_id' => 'integer', 'period_id' => 'integer', 'number' => 'integer',
            'status' => EntryStatus::class, 'kind' => EntryKind::class, 'posted_at' => 'immutable_datetime',
        ];
    }
}
