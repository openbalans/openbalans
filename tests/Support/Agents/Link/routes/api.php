<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Openbalans\Core\Actions\Members\ListMembers;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Contracts\Agents\Agent;
use Openbalans\Core\Contracts\Agents\AgentGate;
use Openbalans\Core\Http\Middleware\ActThroughExtension;
use Openbalans\Core\Http\Middleware\IdentifyVisitor;
use Tests\Support\Actions\CreateNote;
use Tests\Support\Actions\ReadNote;
use Tests\Support\Actions\RenameNote;
use Tests\Support\Agents\ReadAsAgent;

// What an MCP extension does, without the protocol: a token in, an action of the agent out. POST without a CSRF token.
Route::post('/call', function (Request $request): array {
    $actions = ['read' => ReadNote::class, 'propose' => CreateNote::class, 'post' => RenameNote::class, 'members' => ListMembers::class];

    try {
        return app(AgentGate::class)->enter((string) $request->bearerToken(), function (Agent $agent) use ($request, $actions): array {
            if ($request->has('tools')) {
                return ['administration' => $agent->administration, 'label' => $agent->label, 'tools' => array_map(get_object_vars(...), $agent->tools())];
            }

            if ($request->string('as')->value() === 'later') {
                dispatch(new ReadAsAgent($request->integer('input.id')));

                return ['dispatched' => true];
            }

            $output = app(Runner::class)->run($actions[$request->string('as')->value()], $request->array('input'), 'Invented reason');

            return ['output' => get_object_vars($output), 'session' => $request->hasSession()];
        });
    } catch (Refused $refused) {
        return ['refusal' => $refused->refusal];
    }
});

// Try to get out of the gate, the stateless group or the address of the extension, or to get a session after all.
Route::post('/without-gate', fn (): string => 'Without the gate')->withoutMiddleware(ActThroughExtension::class.':openbalans/example-link');
Route::post('/without-stateless', fn (): string => 'Without the group')->withoutMiddleware('openbalans-stateless');
Route::post('/with-session', fn (): string => 'With a session')->middleware('web');
Route::post('/with-visitor', fn (): string => 'With the sign-in')->middleware(IdentifyVisitor::class);
Route::getRoutes()->add(new LaravelRoute(['POST'], 'outside-the-link', fn (): string => 'Outside'));
