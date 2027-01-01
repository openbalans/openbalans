<?php

declare(strict_types=1);

namespace Openbalans\Core\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Openbalans\Core\Actions\Administrations\ListMyAdministrations;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\SignIns\SignInOutcome;
use Openbalans\Core\Actions\SignIns\SignInWithPasskey;
use Openbalans\Core\Actions\SignIns\SignInWithPassword;
use Openbalans\Core\Actions\SignIns\SignOut;
use Openbalans\Core\Actions\SignIns\StartPasskey;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Http\SignInSession;
use Openbalans\Core\Installation\AppUrl;
use Openbalans\Core\SignIns\Visitor;
use SensitiveParameter;

/** The screens for signing in and out. */
final readonly class SignInController
{
    public function __construct(private Entrance $entrance, private Runner $runner, private Visitor $visitor, private SignInSession $session, private AppUrl $appUrl) {}

    public function home(): Response|RedirectResponse
    {
        return $this->isSignedIn()
            ? $this->page('signed-in', ['administrations' => $this->run(ListMyAdministrations::class, [])->administrations])
            : redirect()->route('sign_in');
    }

    public function showPasskey(): Response|RedirectResponse
    {
        return match (true) {
            $this->isSignedIn() => redirect()->route('home'),
            ! $this->appUrl->allowsPasskeys() => redirect()->route('sign_in.password'),
            default => $this->page('passkey', ['host' => $this->appUrl->host()]),
        };
    }

    public function showPassword(): Response|RedirectResponse
    {
        return $this->isSignedIn()
            ? redirect()->route('home')
            : $this->page('password', ['host' => $this->appUrl->host(), 'allowsPasskeys' => $this->appUrl->allowsPasskeys()]);
    }

    public function startPasskey(): JsonResponse
    {
        try {
            return JsonResponse::fromJsonString($this->run(StartPasskey::class, [])->options)->header('Cache-Control', 'no-store');
        } catch (Refused $refused) {
            return new JsonResponse(['code' => $refused->refusal], 409);
        }
    }

    public function withPasskey(Request $request): Response|RedirectResponse
    {
        return $this->signIn($request, SignInWithPasskey::class, ['answer'], 'passkey-failure');
    }

    public function withPassword(Request $request): Response|RedirectResponse
    {
        return $this->signIn($request, SignInWithPassword::class, ['email', 'password', 'code'], 'code');
    }

    public function signOut(): RedirectResponse
    {
        if ($this->isSignedIn()) {
            $this->run(SignOut::class, []);
            $this->session->end();
        }

        return redirect()->route('sign_in');
    }

    /**
     * @template TInput of Input
     *
     * @param  class-string<Action<TInput, SignInOutcome>>  $action
     * @param  list<string>  $fields
     * @param  string  $view  what htmx puts in the page after a failure
     */
    private function signIn(Request $request, string $action, array $fields, string $view): Response|RedirectResponse
    {
        if (! $this->isSignedIn()) {
            $outcome = $this->outcome($action, $request->only($fields));

            if ($outcome->token === null) {
                // Also when the IP address has to wait: only a 422 gets into the page (ADR-0005).
                return $this->page($view, [
                    'hasFailed' => true, 'isHidden' => $outcome->secondsToWait !== null, 'minutes' => $outcome->secondsToWait === null ? null : (int) ceil($outcome->secondsToWait / 60),
                ], 422);
            }

            $this->session->start($outcome);
        }

        // A whole new page, because the session and its CSRF token are new. Back to where signing in was asked, if anywhere.
        $return = $this->session->pullReturn();
        $to = $return === null ? route('home') : url($return);

        return $request->hasHeader('HX-Request') ? response()->noContent()->header('HX-Redirect', $to) : redirect()->to($to);
    }

    /**
     * Input that nobody can have typed on our page gets the same answer as any other failure.
     *
     * @template TInput of Input
     *
     * @param  class-string<Action<TInput, SignInOutcome>>  $action
     * @param  array<mixed>  $input
     */
    private function outcome(string $action, #[SensitiveParameter] array $input): SignInOutcome
    {
        try {
            return $this->run($action, $input);
        } catch (Refused $refused) {
            return $refused->refusal === Refused::INVALID_INPUT ? new SignInOutcome(null, SignInOutcome::FAILED, null) : throw $refused;
        }
    }

    /**
     * @template TInput of Input
     * @template TOutput of Output
     *
     * @param  class-string<Action<TInput, TOutput>>  $action
     * @param  array<mixed>  $input
     * @return TOutput
     */
    private function run(string $action, #[SensitiveParameter] array $input): Output
    {
        return $this->entrance->enterInstallation(EntryPoint::Screen, $this->visitor->requester(), fn (): Output => $this->runner->run($action, $input));
    }

    private function isSignedIn(): bool
    {
        return $this->visitor->signIn() !== null;
    }

    /**
     * Not stored by the browser either, or its back button would show a page with the password still in it.
     *
     * @param  array<string, mixed>  $data
     */
    private function page(string $view, array $data = [], int $status = 200): Response
    {
        return response()->view("openbalans::sign-in.{$view}", $data, $status)->header('Cache-Control', 'no-store');
    }
}
