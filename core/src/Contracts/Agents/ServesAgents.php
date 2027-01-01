<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Agents;

/**
 * Implemented next to Declaration by an extension that lets agents in at its own address, /extensions/{vendor}--{name},
 * as the MCP extension does. While it is on, the core describes that address as a resource that agents sign in to with
 * OAuth (RFC 9728), and hands out tokens for it (ADR-0021).
 */
interface ServesAgents {}
