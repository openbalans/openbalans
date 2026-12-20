<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

/** What really happened, for the security log only. Whoever tries hears less, see SignInOutcome. */
enum SignInResult: string
{
    case Accepted = 'accepted';
    case IpWaits = 'ip_waits';
    case UnknownEmail = 'unknown_email';
    case Blocked = 'blocked';

    /** No password, or no app that was confirmed and can be read. */
    case NoMethod = 'no_method';
    case TooManyCodes = 'too_many_codes';
    case UserWaits = 'user_waits';
    case WrongPassword = 'wrong_password';
    case WrongCode = 'wrong_code';

    /** Not an answer to a question of ours, or too late, or a second time. */
    case NoChallenge = 'no_challenge';
    case UnknownPasskey = 'unknown_passkey';
    case WrongPasskey = 'wrong_passkey';
}
