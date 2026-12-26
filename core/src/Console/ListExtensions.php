<?php

declare(strict_types=1);

namespace Openbalans\Core\Console;

use Illuminate\Console\Command;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Extensions\ExtensionList;
use Openbalans\Core\Actions\Extensions\ExtensionSummary;
use Openbalans\Core\Actions\Extensions\ListExtensions as Action;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Contracts\Actions\Runner;

/** Until the screens exist (ADR-0017). */
final class ListExtensions extends Command
{
    protected $signature = 'openbalans:extensions';

    protected $description = 'List the installed extensions, and whether they are on';

    public function handle(Entrance $entrance, Runner $runner): int
    {
        $list = $entrance->enterInstallation(EntryPoint::Command, new Requester(RequesterKind::System, 'command'), fn (): ExtensionList => $runner->run(Action::class, []));

        $this->table(['Package', 'Version', 'Vendor', 'Author', 'From Openbalans', 'State'], array_map(fn (ExtensionSummary $extension): array => [
            $extension->package, $extension->version, $extension->vendor, $extension->author ?? '', $extension->isFromOpenbalans ? 'yes' : 'no',
            ($extension->isEnabled ? 'on' : 'off').($extension->isInstalled ? '' : ', not installed'),
        ], $list->extensions));

        return self::SUCCESS;
    }
}
