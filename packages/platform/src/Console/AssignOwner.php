<?php

declare(strict_types=1);

namespace Openbalans\Platform\Console;

use Illuminate\Console\Command;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Administrations\AdministrationOutput;
use Openbalans\Platform\Actions\Administrations\AssignOwner as Action;
use Openbalans\Platform\Actions\Administrations\CurrentOwner;
use Openbalans\Platform\Actions\Administrations\OwnerPreview;
use Openbalans\Platform\Actions\Administrations\PreviewOwner;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Symfony\Component\Console\Formatter\OutputFormatter;

final class AssignOwner extends Command
{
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
            $fields = array_map(fn (string $name, string $code): string => "{$name}: {$code}", array_keys($refused->fields), $refused->fields);
            $this->components->error("Nothing has changed ({$refused->refusal}). ".implode(', ', $fields));

            return self::FAILURE;
        }

        $this->components->info('Done. Earlier owners keep their role, and open invitations no longer work.');

        return self::SUCCESS;
    }

    private function isConfirmed(OwnerPreview $preview): bool
    {
        $owners = array_map(fn (CurrentOwner $owner): string => $this->describe($owner->user, $owner->name, $owner->isSuspended), $preview->owners);
        $this->line('Administration: '.OutputFormatter::escape($preview->administration));
        $this->line('Owners now: '.($owners === [] ? 'nobody' : implode(', ', $owners)));
        $this->line("New owner: {$this->describe($preview->person->user, $preview->person->name)}, account made on {$preview->accountMadeOn}");

        if ($this->option('force') === true || $this->confirm('Make '.OutputFormatter::escape($preview->person->name).' an owner?')) {
            return true;
        }

        $this->components->error('Nothing has changed. Without a terminal, add --force to confirm.');

        return false;
    }

    private function describe(int $user, string $name, bool $isSuspended = false): string
    {
        return OutputFormatter::escape($name)." (number {$user}".($isSuspended ? ', suspended)' : ')');
    }
}
