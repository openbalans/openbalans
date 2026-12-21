<?php

declare(strict_types=1);

namespace Openbalans\Core\Console;

use Illuminate\Console\Command;
use Openbalans\Core\Actions\Administrations\AdministrationOutput;
use Openbalans\Core\Actions\Administrations\AssignOwner as Action;
use Openbalans\Core\Actions\Administrations\CurrentOwner;
use Openbalans\Core\Actions\Administrations\OwnerPreview;
use Openbalans\Core\Actions\Administrations\PreviewOwner;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Symfony\Component\Console\Formatter\OutputFormatter;

final class AssignOwner extends Command
{
    use ShowsPeople;

    protected $signature = 'openbalans:assign-owner
        {administration : its number}
        {email? : address of an existing account}
        {--reason= : ends up in the security log}
        {--force : do not ask for confirmation, for use without a terminal}';

    protected $description = 'Make somebody owner of an administration whose owner cannot be reached';

    public function handle(Entrance $entrance, Runner $runner): int
    {
        $system = new Requester(RequesterKind::System, 'command');
        $input = ['administration' => $this->argument('administration'), 'email' => $this->argument('email') ?? $this->ask('Address of the account')];
        $reason = $this->option('reason') ?? $this->ask('Reason, for the security log');

        try {
            $preview = $entrance->enterInstallation(EntryPoint::Command, $system, fn (): OwnerPreview => $runner->run(PreviewOwner::class, $input));

            if (! $this->isConfirmed($preview)) {
                return self::FAILURE;
            }

            $entrance->enterInstallation(
                EntryPoint::Command, $system, fn (): AdministrationOutput => $runner->run(Action::class, [...$input, 'user' => $preview->person->user], is_string($reason) ? $reason : null),
            );
        } catch (Refused $refused) {
            return $this->showRefusal($refused);
        }

        $this->components->info('Done. Earlier owners keep their role, and open invitations no longer work.');

        return self::SUCCESS;
    }

    private function isConfirmed(OwnerPreview $preview): bool
    {
        $owners = array_map(fn (CurrentOwner $owner): string => $this->describe($owner->user, $owner->name, $owner->isSuspended), $preview->owners);
        $this->line('Administration: '.OutputFormatter::escape($preview->administration));
        $this->line('Owners now: '.($owners === [] ? 'nobody' : implode(', ', $owners)));
        $this->showAccount('New owner', $preview->person, $preview->accountMadeOn, $preview->invitedBy);

        return $this->isYes('Make '.OutputFormatter::escape($preview->person->name).' an owner?');
    }
}
