<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger;

use Openbalans\Core\Actions\Administrations\LegalForm;
use Openbalans\Core\Ledger\Actions\Accounts\AccountType;
use Openbalans\Core\Ledger\Actions\Accounts\NormalSide;
use Openbalans\Core\Ledger\Actions\Journals\JournalType;
use Openbalans\Core\Ledger\Models\Account;
use Openbalans\Core\Ledger\Models\Journal;

use function __;
use function count;

/**
 * Our own compact chart, with RGS codes as a reference only (ADR-0008). Call it for an empty ledger, with the administration locked.
 *
 * @phpstan-type Row array{string, string, AccountType, NormalSide, string}
 * @phpstan-type Chart array{shared: list<Row>, sole_trader: list<Row>, private_limited_company: list<Row>, journals: list<array{string, JournalType, string|null}>}
 */
final class DefaultChart
{
    public const string RGS_VERSION = '3.9';

    /** @return array<string, int> the id of every account, by the key of its name */
    public function createAccounts(LegalForm $legalForm): array
    {
        $chart = $this->data();
        $ids = [];

        foreach ([...$chart['shared'], ...$chart[$legalForm->value]] as [$code, $name, $type, $side, $rgsCode]) {
            $account = Account::query()->create(['code' => $code, 'name' => __("openbalans::accounts.{$name}"), 'type' => $type, 'normal_side' => $side]);
            $account->rgsMappings()->create(['rgs_version' => self::RGS_VERSION, 'rgs_code' => $rgsCode]);
            $ids[$name] = $account->id;
        }

        return $ids;
    }

    /**
     * @param  array<string, int>  $accounts
     * @return int how many
     */
    public function createJournals(array $accounts): int
    {
        $journals = $this->data()['journals'];

        foreach ($journals as [$code, $type, $account]) {
            Journal::query()->create([
                'code' => $code, 'name' => __("openbalans::journals.{$type->value}"), 'type' => $type,
                'offset_account_id' => $account === null ? null : $accounts[$account], 'fixed_currency' => $account === null ? null : 'EUR',
            ]);
        }

        return count($journals);
    }

    /** @return Chart */
    private function data(): array
    {
        /** @var Chart $data */
        static $data = require __DIR__.'/../../data/chart.php';

        return $data;
    }
}
