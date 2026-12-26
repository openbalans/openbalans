<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Installation;

/** Decides how long a row of the security log is kept. */
enum SecurityEventKind: string
{
    /** Goes after a year, whatever happened. */
    case SignIn = 'sign_in';

    /** Rights, roles, administrations and recovery. */
    case Access = 'access';

    /** Turning extensions on and off, which gives them access as Access does for people. */
    case Extension = 'extension';

    /** By the name of the action, so a new one about signing in cannot forget it. */
    public static function of(string $action): self
    {
        return match (true) {
            str_starts_with($action, 'sign_in.') => self::SignIn,
            str_starts_with($action, 'extensions.') => self::Extension,
            default => self::Access,
        };
    }
}
