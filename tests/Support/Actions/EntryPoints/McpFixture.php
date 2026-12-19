<?php

declare(strict_types=1);

namespace Tests\Support\Actions\EntryPoints;

use Openbalans\Platform\Actions\EntryPoint;

final class McpFixture implements EntryPointFixture
{
    public function entryPoint(): EntryPoint
    {
        return EntryPoint::Mcp;
    }

    public function send(ProvenCall $call): array
    {
        $message = json_encode(['arguments' => $call->input, 'reason' => $call->reason], JSON_THROW_ON_ERROR);
        $received = json_decode($message, true, flags: JSON_THROW_ON_ERROR);

        return $call->enter(EntryPoint::Mcp, $received['arguments'], $received['reason']);
    }
}
