<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Members;

/** The codes with which the actions on members refuse, next to those of Refused. */
final class MemberRefusal
{
    /** Otherwise nobody could manage the members any more. */
    public const string LAST_OWNER = 'last_owner';

    public const string ALREADY_MEMBER = 'already_member';

    public const string OWNER_HAS_END_DATE = 'owner_has_end_date';

    public const string SUPPORT_NEEDS_END_DATE = 'support_needs_end_date';

    public const string SUPPORT_ONLY_VIEWS = 'support_only_views';
}
