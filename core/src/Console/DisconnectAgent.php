<?php

declare(strict_types=1);

namespace Openbalans\Core\Console;

use Illuminate\Console\Command;
use Openbalans\Core\Actions\Agents\AgentPerson;
use Openbalans\Core\Actions\Agents\AgentSummary;
use Openbalans\Core\Actions\Agents\DisconnectAgent as Action;
use Openbalans\Core\Actions\Agents\DisconnectedAgent;
use Openbalans\Core\Actions\Agents\PreviewAgentPerson;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Symfony\Component\Console\Formatter\OutputFormatter;

/** Until the screen to connect an agent exists (ADR-0018). */
final class DisconnectAgent extends Command
{
    use ShowsPeople;

    protected $signature = 'openbalans:disconnect-agent
        {email : address of the person the agent acts for}
        {connection? : its number; without it, the agents of this person are listed}
        {--force : do not ask for confirmation, for use without a terminal}';

    protected $description = 'Disconnect an agent, from its next call on';

    public function handle(Entrance $entrance, Runner $runner): int
    {
        try {
            $preview = $entrance->enterInstallation(EntryPoint::Command, new Requester(RequesterKind::System, 'command'), fn (): AgentPerson => $runner->run(PreviewAgentPerson::class, ['email' => $this->argument('email')]));
            $this->line("Person: {$this->describe($preview->person->user, $preview->person->name)}");
            array_map($this->show(...), $preview->agents);

            if ($this->argument('connection') === null) {
                $this->components->error('Nothing has changed. Name the number of the agent to disconnect.');

                return self::FAILURE;
            }

            if (! $this->isYes('Disconnect agent number '.OutputFormatter::escape((string) $this->argument('connection')).'?')) {
                return self::FAILURE;
            }

            $system = new Requester(RequesterKind::System, 'command', new Requester(RequesterKind::User, (string) $preview->person->user));
            $entrance->enterInstallation(EntryPoint::Command, $system, fn (): DisconnectedAgent => $runner->run(Action::class, ['agent' => $this->argument('connection')]));
        } catch (Refused $refused) {
            return $this->showRefusal($refused);
        }

        $this->components->info('Done. The agent can no longer act from its next call on.');

        return self::SUCCESS;
    }

    private function show(AgentSummary $agent): void
    {
        $this->line(OutputFormatter::escape("{$agent->id}: {$agent->label}, in {$agent->administrationName} (number {$agent->administration}), may ".implode(', ', $agent->permissions)
            .', last used '.($agent->lastUsedAt ?? 'never')));
    }
}
