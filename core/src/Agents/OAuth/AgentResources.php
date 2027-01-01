<?php

declare(strict_types=1);

namespace Openbalans\Core\Agents\OAuth;

use Openbalans\Core\Contracts\Agents\ServesAgents;
use Openbalans\Core\Extensions\Extensions;
use Openbalans\Core\Extensions\Installed;
use Openbalans\Core\Installation\AppUrl;

/**
 * The addresses of this authorization server and of the extensions that agents sign in to (RFC 8414, RFC 9728). From
 * APP_URL, never from the host name of a request, which a client can make up.
 */
final readonly class AgentResources
{
    public function __construct(private Extensions $extensions, private AppUrl $appUrl) {}

    public function issuer(): string
    {
        return $this->appUrl->url();
    }

    public function endpoint(string $path): string
    {
        return $this->issuer().$path;
    }

    public function resource(string $package): string
    {
        return $this->issuer().'/extensions/'.Installed::idOf($package);
    }

    /** With the path of the resource inserted, as RFC 9728 section 3.1 describes. */
    public function metadata(string $package): string
    {
        return $this->issuer().'/.well-known/oauth-protected-resource/extensions/'.Installed::idOf($package);
    }

    /** The package of an extension that serves agents and is on, by its resource; otherwise null. */
    public function package(string $resource): ?string
    {
        return $this->find(fn (Installed $extension): bool => $this->resource($extension->package) === $resource);
    }

    /** The same, by the id in its address, such as "openbalans--mcp". */
    public function packageOf(string $id): ?string
    {
        return $this->find(fn (Installed $extension): bool => $extension->id() === $id);
    }

    /** The name that the extension declares, for the person who gives access through it. */
    public function name(string $package, string $language): string
    {
        foreach ($this->extensions->installed() as $extension) {
            if ($extension->package === $package) {
                return $extension->declaration->name()[$language === 'en' ? 'en' : 'nl'];
            }
        }

        return $package;
    }

    /** Whether an extension that serves agents is on; otherwise this installation knows no OAuth. */
    public function isServing(): bool
    {
        return $this->find(fn (): bool => true) !== null;
    }

    /** @param  callable(Installed): bool  $matches */
    private function find(callable $matches): ?string
    {
        foreach ($this->extensions->installed() as $extension) {
            if ($extension->declaration instanceof ServesAgents && $matches($extension) && $this->extensions->isOn($extension->package)) {
                return $extension->package;
            }
        }

        return null;
    }
}
