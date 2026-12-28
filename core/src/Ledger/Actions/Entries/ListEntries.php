<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Entries;

use Illuminate\Database\Eloquent\Builder;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Money\Currency;
use Openbalans\Core\Ledger\Day;
use Openbalans\Core\Ledger\LedgerLock;
use Openbalans\Core\Ledger\Models\Journal;
use Openbalans\Core\Ledger\Models\JournalEntry;
use Openbalans\Core\Models\Administration;

use function array_filter;
use function array_values;
use function count;
use function strtolower;

/**
 * The newest first. The next page starts after the last entry of this one, so an entry that is added meanwhile moves nothing.
 *
 * @implements Action<ListEntriesInput, EntryList>
 */
#[Operation('entries.list', Permission::Read)]
final readonly class ListEntries implements Action
{
    private const int PAGE = 50;

    public function __construct(private LedgerLock $ledger) {}

    protected function handle(ListEntriesInput $input, Changes $changes): EntryList
    {
        $changes->of('administration', $this->ledger->administrationId());
        $fields = array_filter([
            'fromDate' => $input->fromDate === null || Day::exists($input->fromDate) ? null : 'invalid',
            'untilDate' => $input->untilDate === null || Day::exists($input->untilDate) ? null : 'invalid',
        ]);

        if ($fields !== []) {
            throw new Refused(Refused::INVALID_INPUT, $fields);
        }

        // One more than fits, to know whether there is a next page.
        $entries = $this->query($input)->limit(self::PAGE + 1)->get();
        $page = $entries->take(self::PAGE);
        $base = Currency::of(Administration::query()->findOrFail($this->ledger->administrationId())->base_currency);

        // Not EntrySummary::of(...): Xdebug counts a method called that way apart from the method, as never run.
        return new EntryList(
            array_values($page->map(fn (JournalEntry $entry): EntrySummary => EntrySummary::of($entry, $base))->all()),
            count($entries) > self::PAGE ? $page->last()?->uuid : null,
            $base->code, $base->minorUnitDigits,
        );
    }

    /** @return Builder<JournalEntry> */
    private function query(ListEntriesInput $input): Builder
    {
        $query = JournalEntry::query()->with(['journal', 'fiscalYear', 'lines.account'])->latest('entry_date')->latest('id');

        if ($input->journal !== null) {
            $query->where('journal_id', Journal::query()->where('uuid', strtolower($input->journal))->firstOrFail()->id);
        }

        if ($input->after !== null) {
            $last = JournalEntry::query()->where('uuid', strtolower($input->after))->firstOrFail();
            $query->where(fn (Builder $query) => $query->where('entry_date', '<', $last->entry_date)
                ->orWhere(fn (Builder $query) => $query->where('entry_date', $last->entry_date)->where('id', '<', $last->id)));
        }

        return $query
            ->when($input->status, fn (Builder $query, EntryStatus $status) => $query->where('status', $status))
            ->when($input->proposed !== null, fn (Builder $query) => $input->proposed ? $query->whereNotNull('proposed_by') : $query->whereNull('proposed_by'))
            ->when($input->fromDate, fn (Builder $query, string $from) => $query->where('entry_date', '>=', $from))
            ->when($input->untilDate, fn (Builder $query, string $until) => $query->where('entry_date', '<=', $until));
    }
}
