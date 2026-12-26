<?php

declare(strict_types=1);

namespace Tests\Support\Ledger;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Openbalans\Core\Ledger\Actions\Entries\DraftEntry;
use Openbalans\Core\Ledger\Actions\Entries\EntryOutput;
use Openbalans\Core\Ledger\Actions\Entries\PostEntry;
use Openbalans\Core\Ledger\Actions\SetUpLedger;
use Openbalans\Core\Models\Administration;
use Tests\Support\TemplateDatabase;

/**
 * A has the default chart and the year 2026, and so has B after setUpLedgerOf(). All amounts and rates are invented.
 *
 * On SQLite each test file sets up the books once, in a file that every test copies and still rolls back. That saves most
 * of the time of these tests. The other databases set them up for every test.
 */
trait KeepsEntries
{
    use KeepsBooks {
        refreshDatabase as refreshSharedDatabase;
    }

    /** @var array<string, Model> the properties that the template of this file was set up with */
    private static array $ofTemplate = [];

    private bool $hasBooks = false;

    public function refreshDatabase(): void
    {
        if (! $this->usingInMemoryDatabase()) {
            $this->refreshSharedDatabase();

            return;
        }

        $this->beforeRefreshingDatabase();
        $file = TemplateDatabase::copy('sqlite', static::class, function (): void {
            $this->artisan('migrate:fresh', $this->migrateFreshUsing());
            $this->app[Kernel::class]->setArtisan(null);
            $this->afterRefreshingDatabase();
            $this->setUpEntries();
            self::$ofTemplate = array_filter(get_object_vars($this), fn (mixed $value): bool => $value instanceof Model);
        });

        foreach (self::$ofTemplate as $name => $model) {
            $this->{$name} = clone $model;
        }

        $this->hasBooks = true;
        $this->beginDatabaseTransaction();
        $this->beforeApplicationDestroyed(fn () => TemplateDatabase::delete('sqlite', $file));
    }

    protected function setUpEntries(): void
    {
        if ($this->hasBooks) {
            return;
        }

        $this->setUpBooks();
        $this->setUpLedgerOf($this->a);
    }

    protected function setUpLedgerOf(Administration $administration): void
    {
        $this->ask($this->bram, SetUpLedger::class, ['legalForm' => 'sole_trader', 'startsOn' => '2026-01-01', 'endsOn' => '2026-12-31'], administration: $administration->id);
    }

    protected function accountId(string $code, ?int $administration = null): string
    {
        return (string) DB::table('accounts')->where('administration_id', $administration ?? $this->a->id)->where('code', $code)->value('uuid');
    }

    protected function journalId(string $code, ?int $administration = null): string
    {
        return (string) DB::table('journals')->where('administration_id', $administration ?? $this->a->id)->where('code', $code)->value('uuid');
    }

    /** @return array<string, mixed> */
    protected function euro(string $account, int $amount, ?int $administration = null): array
    {
        return ['account' => $this->accountId($account, $administration), 'amount' => $amount, 'baseAmount' => $amount, 'currency' => 'EUR'];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected function foreign(string $account, int $amount, int $base, string $rate = '1.0700', string $currency = 'USD', array $values = []): array
    {
        return [
            'account' => $this->accountId($account), 'amount' => $amount, 'baseAmount' => $base, 'currency' => $currency,
            'rate' => $rate, 'rateBasis' => 'foreign_per_base', 'rateDate' => '2026-01-15', 'rateSource' => 'ecb', ...$values,
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected function entryInput(array $values = [], ?int $administration = null): array
    {
        return [
            'journal' => $this->journalId('MEM', $administration), 'entryDate' => '2026-01-15', 'description' => 'Kantoorkosten',
            'lines' => [$this->euro('4500', 8450, $administration), $this->euro('1520', 1775, $administration), $this->euro('1600', -10225, $administration)],
            ...$values,
        ];
    }

    /** @param  array<string, mixed>  $values */
    protected function draft(array $values = [], ?int $administration = null): EntryOutput
    {
        return $this->ask($this->bram, DraftEntry::class, $this->entryInput($values, $administration), administration: $administration);
    }

    /** @param  array<string, mixed>  $values */
    protected function posted(array $values = [], ?int $administration = null): EntryOutput
    {
        return $this->ask($this->bram, PostEntry::class, $this->postInput($this->draft($values, $administration)), administration: $administration);
    }

    /** @return array{entry: string, seen: string} what a person sends after seeing the entry */
    protected function postInput(EntryOutput $entry): array
    {
        return ['entry' => $entry->id, 'seen' => $entry->fingerprint];
    }

    /** Every entry, line and series of an administration, read around the models. */
    protected function entriesOf(int $administration): string
    {
        return json_encode(array_map(
            fn (string $table): array => DB::table($table)->where('administration_id', $administration)->orderBy('id')->get()->all(),
            ['journal_entries', 'journal_lines', 'journal_sequences'],
        ), JSON_THROW_ON_ERROR);
    }
}
