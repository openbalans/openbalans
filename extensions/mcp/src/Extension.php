<?php

declare(strict_types=1);

namespace Openbalans\Mcp;

use Openbalans\Core\Contracts\Agents\ServesAgents;
use Openbalans\Core\Contracts\Extensions\Capability;
use Openbalans\Core\Contracts\Extensions\Declaration;

/** Reads and drafts for a person's own agent, which signs in with OAuth or a token of the command. Posting stays with a person in the app (AI-1). */
final class Extension implements Declaration, ServesAgents
{
    public function name(): array
    {
        return ['nl' => 'Koppeling voor AI-assistenten (MCP)', 'en' => 'Link for AI assistants (MCP)'];
    }

    public function description(): array
    {
        return [
            'nl' => 'Laat je eigen AI-assistent je boekhouding lezen en boekingen voorstellen. Definitief maken doe je altijd zelf in de app.',
            'en' => 'Lets your own AI assistant read your books and propose entries. You always finalize them yourself in the app.',
        ];
    }

    public function capabilities(): array
    {
        return [Capability::Read, Capability::Propose];
    }
}
