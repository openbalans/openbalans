<?php

declare(strict_types=1);

namespace Tests\Support\Actions\EntryPoints;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Openbalans\Platform\Actions\EntryPoint;

use function Pest\Laravel\postJson;

final class ApiFixture implements EntryPointFixture
{
    public function entryPoint(): EntryPoint
    {
        return EntryPoint::Api;
    }

    public function send(ProvenCall $call): array
    {
        Route::post('/fixtures/api', fn (Request $request): array => $call->enter(
            EntryPoint::Api, $request->array('input'), $request->input('reason'),
        ));

        return postJson('/fixtures/api', ['input' => $call->input, 'reason' => $call->reason])->assertOk()->json();
    }
}
