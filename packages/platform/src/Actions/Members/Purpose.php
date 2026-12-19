<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Members;

/** Support is a viewer with an end date (SEC-11). */
enum Purpose: string
{
    case Member = 'member';
    case Support = 'support';
}
