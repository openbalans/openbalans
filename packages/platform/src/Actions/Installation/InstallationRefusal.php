<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Installation;

/** The codes with which the actions on the installation refuse, next to those of Refused. */
final class InstallationRefusal
{
    /** The address belongs to somebody else than the person who was confirmed. */
    public const string OTHER_ACCOUNT = 'other_account';

    public const string HAS_ADMINISTRATOR = 'has_administrator';

    /** Otherwise only a command on the server could make another. */
    public const string LAST_ADMINISTRATOR = 'last_administrator';
}
