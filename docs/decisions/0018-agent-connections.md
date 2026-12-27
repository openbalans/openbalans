# ADR-0018: Agent connections, the agent gate and stateless extension routes

Date: 2026-12-28. Status: proposed. Adds to ADR-0006, ADR-0007, ADR-0009 and ADR-0017.

## Context

A person wants their own agent, such as an AI assistant, to read and draft through the actions (AI-3) before the booking screens exist. The MCP extension that serves it comes next; the core has to let it in without opening tables or classes (ARC-1). Touches MCP-1 to MCP-3, MCP-6, AI-1, API-2, SEC-3, SEC-5, DATA-1, DATA-2, HOST-2 and AUD-1.

## Decision

- **Agent connection:** a person, one administration, one extension (by default `openbalans/mcp`), a label, and what it grants: reading always, proposing when an owner turned it on (MCP-2). Posting, which only means submitting for posting (ADR-0006), comes with the action that submits; until then no grant for it is stored. The token is `obagent_` and 256 random bits, shown once; only its SHA-256 hash is stored (HOST-2). Revoked rows stay, so the log keeps referring to them.
- **Actions** in the scope `Account`, because a person manages their own agents across administrations, logged in the security log as `access`: `agents.connect` needs confirmation and a fresh sign-in (MCP-3, SEC-3) and locks the membership through `Access`; `agents.list`; `agents.disconnect`, without a fresh sign-in, because it only takes away. Changing a connection is disconnecting and connecting again.
- **Permissions.** AI asks as `ai:agent-N` on behalf of the person, through the extension of its connection. `RolePermissions` reads the connection for every call, also in jobs: the least of what it grants, what the role allows now, only actions in `AgentTools::actions()` (so the tool list is more than a menu, MCP-6), never `needsOwner`, and proposing only while the person is an owner. On top come the cap of the runner (AI never posts, manages or confirms, AI-1) and `ExtensionPermissions`. Demotion, suspension, blocking and revoking apply from the next call (DATA-2).
- **No administration scope** on `agent_connections`, because whoever presents a token has none yet. Only `AgentConnections` queries it, always filtered on the person or the administration (DATA-1).
- **Commands** `openbalans:connect-agent` and `openbalans:disconnect-agent`, until design O3 exists. They run `agents.preview_person` as the system, then the action as the system on behalf of that person. That is allowed only at the command entry point, outside an administration, for `agents.connect` and `agents.disconnect`, and only while the person may act. As for other commands, the runner counts it as confirmed and fresh, because whoever runs it is on the server.
- **Contract** `Contracts\Agents\AgentGate::enter($token, $callback)`, implemented by `AgentEntrance`, only inside a route of the extension of the connection. The token is looked up first: a valid one passes without touching the brake, so a stranger guessing from the same address cannot stop a working agent. Only unknown tokens count, and after 20 in 15 minutes from one address they get `too_many_tries`, unlike signing in (ADR-0010), where the brake comes first. Unknown, revoked, blocked and other-extension tokens get the same `unknown_agent`. The callback runs in an `Entrance` as that AI, in its administration, through MCP and the extension; the answer has to be complete inside it. It gets an `Agent`, whose `tools()` are read when asked.
- **Tools** (MCP-1): the actions the agent may call now, with name (a client that allows no dots gets a name mapped by the extension), class, permission, a description in Dutch and English from `openbalans::tools`, and the input as JSON Schema from `PlainData::shape()`. The core offers every ledger action that an agent could run; `members.list` waits until names can be shortened (MCP-6). A test keeps the list complete.
- **Stateless routes:** `routes/api.php` of an extension sits below the same address in the group `openbalans-stateless`: HTTPS, route bindings and `IdentifyClient`, which records the IP address and device and never a sign-in. No session, so no cookie and no CSRF token. `ActThroughExtension` and the check after loading apply as for `web`; that check also refuses such a route with a session, cookies or `IdentifyVisitor`. `ActThroughExtension` restores the trace after its request, as `Entrance` does.

## Consequences

- A token is a bearer secret without an end date: whoever has it acts as that agent until it is revoked.
- Wrong tokens only count in the brake, not in the security log, which a stranger could otherwise fill.
- An owner cannot yet revoke the agent of another member; removing the member stops it.
- MCP clients that only connect with OAuth cannot connect yet: this is a bearer token. OAuth, with its `/.well-known` addresses at the root, comes with O3.
- Tools of other extensions, offered through the MCP extension, would be judged against the capabilities of the MCP extension, not their own. They need a rule of their own when they come, as does the screen O3.

## Alternatives

- **Sanctum tokens:** a new dependency (SUP-3) with free-text abilities, beside the runner and its log.
- **The command acting as the person:** the runner would then trust a user in any command.
- **API keys as the requester:** nobody stands behind them, and only AI enters through MCP (ADR-0006).
- **Descriptions on `Operation`:** text in two languages inside an attribute, without translations.
