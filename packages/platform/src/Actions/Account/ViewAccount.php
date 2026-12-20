<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Account;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Actions\NoInput;
use Openbalans\Platform\Models\Passkey;
use Openbalans\Platform\SignIns\OwnMethods;
use Openbalans\Platform\SignIns\RecoveryCodes;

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
