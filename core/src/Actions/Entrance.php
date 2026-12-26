<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions;

use Closure;
use InvalidArgumentException;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Trace;

/** Every screen, API call, MCP call and command says here who asks, and for which administration if any. Jobs inherit it. */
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
        return $this->open($entryPoint, $requester, $administration, $callback);
    }

    /**
     * For actions with the scope Installation or Account. No administration can be chosen until the callback ends.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function enterInstallation(EntryPoint $entryPoint, Requester $requester, Closure $callback): mixed
    {
        return $this->open($entryPoint, $requester, null, fn (): mixed => $this->administration->lock($callback));
    }

    /** Inside a route of an extension, everything acts through it, whatever the requester says (ADR-0017). */
    private function throughExtension(Requester $requester): Requester
    {
        $extension = $this->trace->extension();

        if ($extension === null || $requester->extension === $extension) {
            return $requester;
        }

        if ($requester->extension !== null) {
            throw new InvalidArgumentException('An extension cannot act through another one.');
        }

        return new Requester($requester->kind, $requester->id, $requester->onBehalfOf, $extension);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function open(EntryPoint $entryPoint, Requester $requester, ?int $administration, Closure $callback): mixed
    {
        if ($entryPoint === EntryPoint::Mcp && $requester->kind !== RequesterKind::Ai) {
            throw new InvalidArgumentException('Through MCP only AI asks, on behalf of a user.');
        }

        $requester = $this->throughExtension($requester);
        $previousAdministration = $this->administration->find();
        $correlationId = $this->trace->correlationId();
        $previous = $this->trace->snapshot();
        $this->administration->set($administration);
        $this->trace->set((string) $requester, $correlationId, $requester->onBehalfOf?->__toString(), $entryPoint, $requester->extension);

        try {
            return $callback();
        } finally {
            $this->administration->set($previousAdministration);
            $this->trace->set(...$previous);
        }
    }
}
