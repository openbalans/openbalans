<?php

declare(strict_types=1);

namespace Openbalans\Platform\Console;

use Illuminate\Console\Command;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Invitations\InvitationOutput;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Actions\Users\PreviewRecovery;
use Openbalans\Platform\Actions\Users\RecoveryPreview;
use Openbalans\Platform\Actions\Users\StartRecovery;
use Openbalans\Platform\Installation\AppUrl;
use Symfony\Component\Console\Formatter\OutputFormatter;

final class Recover extends Command
{
    use ShowsPeople;

    protected $signature = 'openbalans:recover
        {email? : address of the account}
        {--reason= : ends up in the security log}
        {--force : do not ask for confirmation, for use without a terminal}';

    protected $description = 'Make a link for somebody who cannot sign in any more';

    public function handle(Entrance $entrance, Runner $runner, AppUrl $appUrl): int
    {
        $system = new Requester(RequesterKind::System, 'command');
        $input = ['email' => $this->argument('email') ?? $this->ask('Address of the account')];
        $reason = $this->option('reason') ?? $this->ask('Reason, for the security log');

        try {
            $preview = $entrance->enterInstallation(EntryPoint::Command, $system, fn (): RecoveryPreview => $runner->run(PreviewRecovery::class, $input));
            $this->showAccount('Account', $preview->person, $preview->accountMadeOn, $preview->invitedBy);

            if (! $this->isYes('Make a recovery link for '.OutputFormatter::escape($preview->person->name).'?')) {
                return self::FAILURE;
            }

            $output = $entrance->enterInstallation(
                EntryPoint::Command, $system, fn (): InvitationOutput => $runner->run(StartRecovery::class, [...$input, 'user' => $preview->person->user], is_string($reason) ? $reason : null),
            );
        } catch (Refused $refused) {
            return $this->showRefusal($refused);
        }

        $this->components->info('Give this link to nobody else. It works once, within an hour, and earlier links no longer work.');
        // After the #, which browsers do not send, so the token stays out of the logs of web servers.
        $this->line("{$appUrl->url()}/recover#{$output->token}");

        return self::SUCCESS;
    }
}
