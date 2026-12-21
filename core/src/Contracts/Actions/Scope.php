<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Actions;

/** Where an action works. Extensions only use Administration. */
enum Scope
{
    /** In the current administration. */
    case Administration;

    /** For the whole installation, without any data of an administration. Only the core may use it. */
    case Installation;

    /** For the person who asks, so the input never names a user. Only the core may use it. */
    case Account;
}
