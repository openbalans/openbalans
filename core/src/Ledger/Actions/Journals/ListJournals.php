<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Journals;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Ledger\LedgerLock;
use Openbalans\Core\Ledger\Models\Journal;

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
