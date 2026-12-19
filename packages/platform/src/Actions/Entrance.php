<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions;

use Closure;
use InvalidArgumentException;
use Openbalans\Platform\Administrations\CurrentAdministration;
use Openbalans\Platform\Trace;

/** Every screen, API call, MCP call and command says here who asks, and for which administration. Jobs inherit it. */
final readonly class Entrance
{
    public function __construct(private CurrentAdministration $administration, private Trace $trace) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function enter(EntryPoint $entryPoint, Requester $requester, int $administration, Closure $callback): mixed
    {
        if ($entryPoint === EntryPoint::Mcp && $requester->kind !== RequesterKind::Ai) {
            throw new InvalidArgumentException('Through MCP only AI asks, on behalf of a user.');
        }

        $previousAdministration = $this->administration->find();
        $correlationId = $this->trace->correlationId();
        $previous = $this->trace->snapshot();
        $this->administration->set($administration);
        $this->trace->set((string) $requester, $correlationId, $requester->onBehalfOf?->__toString(), $entryPoint);

        try {
            return $callback();
        } finally {
            $this->administration->set($previousAdministration);
            $this->trace->set(...$previous);
        }
    }
}
