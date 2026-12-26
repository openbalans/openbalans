<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Extensions;

/** The codes with which the actions on extensions refuse, next to those of Refused. */
final class ExtensionRefusal
{
    /** Either all administrations, also later ones, or a list of them. */
    public const string CHOOSE_ADMINISTRATIONS = 'choose_administrations';

    /** What it would get is not what the administrator saw, for example after an update. Look again. */
    public const string CAPABILITIES_CHANGED = 'capabilities_changed';

    /** It is not from Openbalans, and the administrator did not say they trust its maker. */
    public const string UNTRUSTED_MAKER = 'untrusted_maker';
}
