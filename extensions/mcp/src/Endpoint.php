<?php

declare(strict_types=1);

namespace Openbalans\Mcp;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Mcp\Server\Transport\HttpTransport;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** Streamable HTTP without sessions: every request carries its bearer token and gets its whole answer (ADR-0018). */
final class Endpoint
{
    public function __invoke(Request $request): SymfonyResponse
    {
        $transport = new HttpTransport($request);
        new Server($transport)->start();

        return $transport->run();
    }

    /** There is nothing to listen to or end, because the server keeps no sessions. */
    public function onlyPost(): Response
    {
        return new Response('', 405, ['Allow' => 'POST']);
    }
}
