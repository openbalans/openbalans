<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Entries;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Ledger\Actions\Entries\DraftEntryInput;
use Openbalans\Core\Ledger\Actions\Entries\EntryKind;
use Openbalans\Core\Ledger\Actions\Entries\EntryStatus;
use Openbalans\Core\Ledger\Actions\Entries\LineInput;
use Openbalans\Core\Ledger\Actions\Entries\UpdateDraftEntryInput;
use Openbalans\Core\Ledger\Day;
use Openbalans\Core\Ledger\LedgerLock;
use Openbalans\Core\Ledger\Models\Account;
use Openbalans\Core\Ledger\Models\JournalEntry;
use Openbalans\Core\Ledger\Models\JournalLine;

use function array_map;
use function strtolower;

/** Entries without a number, which count in no balance yet. */
final readonly class Drafts
{
    public function __construct(private LedgerLock $ledger, private EntryOrigin $origin) {}

    /** The existing entry, also when it is final, if the source was offered before. */
    public function create(DraftEntryInput $input): JournalEntry
    {
        $uuid = Str::uuid7()->toString();
        $source = EntrySource::of($input, $uuid);
        $this->ledger->administration();
        $existing = $source->existing();

        if ($existing instanceof JournalEntry) {
            return $existing;
        }

        $entry = new JournalEntry(['uuid' => $uuid, 'status' => EntryStatus::Draft, 'kind' => EntryKind::Ordinary, ...$source->attributes(), ...$this->origin->ofDraft()]);

        return $this->save($entry, $input);
    }

    public function update(UpdateDraftEntryInput $input): JournalEntry
    {
        return $this->save($this->ledger->draft($input->entry)->fill($this->origin->ofUpdate()), $input);
    }

    public function delete(string $uuid): JournalEntry
    {
        $entry = $this->ledger->draft($uuid);
        $entry->lines()->delete();
        $entry->delete();

        return $entry;
    }

    private function save(JournalEntry $entry, DraftEntryInput|UpdateDraftEntryInput $input): JournalEntry
    {
        if ($input->documentDate !== null && ! Day::exists($input->documentDate)) {
            throw new Refused(Refused::INVALID_INPUT, ['documentDate' => 'invalid']);
        }

        $period = BookRules::openPeriod($input->entryDate);
        $journal = $this->ledger->journal($input->journal);
        BookRules::checkJournal($journal);
        $lines = $this->lines($input->lines);
        BookRules::checkLines($lines);

        $entry->fill([
            'journal_id' => $journal->id, 'fiscal_year_id' => $period->fiscal_year_id, 'period_id' => $period->id,
            'entry_date' => $input->entryDate, 'document_date' => $input->documentDate, 'description' => $input->description,
        ])->save();
        $entry->lines()->delete();
        $entry->lines()->saveMany($lines);

        return $entry->load(JournalEntry::DETAILS);
    }

    /**
     * @param  list<LineInput>  $inputs
     * @return Collection<int, JournalLine>
     */
    private function lines(array $inputs): Collection
    {
        $accounts = Account::query()->with('rgsMappings')->whereIn('uuid', array_map(fn (LineInput $line): string => strtolower($line->account), $inputs))->get()->keyBy('uuid');

        return new Collection($inputs)->map(function (LineInput $input, int $index) use ($accounts): JournalLine {
            // The same answer for an account of another administration and one that does not exist (DATA-1).
            $account = $accounts->get(strtolower($input->account)) ?? throw new Refused(Refused::NOT_FOUND, ["lines.{$index}.account" => Refused::NOT_FOUND]);
            $line = new JournalLine([
                'line_no' => $index + 1, 'line_kind' => $input->kind, 'account_id' => $account->id, 'amount' => $input->amount,
                'currency' => $input->currency, 'currency_exponent' => LineRules::currencyOf($input->currency, "lines.{$index}.currency")->minorUnitDigits,
                'base_amount' => $input->baseAmount, 'rate' => $input->rate, 'rate_basis' => $input->rateBasis,
                'rate_date' => $input->rateDate, 'rate_source' => $input->rateSource, 'description' => $input->description,
            ]);

            return $line->setRelation('account', $account);
        });
    }
}
