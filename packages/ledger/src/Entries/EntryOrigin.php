<?php

declare(strict_types=1);

namespace Openbalans\Ledger\Entries;

use LogicException;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Trace;

/** Who made, proposed or approved an entry, as the runner knows it and never from the input (AUD-1). */
final readonly class EntryOrigin
{
    public function __construct(private Trace $trace) {}

    /** @return array{created_by: string, proposed_by: string|null, on_behalf_of: string|null, channel: string} */
    public function ofDraft(): array
    {
        $requester = $this->requester();

        return [
            'created_by' => $requester,
            'proposed_by' => $this->isAi($requester) ? $requester : null,
            'on_behalf_of' => $this->trace->onBehalfOf(),
            'channel' => ($this->trace->entryPoint() ?? throw $this->unknown())->value,
        ];
    }

    /**
     * The last AI that changed a draft stays its proposer, also when a person changes or posts it afterwards (AI-2).
     *
     * @return array{proposed_by?: string, on_behalf_of?: string|null}
     */
    public function ofUpdate(): array
    {
        $requester = $this->requester();

        return $this->isAi($requester) ? ['proposed_by' => $requester, 'on_behalf_of' => $this->trace->onBehalfOf()] : [];
    }

    public function requester(): string
    {
        return $this->trace->requester() ?? throw $this->unknown();
    }

    private function isAi(string $requester): bool
    {
        return Requester::parse($requester, $this->trace->onBehalfOf())?->kind === RequesterKind::Ai;
    }

    private function unknown(): LogicException
    {
        return new LogicException('An entry needs an action, so that it is known who asks and how.');
    }
}
