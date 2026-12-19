<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\Changes;
use Openbalans\Contracts\Actions\Output;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Runner\Permissions;
use Tests\Support\Actions\FixedPermissions;
use Tests\Support\Actions\NoteInput;
use Tests\Support\Actions\Probe;
use Tests\Support\LedgerRows;
use Tests\Support\RefreshesLedger;

pest()->use(RefreshesLedger::class);

it('stores nothing and logs a failure when an action hides that a database rule refused a nested one (LED-1, AUD-1)', function (): void {
    $administration = LedgerRows::administration();
    app()->instance(Permissions::class, new FixedPermissions(Permission::cases()));
    app()->instance('probe', function (Changes $changes, Runner $runner, NoteInput $input): void {
        $changes->of('note', $input->id);

        if ($input->id === 2) {
            LedgerRows::finalize(LedgerRows::draft(LedgerRows::period(), []));
        }

        LedgerRows::february();
        rescue(fn (): Output => $runner->run(Probe::class, ['id' => 2]), report: false);
    });

    $run = fn () => app(Entrance::class)->enter(EntryPoint::Screen, new Requester(RequesterKind::User, '1'), $administration,
        fn () => app(Runner::class)->run(Probe::class, ['id' => 1]));

    expect($run)->toThrow(QueryException::class, 'LED-1:')
        ->and(DB::transactionLevel())->toBe(0)
        ->and(DB::table('periods')->count())->toBe(0)
        ->and(DB::table('action_log')->pluck('result')->unique()->all())->toBe(['failed']);
});
