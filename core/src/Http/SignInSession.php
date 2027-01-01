<?php

declare(strict_types=1);

namespace Openbalans\Core\Http;

use Illuminate\Contracts\Session\Session;
use Openbalans\Core\Actions\SignIns\SignInOutcome;

/** Keeps the token of a sign-in in the session of the browser. The only place where a screen leaves it. */
final readonly class SignInSession
{
    private const string KEY = 'sign_in';

    private const string RETURN = 'sign_in_return';

    /** A path on this site only, such as "/oauth/authorize?...", never an address elsewhere. */
    private const string OWN_PATH = '~^/(?![/\\\\])[^\x00-\x20\x7f\\\\]*$~D';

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

    /** Where to go after signing in, because a page needed it first. Kept through start(), which keeps the session's data. */
    public function returnTo(string $path): void
    {
        if (preg_match(self::OWN_PATH, $path) === 1) {
            $this->session->put(self::RETURN, $path);
        }
    }

    public function pullReturn(): ?string
    {
        $path = $this->session->pull(self::RETURN);

        return is_string($path) && preg_match(self::OWN_PATH, $path) === 1 ? $path : null;
    }

    /** Removes everything in it and gives it a new number and CSRF token. */
    public function end(): void
    {
        $this->session->invalidate();
        $this->session->regenerateToken();
    }
}
