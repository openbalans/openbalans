<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions\Administrations;

use Openbalans\Contracts\Actions\Action;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Operation;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Platform\Members\Members;
use Openbalans\Platform\Models\Administration;

/** @implements Action<RenameAdministrationInput, AdministrationOutput> */
#[Operation('administrations.rename', Permission::Manage)]
final readonly class RenameAdministration implements Action
{
    public function __construct(private Members $members) {}

    protected function handle(RenameAdministrationInput $input, Changes $changes): AdministrationOutput
    {
        $administration = Administration::query()->lockForNoKeyUpdate()->findOrFail($this->members->administration());
        $changes->of('administration', $administration->id)->changed('name', $administration->name, $input->name);
        $administration->update(['name' => $input->name]);

        return new AdministrationOutput($administration->id, $administration->name);
    }
}
