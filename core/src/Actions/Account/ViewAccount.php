<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Account;

use Openbalans\Core\Actions\NoInput;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Models\Passkey;
use Openbalans\Core\SignIns\OwnMethods;
use Openbalans\Core\SignIns\RecoveryCodes;

/**
 * How the person who asks can sign in, and since when, so a change by somebody else shows (ASVS 6.3.7).
 *
 * @implements Action<NoInput, AccountOverview>
 */
#[Operation('account.view', Permission::Read, scope: Scope::Account)]
final readonly class ViewAccount implements Action
{
    public function __construct(private OwnMethods $own, private RecoveryCodes $codes) {}

    protected function handle(NoInput $input, Changes $changes): AccountOverview
    {
        $person = $this->own->person();
        $changes->of('user', $person->id);
        $passkeys = Passkey::query()->where('user_id', $person->id)->orderBy('id')->get()->map($this->describe(...))->all();

        $hasPassword = $this->own->hasPassword($person);

        return new AccountOverview(
            $hasPassword,
            $hasPassword ? $person->password_set_at?->toIso8601ZuluString() : null,
            $hasPassword ? $person->totp_confirmed_at?->toIso8601ZuluString() : null,
            array_values($passkeys),
            $this->codes->left($person->id),
        );
    }

    private function describe(Passkey $passkey): PasskeySummary
    {
        return new PasskeySummary($passkey->id, $passkey->name, $passkey->created_at->toIso8601ZuluString(), $passkey->last_used_at?->toIso8601ZuluString());
    }
}
