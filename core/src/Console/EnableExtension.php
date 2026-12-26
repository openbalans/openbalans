<?php

declare(strict_types=1);

namespace Openbalans\Core\Console;

use Illuminate\Console\Command;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Extensions\EnableExtension as Action;
use Openbalans\Core\Actions\Extensions\ExtensionDetails;
use Openbalans\Core\Actions\Extensions\ViewExtension;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Symfony\Component\Console\Formatter\OutputFormatter;

/** Until the screens exist (ADR-0017). */
final class EnableExtension extends Command
{
    use ShowsPeople;

    protected $signature = 'openbalans:enable-extension
        {package : such as acme/bank}
        {--all : in all administrations, also those that come later}
        {--administration=* : the number of an administration, once for each}
        {--trust-maker : you trust the maker of an extension that is not from Openbalans}
        {--force : do not ask for confirmation, for use without a terminal}';

    protected $description = 'Turn an installed extension on';

    public function handle(Entrance $entrance, Runner $runner): int
    {
        $system = new Requester(RequesterKind::System, 'command');
        $package = (string) $this->argument('package');
        $input = [
            'package' => $package,
            'allAdministrations' => $this->option('all') === true,
            'administrations' => array_map(fn (mixed $id): array => ['administration' => $id], (array) $this->option('administration')),
            'trustsMaker' => $this->option('trust-maker') === true,
        ];

        try {
            $details = $entrance->enterInstallation(EntryPoint::Command, $system, fn (): ExtensionDetails => $runner->run(ViewExtension::class, ['package' => $package]));
            $this->show($details);
            $input['capabilities'] = array_map(fn (string $capability): array => ['capability' => $capability], $details->may);

            // This is the confirmation that the runner leaves to the command.
            if (! $this->isYes('Turn on '.OutputFormatter::escape($package).'?')) {
                return self::FAILURE;
            }

            $entrance->enterInstallation(EntryPoint::Command, $system, fn (): ExtensionDetails => $runner->run(Action::class, $input));
        } catch (Refused $refused) {
            return $this->showRefusal($refused);
        }

        $this->components->info('Done. It is on from the next request; restart queue workers to load its screens there.');

        return self::SUCCESS;
    }

    private function show(ExtensionDetails $details): void
    {
        $maker = $details->author === null ? $details->vendor : "{$details->vendor} (author: {$details->author})";
        $this->line(OutputFormatter::escape("{$details->name} ({$details->package} {$details->version}), made by {$maker}"));

        if (! $details->isFromOpenbalans) {
            $this->components->warn('This extension is not from Openbalans. It runs as code on your server; turn it on only if you trust its maker, and add --trust-maker.');
        }

        $this->line('May: '.implode(', ', $details->may).($details->newSinceApproval === [] ? '' : ' (new: '.implode(', ', $details->newSinceApproval).')'));
        $this->line('May not: '.implode(', ', $details->mayNot));
    }
}
