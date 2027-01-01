<?php

declare(strict_types=1);

namespace Openbalans\Core\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Openbalans\Core\Agents\OAuth\AgentResources;
use Openbalans\Core\Agents\OAuth\OAuthClients;
use Openbalans\Core\Agents\OAuth\OAuthError;
use Openbalans\Core\Agents\OAuth\TokenEndpoint;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** What an agent's client reads and asks without a session: the descriptions, registering and tokens (ADR-0021). */
final readonly class OAuthController
{
    public function __construct(private AgentResources $resources) {}

    /** RFC 8414. */
    public function authorizationServer(): JsonResponse
    {
        $this->needServing();

        return new JsonResponse([
            'issuer' => $this->resources->issuer(),
            'authorization_endpoint' => $this->resources->endpoint('/oauth/authorize'),
            'token_endpoint' => $this->resources->endpoint('/oauth/token'),
            'registration_endpoint' => $this->resources->endpoint('/oauth/register'),
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
        ], 200, [], JSON_UNESCAPED_SLASHES);
    }

    /** RFC 9728, only while the extension is on. */
    public function protectedResource(string $extension): JsonResponse
    {
        $package = $this->resources->packageOf($extension) ?? throw new NotFoundHttpException;

        return new JsonResponse([
            'resource' => $this->resources->resource($package),
            'authorization_servers' => [$this->resources->issuer()],
            'bearer_methods_supported' => ['header'],
        ], 200, [], JSON_UNESCAPED_SLASHES);
    }

    /** RFC 7591, without signing in: a public client has no secret to protect. */
    public function register(Request $request, OAuthClients $clients): JsonResponse
    {
        $this->needServing();

        try {
            $client = $clients->register($request->isJson() ? $request->json()->all() : []);
        } catch (OAuthError $error) {
            return $this->error($error);
        }

        return $this->noStore(new JsonResponse([
            'client_id' => $client->client_id, 'client_id_issued_at' => $client->created_at->getTimestamp(),
            ...($client->name === '' ? [] : ['client_name' => $client->name]),
            'redirect_uris' => $client->redirect_uris, 'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
        ], 201, [], JSON_UNESCAPED_SLASHES));
    }

    /** RFC 6749 section 5, form-encoded. */
    public function token(Request $request, TokenEndpoint $tokens): JsonResponse
    {
        $this->needServing();

        try {
            return $this->noStore(new JsonResponse($tokens->answer($request->request->all())));
        } catch (OAuthError $error) {
            return $this->error($error);
        }
    }

    private function needServing(): void
    {
        if (! $this->resources->isServing()) {
            throw new NotFoundHttpException;
        }
    }

    private function error(OAuthError $error): JsonResponse
    {
        return $this->noStore(new JsonResponse(['error' => $error->error], $error->status));
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        return $response->header('Cache-Control', 'no-store')->header('Pragma', 'no-cache');
    }
}
