<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions;

enum EntryPoint: string
{
    case Screen = 'screen';
    case Api = 'api';
    case Mcp = 'mcp';
    case Job = 'job';
    case Command = 'command';
}
