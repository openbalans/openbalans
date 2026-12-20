<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Installation;

/** Decides how long a row of the security log is kept. */
enum SecurityEventKind: string
{
    /** Goes after a year, whatever happened. */
    case SignIn = 'sign_in';

    /** Rights, roles, administrations and recovery. */
    case Access = 'access';

    /** By the name of the action, so a new one about signing in cannot forget it. */
    public static function of(string $action): self
    {
        return str_starts_with($action, 'sign_in.') ? self::SignIn : self::Access;
    }
}
