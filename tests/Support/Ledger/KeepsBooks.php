<?php

declare(strict_types=1);

namespace Tests\Support\Ledger;

use Illuminate\Support\Facades\DB;
use Openbalans\Core\Actions\Members\Role;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Ledger\Actions\Accounts\AccountOutput;
use Openbalans\Core\Ledger\Actions\Accounts\CreateAccount;
use Openbalans\Core\Ledger\Actions\FiscalYears\CreateFiscalYear;
use Openbalans\Core\Ledger\Actions\FiscalYears\FiscalYearOutput;
use Openbalans\Core\Ledger\Actions\Journals\CreateJournal;
use Openbalans\Core\Ledger\Actions\Journals\JournalOutput;
use Tests\Support\Members\HasMembers;

/** Bram is bookkeeper in A and B, so only the administration keeps the two apart. */
trait KeepsBooks
{
    use HasMembers;

    protected const array BANK = ['code' => '1100', 'name' => 'Bank', 'type' => 'asset', 'normalSide' => 'debit'];

    protected function setUpBooks(): void
    {
        $this->setUpMembers();
        $this->enroll($this->b, $this->bram, Role::Bookkeeper);
    }

    /** @param  array<string, mixed>  $values */
    protected function account(array $values = [], ?int $administration = null): AccountOutput
    {
        return $this->ask($this->bram, CreateAccount::class, [...self::BANK, ...$values], administration: $administration);
    }

    /** @param  array<string, mixed>  $values */
    protected function journal(array $values = [], ?int $administration = null): JournalOutput
    {
        return $this->ask($this->bram, CreateJournal::class, ['code' => 'MEM', 'name' => 'Memoriaal', 'type' => 'general', ...$values], administration: $administration);
    }

    protected function year(string $start, string $end, ?int $administration = null): FiscalYearOutput
    {
        return $this->ask($this->bram, CreateFiscalYear::class, ['startsOn' => $start, 'endsOn' => $end], administration: $administration);
    }

    /**
     * The refusal and its fields, with the real permissions.
     *
     * @param  class-string  $action
     * @param  array<string, mixed>  $input
     * @return array{string, array<string, string>}
     */
    protected function refusedWith(string $action, array $input, ?int $administration = null): array
    {
        $refused = $this->refusal(fn (): Output => $this->ask($this->bram, $action, $input, administration: $administration));

        return [$refused->refusal, $refused->fields];
    }

    /** @return array{string, ?string, ?string, mixed} action, subject and changes of the last call */
    protected function lastLogged(): array
    {
        $row = $this->logged()->last();

        return [$row->action, $row->subject_type, $row->subject_id, json_decode((string) $row->changes, true)];
    }

    /** Everything that an administration has in the books, read around the models. */
    protected function booksOf(int $administration): string
    {
        return json_encode(array_map(
            fn (string $table): array => DB::table($table)->where('administration_id', $administration)->orderBy('id')->get()->all(),
            ['accounts', 'account_rgs_mappings', 'journals', 'fiscal_years', 'periods'],
        ), JSON_THROW_ON_ERROR);
    }
}
