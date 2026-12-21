<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Actions\Accounts;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Ledger\Actions\LedgerRefusal;
use Openbalans\Core\Ledger\LedgerLock;

/**
 * Removes the code of one version only, such as one on the wrong side of the books. A used account keeps it.
 *
 * @implements Action<RemoveRgsCodeInput, AccountOutput>
 */
#[Operation('accounts.remove_rgs_code', Permission::Manage)]
final readonly class RemoveRgsCode implements Action
{
    public function __construct(private LedgerLock $ledger) {}

    protected function handle(RemoveRgsCodeInput $input, Changes $changes): AccountOutput
    {
        $account = $this->ledger->account($input->account);
        $mapping = $account->rgsMappings()->where('rgs_version', $input->version)->firstOrFail();

        if ($account->isInFinalEntry()) {
            throw LedgerRefusal::of(LedgerRefusal::RGS_CODE_IN_USE, 'version');
        }

        $changes->of('account', $account->uuid)->changed("rgs_{$mapping->rgs_version}", $mapping->rgs_code, null);
        $mapping->delete();

        return AccountOutput::of($account);
    }
}
