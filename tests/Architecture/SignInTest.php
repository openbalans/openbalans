<?php

declare(strict_types=1);

use Openbalans\Core\Console\CleanSignIns;
use Openbalans\Core\CoreServiceProvider;
use Openbalans\Core\Http\Controllers\AdminController;
use Openbalans\Core\Http\Controllers\AuthorizeController;
use Openbalans\Core\Http\Controllers\SignInController;
use Openbalans\Core\Http\Middleware\IdentifyClient;
use Openbalans\Core\Http\Middleware\IdentifyVisitor;
use Openbalans\Core\Ledger\Http\EntriesController;
use Openbalans\Core\Models\SignInBrake;
use Openbalans\Core\Queue\JobContext;
use Openbalans\Core\Runner\ActionLog;
use Openbalans\Core\SignIns\Brakes;
use Openbalans\Core\SignIns\RecentSignIn;
use Openbalans\Core\SignIns\SignIns;
use Openbalans\Core\SignIns\Visitor;
use Tests\Support\Actions\ActionClasses;
use Tests\Support\SourceCode;

$root = dirname(__DIR__, 2);

arch('only these reach the brakes (SEC-1)')->expect(SignInBrake::class)->toOnlyBeUsedIn([Brakes::class, CleanSignIns::class]);

it('opens, confirms and ends a sign-in in one class only (SEC-1)', function () use ($root): void {
    $found = array_keys(new SourceCode(name: '~^$a~', text: '~^(token_hash|confirmed_at|revoked_at)$~', code: '~^$a~')->in([$root.'/core/src/SignIns', $root.'/core/src/Actions', $root.'/core/src/Http', $root.'/core/src/Ledger/Http']));

    expect($found)->toBe(['core/src/SignIns/RecentSignIn.php', 'core/src/SignIns/SignIns.php']);
});

it('compares passwords and makes hashes in one class only (SEC-1)', function () use ($root): void {
    $hashes = new SourceCode(name: '~(^|Facades\\\\)Hash$|Hashing\\\\|^\\\\?password_(hash|verify)$~', text: '~^hash$~', code: '~^$a~');

    expect(array_keys($hashes->in(ActionClasses::directories($root))))->toBe(['core/src/SignIns/Passwords.php']);
});

it('tells nobody who is signed in but the middleware, the log and these (SEC-5)', function (): void {
    expect(Visitor::class)->toOnlyBeUsedIn([
        Brakes::class, RecentSignIn::class, SignIns::class, IdentifyVisitor::class, IdentifyClient::class, SignInController::class, AdminController::class,
        AuthorizeController::class, EntriesController::class, ActionLog::class, JobContext::class, CoreServiceProvider::class,
    ]);
});

it('lets only signing in, using a link and looking after the own account decide what the log says or leaves out (AUD-1)', function () use ($root): void {
    $found = array_keys(new SourceCode(name: '~^concluded$~', text: '~^$a~', code: '~^$a~')->in([$root.'/core', $root.'/extensions']));

    expect($found)->toBe(['core/src/Actions/SignIns/StartPasskey.php', 'core/src/Contracts/Actions/Changes.php', 'core/src/Invitations/LinkTries.php', 'core/src/SignIns/OwnMethods.php', 'core/src/SignIns/SignInTry.php']);
});

it('lets only these say that a change in the own account gives no access (AUD-1)', function () use ($root): void {
    $found = array_keys(new SourceCode(name: '~^concludeWithoutChange$~', text: '~^$a~', code: '~^$a~')->in([$root.'/core', $root.'/extensions']));
    $account = 'core/src/Actions/Account/';

    expect($found)->toBe([$account.'RenamePasskey.php', $account.'StartOwnApp.php', $account.'StartOwnPasskey.php', 'core/src/SignIns/OwnMethods.php']);
});
