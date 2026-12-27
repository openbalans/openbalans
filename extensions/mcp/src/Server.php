<?php

declare(strict_types=1);

namespace Openbalans\Mcp;

use Composer\InstalledVersions;
use Illuminate\Http\Request;
use Laravel\Mcp\Server as McpServer;
use Laravel\Mcp\Server\Methods\Discover;
use Laravel\Mcp\Server\Methods\Initialize;
use Laravel\Mcp\Server\Methods\Ping;
use Openbalans\Mcp\Methods\CallTool;
use Openbalans\Mcp\Methods\ListTools;

/** Tools only: no resources, prompts or subscriptions, so every answer is complete when the request ends. */
final class Server extends McpServer
{
    protected string $name = 'Openbalans';

    protected array $capabilities = [self::CAPABILITY_TOOLS => ['listChanged' => false]];

    protected array $methods = [
        'initialize' => Initialize::class,
        'server/discover' => Discover::class,
        'ping' => Ping::class,
        'tools/list' => ListTools::class,
        'tools/call' => CallTool::class,
    ];

    protected function boot(): void
    {
        $this->version = InstalledVersions::getPrettyVersion('openbalans/mcp') ?? $this->version;
        $this->instructions = __('openbalans--mcp::messages.instructions', locale: Language::of(app(Request::class)));
    }
}
