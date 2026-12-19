<?php

declare(strict_types=1);

// Runs one action as a user on the screen in a process of its own: run-action.php <action> <administration> <user> <input as JSON>.
// Prints "waiting" right before it has to wait for a change of the members in another process.

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Runner\FreshSignIn;
use Tests\Support\Members\AlwaysFresh;

require __DIR__.'/../../../vendor/autoload.php';

$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$app->instance(FreshSignIn::class, new AlwaysFresh);
[, $action, $administration, $user, $input] = $argv;

$hasWaited = false;
$wait = function () use (&$hasWaited): void {
    if (! $hasWaited) {
        $hasWaited = true;
        echo "waiting\n";
    }
};

// Where the process stops while another one changes the members. SQLite and SQL Server already wait before they read the
// role, so they read the new one. The others read the old role first, and only wait for the lock on the administration.
$firstWait = match (DB::getDriverName()) {
    'sqlsrv' => '/\[memberships\]/',
    default => '/administrations.* for (no key )?update/',
};

DB::getDriverName() === 'sqlite'
    ? DB::connection()->beforeStartingTransaction($wait)
    : DB::connection()->beforeExecuting(function (string $query) use ($wait, $firstWait): void {
        if (preg_match($firstWait, $query) === 1) {
            $wait();
        }
    });

try {
    $app->make(Entrance::class)->enter(
        EntryPoint::Screen, new Requester(RequesterKind::User, $user), (int) $administration,
        fn () => $app->make(Runner::class)->run($action, json_decode($input, true, flags: JSON_THROW_ON_ERROR)),
    );
    echo 'succeeded';
} catch (Refused $refused) {
    echo $refused->refusal;
}
