<?php

declare(strict_types=1);

namespace Tests\Support\SignIns;

use Illuminate\Routing\Route;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;
use Openbalans\Platform\Actions\SignIns\SignInWithPassword;
use Openbalans\Platform\Models\SignIn;
use Openbalans\Platform\Models\User;
use Openbalans\Platform\Runner\FreshSignIn;
use Openbalans\Platform\SignIns\SignIns;
use Openbalans\Platform\SignIns\Visitor;
use stdClass;
use Tests\Support\Installation\HasInstallation;

/** Anna and Bram can sign in, with the password and secret of MakesSignInMethods. Nobody has signed in yet. */
trait HasSignIns
{
    use HasInstallation;
    use MakesSignInMethods;

    protected function setUpSignIns(): void
    {
        $this->travelTo('2026-12-19 12:00:00 UTC');
        $this->useCheapHashes();
        $this->setUpInstallation();
        app()->forgetInstance(FreshSignIn::class);
        $this->giveMethod($this->anna);
        $this->giveMethod($this->bram);
        $this->visit();
    }

    /** What the middleware does for a request. */
    protected function visit(?SignIn $signIn = null, string $ip = '192.0.2.1'): void
    {
        app(Visitor::class)->arrive($ip, 'Invented browser', $signIn);
    }

    protected function tryToSignIn(?string $password = null, ?string $code = null, string $email = 'anna@example.org'): SignInOutcome
    {
        return $this->askOutside($this->guest(), SignInWithPassword::class, ['email' => $email, 'password' => $password ?? self::PASSWORD, 'code' => $code ?? $this->code()]);
    }

    protected function signedIn(User $user): SignIn
    {
        $signIn = SignIn::query()->where('token_hash', hash('sha256', app(SignIns::class)->open($user->id, 'password')))->sole();
        $this->visit($signIn);

        return $signIn;
    }

    /** Every request starts like one to a real server, which remembers nothing of the one before. */
    protected function browse(?string $session = null): static
    {
        $this->defaultCookies = [];
        app('session')->forgetDrivers();
        array_map(app()->forgetInstance(...), ['session.store', Visitor::class, StartSession::class]);
        array_map(fn (Route $route) => $route->flushController(), app('router')->getRoutes()->getRoutes());

        return $session === null ? $this : $this->withCookie(config('session.cookie'), $session);
    }

    /** Reads around the model, to see what is really stored. */
    protected function stored(User $user): stdClass
    {
        return DB::table('users')->where('id', $user->id)->sole();
    }

    protected function countHashChecks(): object
    {
        $counter = new class
        {
            public int $checks = 0;
        };
        Hash::extend('counting', fn (): CountingHasher => new CountingHasher($counter, Hash::driver('argon2id')));
        config(['hashing.driver' => 'counting']);

        return $counter;
    }
}
