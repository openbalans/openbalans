<?php

declare(strict_types=1);

namespace Openbalans\Core\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Openbalans\Core\Actions\Administrations\ListMyAdministrations;
use Openbalans\Core\Actions\Administrations\MyAdministration;
use Openbalans\Core\Actions\Agents\AgentRefusal;
use Openbalans\Core\Actions\Agents\GrantAgent;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Members\Role;
use Openbalans\Core\Agents\OAuth\AgentResources;
use Openbalans\Core\Agents\OAuth\AuthorizationCodes;
use Openbalans\Core\Agents\OAuth\AuthorizationRequest;
use Openbalans\Core\Agents\OAuth\OAuthClients;
use Openbalans\Core\Agents\OAuth\OAuthError;
use Openbalans\Core\Agents\OAuth\RedirectUris;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Http\Middleware\SecurityHeaders;
use Openbalans\Core\Http\SignInSession;
use Openbalans\Core\Installation\AppUrl;
use Openbalans\Core\SignIns\Visitor;

/**
 * Where a person signs an agent's client in: which administrations, and whether it may propose there (ADR-0021). The
 * decision runs agents.grant through the runner (ARC-2); this class only reads the form and chooses the page.
 */
final readonly class AuthorizeController
{
    /** What the page can say about a refusal, with its status; anything else is an error. */
    private const array EXPLAINED = [
        Refused::INVALID_INPUT => 422, Refused::NEEDS_FRESH_SIGN_IN => 422, Refused::NOT_FOUND => 404, AgentRefusal::OWNER_ONLY => 403, Refused::FORBIDDEN => 403,
    ];

    /** The part of the form an error is about; another one is about the administrations. */
    private const array ERROR_IN = [AgentRefusal::OWNER_ONLY => 'scope', Refused::NEEDS_FRESH_SIGN_IN => 'form'];

    public function __construct(
        private OAuthClients $clients,
        private AgentResources $resources,
        private AuthorizationCodes $codes,
        private Entrance $entrance,
        private Runner $runner,
        private Visitor $visitor,
        private SignInSession $session,
        private AppUrl $appUrl,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        try {
            $authorization = AuthorizationRequest::of($request->query(), $this->clients, $this->resources);
        } catch (OAuthError $error) {
            return $this->failed($error);
        }

        if ($this->visitor->signIn() === null) {
            return $this->toSignIn($authorization);
        }

        return $this->consent($authorization, $this->chosen([]));
    }

    public function decide(Request $request): Response|RedirectResponse
    {
        try {
            $authorization = AuthorizationRequest::of($request->post(), $this->clients, $this->resources);
        } catch (OAuthError $error) {
            return $this->failed($error);
        }

        if ($this->visitor->signIn() === null) {
            return $this->toSignIn($authorization);
        }

        if ($request->input('decision') !== 'allow') {
            return redirect()->away(AuthorizationRequest::back($authorization->redirectUri, array_filter(['error' => 'access_denied', 'state' => $authorization->state], is_string(...))));
        }

        $chosen = $this->chosen($request->input('administrations'));
        $propose = $request->input('scope') === 'propose';

        try {
            $granted = $this->run(GrantAgent::class, [
                'client' => $authorization->client->id, 'label' => $authorization->label(), 'extension' => $authorization->package,
                'administrations' => array_map(fn (int $administration): array => ['administration' => $administration], $chosen), 'propose' => $propose,
            ]);
        } catch (Refused $refused) {
            $status = self::EXPLAINED[$refused->refusal] ?? throw $refused;
            $error = isset($refused->fields['administrations']) ? 'choose_administration' : $refused->refusal;

            return $this->consent($authorization, $chosen, $propose, $error, $status);
        }

        return redirect()->away($authorization->answer($this->codes->issue($authorization, $granted->id)));
    }

    /**
     * Never a redirect before the person acted, also not to a known address, so this page cannot send anybody on
     * (RFC 9700 section 4.11). With a known address, a link back carries the error.
     */
    private function failed(OAuthError $error): Response
    {
        $back = $error->redirectUri === null ? null : AuthorizationRequest::back($error->redirectUri, array_filter(['error' => $error->error, 'state' => $error->state], is_string(...)));

        return $this->page(['isBroken' => true, 'back' => $back, 'backHost' => $error->redirectUri === null ? null : RedirectUris::host($error->redirectUri)], 400);
    }

    /** Back to exactly this request after signing in; a form that was sent becomes the same request again. */
    private function toSignIn(AuthorizationRequest $authorization): RedirectResponse
    {
        $this->session->returnTo('/oauth/authorize?'.http_build_query($authorization->fields(), encoding_type: PHP_QUERY_RFC3986));

        return redirect()->route('sign_in');
    }

    /** @param  list<int>  $chosen */
    private function consent(AuthorizationRequest $authorization, array $chosen, bool $propose = false, ?string $error = null, int $status = 200): Response
    {
        $administrations = array_map(fn (MyAdministration $books): array => [
            'id' => $books->administration, 'name' => $books->name, 'role' => $books->role->value, 'isOwner' => $books->role === Role::Owner,
            'isChecked' => in_array($books->administration, $chosen, true),
        ], $this->run(ListMyAdministrations::class, [])->administrations);

        if (count($administrations) === 1) {
            $administrations[0]['isChecked'] = true;
        }

        // Giving access or denying sends the browser on to the client.
        request()->attributes->set(SecurityHeaders::FORM_ACTION, [RedirectUris::origin($authorization->redirectUri)]);

        return $this->page([
            'isBroken' => false, 'error' => $error, 'errorIn' => self::ERROR_IN[$error] ?? ($error === null ? null : 'administrations'),
            'fields' => $authorization->fields(), 'name' => $authorization->client->name, 'extension' => $this->resources->name($authorization->package, app()->getLocale()),
            'host' => RedirectUris::host($authorization->redirectUri), 'isOwnComputer' => RedirectUris::isOwnComputer($authorization->redirectUri),
            'administrations' => $administrations,
            // Only with an owned one chosen, because the choice is hidden otherwise.
            'propose' => $propose && array_any($administrations, fn (array $books): bool => $books['isOwner'] && $books['isChecked']),
        ], $status);
    }

    /** @return list<int> */
    private function chosen(mixed $input): array
    {
        $numbers = is_array($input) ? array_filter($input, fn (mixed $value): bool => is_string($value) && preg_match('/^[1-9]\d{0,17}$/D', $value) === 1) : [];

        return array_values(array_unique(array_map(intval(...), $numbers)));
    }

    /**
     * @template TInput of Input
     * @template TOutput of Output
     *
     * @param  class-string<Action<TInput, TOutput>>  $action
     * @param  array<mixed>  $input
     * @return TOutput
     */
    private function run(string $action, array $input): Output
    {
        return $this->entrance->enterInstallation(EntryPoint::Screen, $this->visitor->requester(), fn (): Output => $this->runner->run($action, $input));
    }

    /**
     * Not stored by the browser, because it holds the request of the client.
     *
     * @param  array<string, mixed>  $data
     */
    private function page(array $data, int $status): Response
    {
        return response()->view('openbalans::oauth.authorize', [...$data, 'appHost' => $this->appUrl->host()], $status)->header('Cache-Control', 'no-store');
    }
}
