<?php

declare(strict_types=1);

namespace Openbalans\Mcp\Methods;

use Illuminate\Http\Request;
use Laravel\Mcp\Enums\ErrorCode;
use Laravel\Mcp\Exceptions\JsonRpcException;
use Laravel\Mcp\Server\Contracts\Method;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\OutcomeUnknown;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Contracts\Agents\Agent;
use Openbalans\Core\Contracts\Agents\Tool;
use Openbalans\Mcp\Answer;
use Openbalans\Mcp\Language;
use Openbalans\Mcp\ToolName;
use Throwable;

/** Runs one tool of the agent through the runner, which decides, logs and refuses as for any entry point. */
final readonly class CallTool implements Method
{
    public function __construct(private Agent $agent, private Runner $runner, private Request $http) {}

    public function handle(JsonRpcRequest $request, ServerContext $context): JsonRpcResponse
    {
        $name = $request->get('name');
        $arguments = $request->get('arguments', []);
        $tool = $this->tool(is_string($name) ? $name : '');

        if (! $tool instanceof Tool || ! is_array($arguments) || ! is_a($tool->action, Action::class, true)) {
            throw new JsonRpcException('Unknown tool or arguments.', ErrorCode::INVALID_PARAMS->value, $request->id);
        }

        $language = Language::of($this->http);

        try {
            $result = Answer::of($this->runner->run($tool->action, $arguments), (string) ToolName::of($tool->name), $language);
        } catch (Refused $refused) {
            $result = Answer::refused($refused, $language);
        } catch (OutcomeUnknown $unknown) {
            $result = Answer::unknown($unknown->callId, $language);
        } catch (Throwable $failure) {
            // Also while debugging: what failed is for the log, not for the agent.
            report($failure);

            return JsonRpcResponse::error($request->id, ErrorCode::INTERNAL_ERROR->value, 'Something went wrong.');
        }

        return JsonRpcResponse::result($request->id, $result);
    }

    private function tool(string $name): ?Tool
    {
        $operation = ToolName::operation($name);

        return array_find($this->agent->tools(), fn (Tool $tool): bool => $tool->name === $operation);
    }
}
