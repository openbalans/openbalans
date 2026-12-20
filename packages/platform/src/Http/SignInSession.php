<?php

declare(strict_types=1);

namespace Openbalans\Platform\Http;

use Illuminate\Contracts\Session\Session;
use Openbalans\Platform\Actions\SignIns\SignInOutcome;

/** Keeps the token of a sign-in in the session of the browser. The only place where a screen leaves it. */
final readonly class SignInSession
{
    private const string KEY = 'sign_in';

    public function __construct(private Session $session) {}

    public function token(): ?string
    {
        $token = $this->session->get(self::KEY);

        return is_string($token) ? $token : null;
    }

    /** After signing in and after confirming. The session gets a new number and the old one is removed (ASVS 7.2.4). */
    public function start(SignInOutcome $outcome): void
    {
        if ($outcome->token !== null) {
            $this->session->regenerate(destroy: true);
            $this->session->put(self::KEY, $outcome->token);
        }
    }

    /** Removes everything in it and gives it a new number and CSRF token. */
    public function end(): void
    {
        $this->session->invalidate();
        $this->session->regenerateToken();
    }
}
