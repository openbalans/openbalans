<?php

declare(strict_types=1);

namespace Tests\Support\Agents;

use Illuminate\Testing\TestResponse;
use Openbalans\Core\Actions\Agents\ConnectAgent;
use Openbalans\Core\Actions\Agents\ConnectedAgent;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Agents\AgentTools;
use Openbalans\Core\Contracts\Extensions\Capability;
use Openbalans\Core\Extensions\ExtensionServiceProvider;
use Openbalans\Core\Extensions\Manifest;
use Openbalans\Core\Ledger\LedgerTools;
use Openbalans\Core\Models\User;
use Tests\Support\Actions\CreateNote;
use Tests\Support\Actions\ReadNote;
use Tests\Support\Actions\RenameNote;
use Tests\Support\Agents\Link\Extension;
use Tests\Support\Extensions\HasExtensions;

/** The invented extension openbalans/example-link, installed and off. Anna owns A, see HasMembers. */
trait HasAgents
{
    use HasExtensions;

    protected const string LINK = 'openbalans/example-link';

    protected function setUpAgents(): void
    {
        Extension::$capabilities = [Capability::Read, Capability::Propose];
        $this->setUpExtensions();
        app()->instance(Manifest::class, new Manifest(__DIR__.'/installed.php'));
        app()->register(ExtensionServiceProvider::class, force: true);
    }

    /** On the screen, freshly signed in. */
    protected function connect(User $who, bool $propose = false, ?int $administration = null, string $label = 'Invented agent', string $extension = self::LINK): ConnectedAgent
    {
        return $this->askOutside($who, ConnectAgent::class, [
            'administration' => $administration ?? $this->a->id, 'label' => $label, 'extension' => $extension, 'propose' => $propose,
        ]);
    }

    /** The notes of the tests as tools too, next to those of the core. */
    protected function offerNotes(): void
    {
        app()->instance(AgentTools::class, new AgentTools([...LedgerTools::ACTIONS, ReadNote::class, CreateNote::class, RenameNote::class]));
    }

    /**
     * Through the stateless route of the extension, as an MCP client would.
     *
     * @param  array<mixed>  $input
     */
    protected function callAgent(string $token, string $as, array $input = []): TestResponse
    {
        return $this->postJson('/extensions/openbalans--example-link/call', ['as' => $as, 'input' => $input], ['Authorization' => "Bearer {$token}"]);
    }

    protected function toolsOf(string $token): TestResponse
    {
        return $this->postJson('/extensions/openbalans--example-link/call', ['tools' => true], ['Authorization' => "Bearer {$token}"]);
    }

    protected function agent(int $connection, User $person): Requester
    {
        return new Requester(RequesterKind::Ai, "agent-{$connection}", new Requester(RequesterKind::User, (string) $person->id));
    }
}
