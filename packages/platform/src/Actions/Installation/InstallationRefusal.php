<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Installation;

/** The codes with which the actions on the installation refuse, next to those of Refused. */
final class InstallationRefusal
{
    /** The address belongs to somebody else than the person who was confirmed. */
    public const string OTHER_USER = 'other_user';

    public const string HAS_ADMINISTRATOR = 'has_administrator';

    /** Managing the own account is for that, which asks for more than a link. */
    public const string OWN_ACCOUNT = 'own_account';

    /** Unblock them first. */
    public const string USER_BLOCKED = 'user_blocked';

    /** Otherwise only a command on the server could make another. */
    public const string LAST_ADMINISTRATOR = 'last_administrator';
}
