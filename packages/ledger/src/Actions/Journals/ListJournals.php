<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Actions\Journals;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Ledger\LedgerLock;
use Openbalans\Ledger\Models\Journal;

use function array_values;

/** @implements Action<ListJournalsInput, JournalList> */
#[Operation('journals.list', Permission::Read)]
final readonly class ListJournals implements Action
{
    public function __construct(private LedgerLock $ledger) {}

    protected function handle(ListJournalsInput $input, Changes $changes): JournalList
    {
        $changes->of('administration', $this->ledger->administrationId());
        // Sorted here, because databases order text in different ways.
        $journals = Journal::query()->with('offsetAccount')->get()->sortBy('code', SORT_NATURAL)->map(JournalOutput::of(...));

        return new JournalList(array_values($journals->all()));
    }
}
