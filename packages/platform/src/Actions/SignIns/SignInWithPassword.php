<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\SignIns;

use InvalidArgumentException;
use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Scope;
use Openbalans\Platform\Models\User;
use Openbalans\Platform\SignIns\PasswordRoute;
use Openbalans\Platform\SignIns\SignIns;
use SensitiveParameter;

/**
 * Password and code in one call, so nobody learns that the password alone was right. Without an installation right, so only a
 * guest can run it.
 *
 * @implements Action<PasswordInput, SignInOutcome>
 */
#[Operation('sign_in.with_password', Permission::Manage, scope: Scope::Installation)]
final readonly class SignInWithPassword implements Action
{
    public function __construct(private PasswordRoute $route, private SignIns $signIns) {}

    protected function handle(PasswordInput $input, Changes $changes): SignInOutcome
    {
        $try = $this->route->try($this->normalized($input->email), $input->password, $input->code);
        $changes->of($try->user === null ? 'installation' : 'user', $try->user ?? 1)->concluded($try->result->value, $try->isRepeat);

        return $try->isAccepted() && $try->user !== null ? new SignInOutcome($this->signIns->open($try->user, 'password'), null, null) : $try->failure();
    }

    /** What is no email address belongs to nobody, and the answer does not tell the difference. */
    private function normalized(#[SensitiveParameter] string $email): string
    {
        try {
            return User::normalizeEmail($email);
        } catch (InvalidArgumentException) {
            return '';
        }
    }
}
