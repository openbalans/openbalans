<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Actions;

/** Granted separately per administration (API-2). AI never gets further than Propose, whatever is granted (AI-1). */
enum Permission: string
{
    case Read = 'read';
    case Propose = 'propose';
    case Post = 'post';
    case Manage = 'manage';
}
