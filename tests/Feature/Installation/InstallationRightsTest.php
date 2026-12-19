<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\InstallationRight;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Accounts\GrantRight;
use Openbalans\Platform\Actions\Accounts\RevokeRight;
use Openbalans\Platform\Actions\Accounts\RightOutput;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Installation\InstallationRefusal;
use Openbalans\Platform\Actions\Probes\InstallationProbe;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Installation\InstallationRights;
use Openbalans\Platform\Runner\FreshSignIn;
use Openbalans\Platform\Runner\NoFreshSignIn;
use Tests\Support\Actions\EntryPoints\SameEverywhere;
use Tests\Support\Installation\HasInstallation;

pest()->use(HasInstallation::class);

beforeEach(function (): void {
    $this->setUpInstallation();
    $this->rightsOf = fn (int $user): array => DB::table('installation_rights')->where('user_id', $user)->orderBy('id')->pluck('granted_by', 'right')->map(fn (mixed $id): ?int => $id === null ? null : (int) $id)->all();
});

it('behaves the same through every entry point (ARC-2)', function (): void {
    $eva = new Requester(RequesterKind::User, (string) $this->eva->id);
    $input = ['user' => $this->bram->id, 'right' => 'create_administrations'];

    SameEverywhere::prove(GrantRight::class, $input, new RightOutput($this->bram->id, true, false), requester: $eva);
    SameEverywhere::prove(RevokeRight::class, $input, new RightOutput($this->bram->id, false, false), requester: $eva);
    SameEverywhere::prove(GrantRight::class, [...$input, 'user' => 999_999], new Refused(Refused::NOT_FOUND), requester: $eva);
});

it('grants a right once, with who granted it, and revokes it (AUD-1)', function (): void {
    $input = ['user' => $this->bram->id, 'right' => 'create_administrations'];

    $this->askOutside($this->eva, GrantRight::class, $input);
    $this->askOutside($this->eva, GrantRight::class, $input);
    expect(($this->rightsOf)($this->bram->id))->toBe(['create_administrations' => $this->eva->id]);

    $this->askOutside($this->eva, RevokeRight::class, $input);
    expect(($this->rightsOf)($this->bram->id))->toBe([])
        ->and($this->securityLog()->map(fn (stdClass $row): array => [$row->action, $row->subject_type, $row->subject_id, json_decode((string) $row->changes, true)['create_administrations']])->all())->toBe([
            ['accounts.grant_right', 'user', (string) $this->bram->id, ['old' => false, 'new' => true]],
            ['accounts.grant_right', 'user', (string) $this->bram->id, ['old' => true, 'new' => true]],
            ['accounts.revoke_right', 'user', (string) $this->bram->id, ['old' => true, 'new' => false]],
        ]);
});

it('takes effect from the next call on (SEC-5)', function (): void {
    $this->give($this->bram, InstallationRight::ManageInstallation);
    $input = ['user' => $this->eva->id, 'right' => 'manage_installation'];
    $this->askOutside($this->eva, RevokeRight::class, $input);

    expect($this->refusal(fn () => $this->askOutside($this->eva, GrantRight::class, $input))->refusal)->toBe(Refused::FORBIDDEN);
});

it('keeps the last administrator, but not the last right to create administrations', function (): void {
    $revoke = fn (string $right) => $this->askOutside($this->eva, RevokeRight::class, ['user' => $this->eva->id, 'right' => $right]);

    expect($this->refusal(fn () => $revoke('manage_installation'))->refusal)->toBe(InstallationRefusal::LAST_ADMINISTRATOR)
        ->and(array_keys(($this->rightsOf)($this->eva->id)))->toBe(['create_administrations', 'manage_installation']);

    $revoke('create_administrations');
    $this->give($this->bram, InstallationRight::ManageInstallation);
    $revoke('manage_installation');

    expect(($this->rightsOf)($this->eva->id))->toBe([]);
});

it('revokes a right that somebody does not have, also when there is one administrator', function (): void {
    $output = $this->askOutside($this->eva, RevokeRight::class, ['user' => $this->bram->id, 'right' => 'manage_installation']);

    expect($output->manageInstallation)->toBeFalse();
});

it('needs a person on the screen with a fresh sign-in (MCP-3, SEC-3)', function (string $action): void {
    $input = ['user' => $this->bram->id, 'right' => 'manage_installation'];
    expect($this->refusal(fn () => $this->askOutside($this->eva, $action, $input, EntryPoint::Api))->refusal)->toBe(Refused::NEEDS_CONFIRMATION);

    app()->instance(FreshSignIn::class, new NoFreshSignIn);
    expect($this->refusal(fn () => $this->askOutside($this->eva, $action, $input))->refusal)->toBe(Refused::NEEDS_FRESH_SIGN_IN);
})->with([GrantRight::class, RevokeRight::class]);

it('reads the right again with a lock before a change, but takes none for somebody without it (SEC-5)', function (): void {
    $this->probe(fn (Changes $changes): Changes => $changes->of('installation', 1));
    $selects = function ($who): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        rescue(fn () => $this->askOutside($who, InstallationProbe::class, ['id' => 1]), report: false);
        DB::disableQueryLog();

        return collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query): bool => str_starts_with($query, 'select') && str_contains($query, 'installation_rights'))->values()->all();
    };
    // SQLite has one writer at a time, so it needs no lock.
    $isLocked = fn (string $query): bool => preg_match('/ for update| with\\(rowlock,updlock/', $query) === 1 || DB::getDriverName() === 'sqlite';
    $own = $selects($this->eva);

    expect($selects($this->anna))->toHaveCount(1)->and($own)->toHaveCount(2)
        ->and($isLocked($own[1]))->toBeTrue()
        ->and(preg_match('/for update|updlock/', $own[0]))->toBe(0);
});

it('writes rights in an action only (ARC-2)', function (): void {
    expect(fn () => app(InstallationRights::class)->set($this->bram->id, InstallationRight::ManageInstallation, true))->toThrow(LogicException::class, 'outside an action')
        ->and(($this->rightsOf)($this->bram->id))->toBe([]);
});
