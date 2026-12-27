<?php

declare(strict_types=1);

namespace Openbalans\Core\Console;

use Illuminate\Console\Command;
use Openbalans\Core\Actions\Agents\AgentPerson;
use Openbalans\Core\Actions\Agents\ConnectAgent as Action;
use Openbalans\Core\Actions\Agents\ConnectedAgent;
use Openbalans\Core\Actions\Agents\PreviewAgentPerson;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Symfony\Component\Console\Formatter\OutputFormatter;

/** Until the screen to connect an agent exists (ADR-0018). The system acts for the person, who must be allowed it too. */
final class ConnectAgent extends Command
{
    use ShowsPeople;

    protected $signature = 'openbalans:connect-agent
        {email : address of the person the agent acts for}
        {administration : its number}
        {--propose : the agent may also make drafts, for an owner only}
        {--extension=openbalans/mcp : the package of the only extension through which the agent comes in}
        {--label=Agent : so the person recognises it}
        {--force : do not ask for confirmation, for use without a terminal}';

    protected $description = 'Connect the agent of a person, such as an AI assistant, to an administration, and show its token once';

    public function handle(Entrance $entrance, Runner $runner): int
    {
        $propose = $this->option('propose') === true;
        $input = ['administration' => $this->argument('administration'), 'label' => $this->option('label'), 'extension' => $this->option('extension'), 'propose' => $propose];

        try {
            $preview = $entrance->enterInstallation(EntryPoint::Command, new Requester(RequesterKind::System, 'command'), fn (): AgentPerson => $runner->run(PreviewAgentPerson::class, ['email' => $this->argument('email')]));
            $this->line("Person: {$this->describe($preview->person->user, $preview->person->name)}");
            $this->line('May: '.implode(', ', ['read', ...($propose ? ['propose'] : [])]).', through '.OutputFormatter::escape((string) $this->option('extension')).'. It never finalizes anything.');

            // This is the confirmation that the runner leaves to the command.
            if (! $this->isYes('Connect this agent?')) {
                return self::FAILURE;
            }

            $system = new Requester(RequesterKind::System, 'command', new Requester(RequesterKind::User, (string) $preview->person->user));
            $connected = $entrance->enterInstallation(EntryPoint::Command, $system, fn (): ConnectedAgent => $runner->run(Action::class, $input));
        } catch (Refused $refused) {
            return $this->showRefusal($refused);
        }

        $this->components->info("Connected as number {$connected->id}. Give this token to the agent only; it is shown once and works until it is disconnected.");
        $this->line($connected->token);

        return self::SUCCESS;
    }
}
