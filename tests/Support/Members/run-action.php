<?php

declare(strict_types=1);

// Runs one action in a process of its own: run-action.php <action> <administration, or 0 for none> <user, "guest" or "command"> <input as JSON>.
// Prints "waiting" right before it has to wait for another process.

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Invitations\AcceptAsNew;
use Openbalans\Core\Actions\Invitations\AcceptedAsNew;
use Openbalans\Core\Actions\Invitations\AcceptedInvitation;
use Openbalans\Core\Actions\Invitations\AcceptInvitation;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Actions\SignIns\SignInOutcome;
use Openbalans\Core\Actions\SignIns\SignInWithPasskey;
use Openbalans\Core\Actions\SignIns\SignInWithPassword;
use Openbalans\Core\Actions\Users\Recover;
use Openbalans\Core\Actions\Users\Recovered;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Models\SignIn;
use Openbalans\Core\Runner\FreshSignIn;
use Openbalans\Core\SignIns\Visitor;
use Tests\Support\Installation\GuestActions;
use Tests\Support\Members\AlwaysFresh;

require __DIR__.'/../../../vendor/autoload.php';
require __DIR__.'/../Installation/probes.php';

$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$app->instance(FreshSignIn::class, new AlwaysFresh);
GuestActions::allow($app, ['probes.use_link', 'sign_in.with_password', 'sign_in.with_passkey', 'invitations.accept_as_new', 'users.recover']);
config(['hashing.argon.memory' => 8, 'hashing.argon.time' => 1]);
[, $action, $administration, $user, $input] = $argv;

$hasWaited = false;
$wait = function () use (&$hasWaited): void {
    if (! $hasWaited) {
        $hasWaited = true;
        echo "waiting\n";
    }
};

// Where the process stops while another one is busy. Inside an administration, SQLite and SQL Server already wait before
// they read the role, so they read the new one. The others read the old role first and then wait for the administration.
// Signing in and accepting a link first lock the brake of the IP address, and then the one of the email address.
// Changing the own account first locks the user. SQL Server already waits there, and in accepting with an account, when it reads the sign-in.
// Outside an administration, the first lock is the one on the installation or the administration. SQL Server can already
// wait before that, when it reads an invitation or a right that the other one changed.
$firstWait = match (true) {
    $action === AcceptInvitation::class && DB::getDriverName() === 'sqlsrv' => '/\[sign_ins\]/',
    in_array($action, [SignInWithPassword::class, SignInWithPasskey::class, AcceptAsNew::class, AcceptInvitation::class, Recover::class], true) => '/sign_in_brakes/',
    str_contains($action, '\\Account\\') => DB::getDriverName() === 'sqlsrv' ? '/\[sign_ins\]/' : '/people[`"].* for (no key )?update/',
    DB::getDriverName() !== 'sqlsrv' => '/(installation|administrations)[`"].* for (no key )?update/',
    (int) $administration === 0 => '/\[(invitations|installation_rights|people)\]|\[(installation|administrations)\] with/',
    default => '/\[memberships\]/',
};

DB::getDriverName() === 'sqlite'
    ? DB::connection()->beforeStartingTransaction($wait)
    : DB::connection()->beforeExecuting(function (string $query) use ($wait, $firstWait): void {
        if (preg_match($firstWait, $query) === 1) {
            $wait();
        }
    });

$app->make(Visitor::class)->arrive((string) getenv('VISITOR_IP'), null, SignIn::query()->find((int) getenv('VISITOR_SIGN_IN')));

try {
    $requester = new Requester(['guest' => RequesterKind::Guest, 'command' => RequesterKind::System][$user] ?? RequesterKind::User, $user);
    $entryPoint = $user === 'command' ? EntryPoint::Command : EntryPoint::Screen;
    $run = fn () => $app->make(Runner::class)->run($action, json_decode($input, true, flags: JSON_THROW_ON_ERROR));
    $output = (int) $administration === 0
        ? $app->make(Entrance::class)->enterInstallation($entryPoint, $requester, $run)
        : $app->make(Entrance::class)->enter($entryPoint, $requester, (int) $administration, $run);
    echo match (true) {
        $output instanceof SignInOutcome => $output->failure,
        $output instanceof AcceptedAsNew, $output instanceof AcceptedInvitation, $output instanceof Recovered => $output->failure?->code,
        default => null,
    } ?? 'succeeded';
} catch (Refused $refused) {
    echo $refused->refusal;
}
