<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Administrations;

use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Members\Members;
use Openbalans\Core\Models\Administration;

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
