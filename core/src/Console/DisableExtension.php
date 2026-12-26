<?php

declare(strict_types=1);

namespace Openbalans\Core\Console;

use Illuminate\Console\Command;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Extensions\DisableExtension as Action;
use Openbalans\Core\Actions\Extensions\ExtensionDetails;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Symfony\Component\Console\Formatter\OutputFormatter;

/** Until the screens exist (ADR-0017). */
final class DisableExtension extends Command
{
    use ShowsPeople;

    protected $signature = 'openbalans:disable-extension
        {package : such as acme/bank}
        {--force : do not ask for confirmation, for use without a terminal}';

    protected $description = 'Turn an extension off, keeping its data';

    public function handle(Entrance $entrance, Runner $runner): int
    {
        $package = (string) $this->argument('package');

        if (! $this->isYes('Turn off '.OutputFormatter::escape($package).'?')) {
            return self::FAILURE;
        }

        try {
            $entrance->enterInstallation(EntryPoint::Command, new Requester(RequesterKind::System, 'command'), fn (): ExtensionDetails => $runner->run(Action::class, ['package' => $package]));
        } catch (Refused $refused) {
            return $this->showRefusal($refused);
        }

        $this->components->info('Done. It is off from the next action, everywhere.');

        return self::SUCCESS;
    }
}
