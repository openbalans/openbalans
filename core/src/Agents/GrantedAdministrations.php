<?php

declare(strict_types=1);

namespace Openbalans\Core\Agents;

use Openbalans\Core\Actions\Administrations\AdministrationOutput;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Models\Administration;
use Openbalans\Core\Trace;

/** The administrations that the agent who asks reaches with its token; for anybody else only the current one (ADR-0021). */
final readonly class GrantedAdministrations
{
    public function __construct(private Trace $trace, private CurrentAdministration $administration, private AgentConnections $connections) {}

    /** @return array{int, list<AdministrationOutput>} the current administration, and all of them in the order granted */
    public function ofCurrent(): array
    {
        $current = $this->administration->id();
        $requester = Requester::parse($this->trace->requester(), $this->trace->onBehalfOf(), $this->trace->extension());
        $ids = $requester instanceof Requester ? $this->connections->administrationsOf($requester, $current) : [$current];
        $names = Administration::query()->whereKey($ids)->get()->mapWithKeys(fn (Administration $administration): array => [$administration->id => $administration->name])->all();

        return [$current, array_map(fn (int $id): AdministrationOutput => new AdministrationOutput($id, $names[$id] ?? ''), $ids)];
    }
}
