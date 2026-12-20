<?php

declare(strict_types=1);

use Openbalans\Platform\Console\CleanSignIns;
use Openbalans\Platform\Http\Controllers\SignInController;
use Openbalans\Platform\Http\Middleware\IdentifyVisitor;
use Openbalans\Platform\Models\SignInBrake;
use Openbalans\Platform\PlatformServiceProvider;
use Openbalans\Platform\Queue\JobContext;
use Openbalans\Platform\Runner\ActionLog;
use Openbalans\Platform\SignIns\Brakes;
use Openbalans\Platform\SignIns\RecentSignIn;
use Openbalans\Platform\SignIns\SignIns;
use Openbalans\Platform\SignIns\Visitor;
use Tests\Support\Actions\ActionClasses;
use Tests\Support\SourceCode;

$root = dirname(__DIR__, 2);

arch('only these reach the brakes (SEC-1)')->expect(SignInBrake::class)->toOnlyBeUsedIn([Brakes::class, CleanSignIns::class]);

it('opens, confirms and ends a sign-in in one class only (SEC-1)', function () use ($root): void {
    $found = array_keys(new SourceCode(name: '~^$a~', text: '~^(token_hash|confirmed_at|revoked_at)$~', code: '~^$a~')->in([$root.'/packages/platform/src/SignIns', $root.'/packages/platform/src/Actions', $root.'/packages/platform/src/Http']));

    expect($found)->toBe(['packages/platform/src/SignIns/RecentSignIn.php', 'packages/platform/src/SignIns/SignIns.php']);
});

it('compares passwords and makes hashes in one class only (SEC-1)', function () use ($root): void {
    $hashes = new SourceCode(name: '~(^|Facades\\\\)Hash$|Hashing\\\\|^\\\\?password_(hash|verify)$~', text: '~^hash$~', code: '~^$a~');

    expect(array_keys($hashes->in(ActionClasses::directories($root))))->toBe(['packages/platform/src/SignIns/Passwords.php']);
});

it('tells nobody who is signed in but the middleware, the log and these (SEC-5)', function (): void {
    expect(Visitor::class)->toOnlyBeUsedIn([
        Brakes::class, RecentSignIn::class, SignIns::class, IdentifyVisitor::class, SignInController::class,
        ActionLog::class, JobContext::class, PlatformServiceProvider::class,
    ]);
});

it('lets only signing in, using a link and looking after the own account decide what the log says or leaves out (AUD-1)', function () use ($root): void {
    $found = array_keys(new SourceCode(name: '~^concluded$~', text: '~^$a~', code: '~^$a~')->in([$root.'/app', $root.'/extensions', $root.'/packages']));

    expect($found)->toBe(['packages/contracts/src/Actions/Changes.php', 'packages/platform/src/Actions/SignIns/StartPasskey.php', 'packages/platform/src/Invitations/LinkTries.php', 'packages/platform/src/SignIns/OwnMethods.php', 'packages/platform/src/SignIns/SignInTry.php']);
});

it('lets only these say that a change in the own account gives no access (AUD-1)', function () use ($root): void {
    $found = array_keys(new SourceCode(name: '~^concludeWithoutChange$~', text: '~^$a~', code: '~^$a~')->in([$root.'/app', $root.'/extensions', $root.'/packages']));
    $account = 'packages/platform/src/Actions/Account/';

    expect($found)->toBe([$account.'RenamePasskey.php', $account.'StartOwnApp.php', $account.'StartOwnPasskey.php', 'packages/platform/src/SignIns/OwnMethods.php']);
});
