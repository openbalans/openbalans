<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions;

enum RequesterKind: string
{
    case User = 'user';
    case ApiKey = 'api_key';
    case Ai = 'ai';
    case System = 'system';
}
