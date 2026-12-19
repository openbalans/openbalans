<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Installation;

/** Decides how long a row of the security log is kept. */
enum SecurityEventKind: string
{
    case SignIn = 'sign_in';

    /** Rights, roles, administrations and recovery. */
    case Access = 'access';
}
