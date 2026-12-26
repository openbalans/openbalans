<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Extensions;

use Openbalans\Core\Actions\NoInput;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Extensions\Extensions;

/** @implements Action<NoInput, ExtensionList> */
#[Operation('extensions.list', Permission::Read, scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation)]
final readonly class ListExtensions implements Action
{
    public function __construct(private Extensions $extensions) {}

    protected function handle(NoInput $input, Changes $changes): ExtensionList
    {
        $changes->of('installation', 1);

        return new ExtensionList(array_map($this->extensions->summarize(...), $this->extensions->packages()));
    }
}
