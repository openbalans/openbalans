# ADR-0019: The MCP extension on laravel/mcp

Date: 2026-12-27. Status: proposed. Adds to ADR-0017 and ADR-0018, and changes the wiring of ADR-0017.

## Context

A person's own agent reaches the actions through MCP (AI-3). ADR-0018 gave the gate; the protocol itself is next. MCP is JSON-RPC over Streamable HTTP, with versions that change several times a year. Touches MCP-1 to MCP-7, AI-1, AI-5, AI-7, ARC-1, SEC-5, SUP-2 and SUP-3.

## Decision

- **Package** `openbalans/mcp` in `extensions/mcp`, required by the root through the path repository. It declares reading and proposing only, and uses `Contracts` only (ARC-1).
- **Dependency** `laravel/mcp` 1.4.0, the newest release older than seven days (SUP-2), MIT, maintained by the Laravel team. Only the extension may use it, which an architecture test checks. It brings `symfony/yaml`.
- **Server** at `/extensions/openbalans--mcp` in `routes/api.php`, without a session. After the origin check and before anything else of the request is read, the middleware hands the bearer token to `AgentGate::enter` and makes the whole answer inside it. An unknown or revoked token gets 401, the brake of ADR-0018 429, and more than 60 calls a minute on one connection 429 too, all without a body. That last brake is in the core gate, per connection (adds to ADR-0018), because an extension has no cache of its own (DATA-2). Only `initialize`, `server/discover`, `ping`, `tools/list` and `tools/call` exist: no resources, prompts or subscriptions, so nothing streams after the gate closes.
- **Tools** are `Agent::tools()`, read on every request. A dot in the name becomes a hyphen, such as `entries-draft`; operation names have no hyphen, so the mapping is reversible and two tools cannot share a name. A name that would not map back exactly, or is longer than 64, is left out. The description follows `Accept-Language`, otherwise Dutch; reading tools carry `readOnlyHint`.
- **Calls** go through the runner, which decides and logs as for any entry point. The output comes as it is, totals and source references included (MCP-4), as `structuredContent` and as JSON text. A refusal is a tool error with its code, our own message and its fields; an unknown outcome gives the call id. Any other failure is reported and gives a fixed internal error, also with `APP_DEBUG` on. Never a trace.
- **Untrusted text** (MCP-5): every text in an output becomes `{"untrusted_text": "..."}`, unless it has the fixed shape of an id, date, amount, currency, requester such as `user:5`, or fingerprint. In the JSON text for the model, control and format characters show as escapes. The instructions say so. The server never calls a tool by itself.
- **Wiring** (changes ADR-0017): the core registers views and translations of every installed extension and no longer asks the database at boot. Analysis without a database and workers that run on while an extension is turned on both stay right; on or off is decided per request.

## Consequences

- Installed is not on: the routes answer 404 until an administrator turns the extension on (ADR-0017).
- The root does not discover `McpServiceProvider`, as for laravel/passkeys: it would add global middleware, commands and views while the extension is off, and the extension needs none of it. Another installation should add `laravel/mcp` to `extra.laravel.dont-discover` too. If it does not, its middleware only acts on 401 answers of MCP routes and on Passport routes, so the extension stays harmless while off.
- No idempotency key yet (API-3, which comes with the API): a retry after a timeout can make a second draft. A draft is never final, so a person sees and removes the duplicate before posting.
- Open point, MCP-7: the action log keeps every call with the agent, the entry point, the extension and the entry as subject, and nothing deletes it. But no trigger refuses deleting from it yet, as one does for final entries.
- Connecting Claude Code: turn the extension on with `php artisan openbalans:enable-extension openbalans/mcp --all`, make a token with `php artisan openbalans:connect-agent anna@example.test 1 --label="Claude Code"` (`--propose` to draft as well), then run `claude mcp add --transport http openbalans https://openbalans.example/extensions/openbalans--mcp --header "Authorization: Bearer obagent_..."`.

## Alternatives

- **JSON-RPC and MCP ourselves:** no dependency, but every protocol version, the header checks and the origin check would be ours to keep up with.
