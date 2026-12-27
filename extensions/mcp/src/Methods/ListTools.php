<?php

declare(strict_types=1);

namespace Openbalans\Mcp\Methods;

use Illuminate\Http\Request;
use Laravel\Mcp\Server\Contracts\Method;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Agents\Agent;
use Openbalans\Mcp\Language;
use Openbalans\Mcp\ToolName;

/** The actions the agent may call now, read again for every request (MCP-1). */
final readonly class ListTools implements Method
{
    public function __construct(private Agent $agent, private Request $http) {}

    public function handle(JsonRpcRequest $request, ServerContext $context): JsonRpcResponse
    {
        $language = Language::of($this->http);
        $tools = [];

        foreach ($this->agent->tools() as $tool) {
            $name = ToolName::of($tool->name);

            if ($name !== null) {
                $tools[] = [
                    'name' => $name,
                    'description' => $tool->description[$language],
                    'inputSchema' => $tool->input,
                    'annotations' => ['readOnlyHint' => $tool->permission === Permission::Read],
                ];
            }
        }

        return JsonRpcResponse::result($request->id, ['tools' => $tools]);
    }
}
