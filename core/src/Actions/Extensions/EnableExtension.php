<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Extensions;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Contracts\Extensions\Capability;
use Openbalans\Core\Extensions\Extensions;
use Openbalans\Core\Models\Administration;

/**
 * Turns an extension on with what it declares now, or changes where it is on. The system confirms in its command.
 *
 * @implements Action<EnableExtensionInput, ExtensionDetails>
 */
#[Operation(
    'extensions.enable', Permission::Manage, needsConfirmation: true, needsFreshSignIn: true, scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation,
)]
final readonly class EnableExtension implements Action
{
    public function __construct(private Extensions $extensions) {}

    protected function handle(EnableExtensionInput $input, Changes $changes): ExtensionDetails
    {
        $extension = $this->extensions->find($input->package) ?? throw new Refused(Refused::NOT_FOUND);
        $changes->of('extension', $extension->id());
        $chosen = array_values(array_unique(array_map(fn (AdministrationChoice $choice): int => $choice->administration, $input->administrations)));
        sort($chosen);

        if ($input->allAdministrations === ($chosen !== [])) {
            throw new Refused(ExtensionRefusal::CHOOSE_ADMINISTRATIONS);
        }

        $seen = array_map(fn (CapabilityChoice $choice): Capability => $choice->capability, $input->capabilities);

        if (Extensions::codes($seen, sorted: true) !== Extensions::codes($extension->declaration->capabilities(), sorted: true) || count($seen) !== count(array_unique(Extensions::codes($seen)))) {
            throw new Refused(ExtensionRefusal::CAPABILITIES_CHANGED);
        }

        if (! $extension->isFromOpenbalans() && ! $input->trustsMaker) {
            throw new Refused(ExtensionRefusal::UNTRUSTED_MAKER);
        }

        if (Administration::query()->whereKey($chosen)->count() !== count($chosen)) {
            throw new Refused(Refused::NOT_FOUND);
        }

        $before = $this->extensions->enable($extension, $chosen);
        $this->extensions->record($changes, $before, $this->extensions->activation($extension->package));

        if (! $extension->isFromOpenbalans()) {
            $changes->changed('trusts_maker', null, $extension->maker());
        }

        return $this->extensions->describe($extension->package) ?? throw new Refused(Refused::NOT_FOUND);
    }
}
