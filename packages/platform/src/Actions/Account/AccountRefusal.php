<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Account;

/** The codes with which changing the own account is refused. */
final class AccountRefusal
{
    /** Nobody could sign in with this account after that. */
    public const string LAST_METHOD = 'last_method';

    /** There is no password with an app, so a new password alone would be half a method. */
    public const string NO_PASSWORD = 'no_password';
}
