<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

/** What signing a challenge is for, so an answer cannot be used for something else. */
enum ChallengePurpose: string
{
    case SignIn = 'sign_in';
    case Register = 'register';

    /** That somebody who is signed in is still there. */
    case Confirm = 'confirm';
}
