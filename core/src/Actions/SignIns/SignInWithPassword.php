<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\SignIns;

use InvalidArgumentException;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Models\User;
use Openbalans\Core\SignIns\PasswordRoute;
use Openbalans\Core\SignIns\SignIns;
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
        $try->describe($changes->of($try->user === null ? 'installation' : 'user', $try->user ?? 1));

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
