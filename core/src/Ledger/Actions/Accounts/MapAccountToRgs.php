<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Accounts;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Openbalans\Core\Ledger\LedgerLock;

use function array_filter;
use function preg_match;

/**
 * Replaces the code that the account had in this version of RGS.
 *
 * @implements Action<MapAccountToRgsInput, AccountOutput>
 */
#[Operation('accounts.map_to_rgs', Permission::Manage)]
final readonly class MapAccountToRgs implements Action
{
    public function __construct(private LedgerLock $ledger) {}

    protected function handle(MapAccountToRgsInput $input, Changes $changes): AccountOutput
    {
        // Only the form: the list of codes is not in this repository (ADR-0008).
        $fields = array_filter([
            'version' => preg_match('/^\d{1,2}\.\d{1,2}$/D', $input->version) === 1 ? null : 'invalid',
            'code' => preg_match('/^[BW]([A-Z][a-z]{2}){3,4}$/D', $input->code) === 1 ? null : 'invalid',
        ]);

        if ($fields !== []) {
            throw new Refused(Refused::INVALID_INPUT, $fields);
        }

        $account = $this->ledger->account($input->account);

        if ($input->code[0] !== $account->type->rgsLetter()) {
            throw LedgerRefusal::of(LedgerRefusal::RGS_CODE_DOES_NOT_FIT_TYPE, 'code');
        }

        $mapping = $account->rgsMappings()->firstOrNew(['rgs_version' => $input->version]);
        $changes->of('account', $account->uuid)->changed("rgs_{$input->version}", $mapping->exists ? $mapping->rgs_code : null, $input->code);
        $mapping->fill(['rgs_code' => $input->code])->save();

        return AccountOutput::of($account);
    }
}
