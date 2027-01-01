# ADR-0021: OAuth for agents

Date: 2026-12-30. Status: proposed. Adds to ADR-0018 and ADR-0019.

## Context

Claude and other MCP clients connect by signing in with OAuth 2.1 (MCP authorization, 2025-06-18 and 2025-11-25), not by pasting an `obagent_` token. A person also wants to give one client several administrations at once. Touches MCP-1, MCP-2, MCP-3, MCP-5, AI-1, API-2, SEC-3, SEC-5, SEC-6, DATA-1, DATA-2, HOST-2, ARC-1, ARC-2 and SUP-3.

## Decision

- **Own authorization server in the core**, in `Agents\OAuth` with `routes/oauth.php`, because agent connections are core and a later API extension reuses it. No new dependency: Passport and league/oauth2-server bring far more than public clients with PKCE need (SUP-3), and laravel/mcp's OAuth routes need Passport. Extensions still know `Contracts` only; one that serves agents implements `Contracts\Agents\ServesAgents`. While none is on, the metadata, registration and token endpoints answer 404. The paths `/oauth/*` are the ones Passport and `Mcp::oauthRoutes()` use, so an installation cannot add either next to this.
- **Discovery.** `/.well-known/oauth-authorization-server` (RFC 8414) and, while such an extension is on, `/.well-known/oauth-protected-resource/extensions/{vendor--name}` (RFC 9728, path insertion), both from `APP_URL`. The resource is the extension's address. A 401 of the gate carries `WWW-Authenticate: Bearer resource_metadata="..."` from `AgentGate::resourceMetadata()`.
- **Registration** (RFC 7591) without signing in, at most 10 a minute and 50 a day per address: public clients only, 1 to 10 redirect URIs, each HTTPS or plain HTTP on `localhost`, `127.0.0.1` or `[::1]` with any port; no custom schemes, fragments or user info, and only ASCII hosts, so a look-alike in Unicode cannot pass for another (punycode shows as it is). The name is untrusted: control and format characters are removed, at most 100, and the page shows it as the client's claim beside the host of its address. `oauth_clients` is for the whole installation and has no `administration_id`, so the row-level security of ADR-0020 does not apply to it, nor to `agent_grants` and `oauth_codes`.
- **Authorizing.** Code flow with S256 PKCE and `resource` (RFC 8707) required. The first request never redirects (RFC 9700 section 4.11): every error there is shown on our page, with a known redirect URI only as a plain link back that carries `error` and `state`. Only the person's decision redirects, with a code or `access_denied`. Signing in returns to exactly that request. The person picks one or more active administrations and reading, or reading and proposing; proposing applies only where the person is an owner, elsewhere it reads, and is refused when none of the chosen ones is owned (MCP-2). `agents.grant` runs `agents.connect` once per administration in one transaction, confirmed and freshly signed in as before (MCP-3, SEC-3). The consent page allows its form to go to the client's origin, because browsers apply `form-action` to the redirect after it.
- **A grant** (`agent_grants`) belongs to one person, one client and one extension, and covers its connections, each still as in ADR-0018. Its access token is an `obagent_` token of one hour; its refresh token `obrefresh_` changes on every use and carries a family, whose hash is kept, so an old one is recognised. Only hashes are stored (HOST-2). Refreshing works for 90 days after the first tokens; a refresh does not extend that, so then the person decides again. Codes live five minutes, are stored hashed and used once. A second use of a code or an old refresh token revokes the grant and its connections through `agents.revoke_reused`, which a guest may ask only with such a token, so the security log has it with the address (AUD-1). Every token request and every call leaves out connections whose membership ended or whose owner is one no longer; the token endpoint revokes them. Connections of the command keep their own token without an end date.
- **Several administrations** in MCP: every tool requires the argument `administration`, except `administrations-list`, which gives the numbers and names (names are untrusted, MCP-5). An administration outside the grant is `not_found`, as an unknown one; one that is no number is `invalid_input`. `Agent::run()` picks the connection and enters its administration; with one administration the argument is optional. A call looks up its one tool by name and the runner reads permissions only in the named administration, so its cost does not grow with the grant.

## Consequences

- Revoking goes through disconnecting the connections, until a screen for grants exists. A grant whose code was never exchanged shows its connections in the list of agents until it is cleaned up, though no token works for them.
- `openbalans:clean-agent-grants` runs daily: codes a day after they expired, grants whose code was never exchanged a day after that, grants a month after they were revoked or stopped refreshing, and clients without a grant after 24 hours, so a month after their last grant ended. Their connections stay, revoked, as the record of who had access.
- Known cost: `tools/list` of an agent in several administrations still reads the permissions in each of them; a call does not.
- Left out: client ID metadata documents (fetching URLs, SEC-10), a revocation endpoint, confidential clients, scopes, CORS for clients in a browser, and `iss` in the answer (RFC 9207).
- The token endpoint and registration are not actions: no person asks. The guest of `agents.revoke_reused` comes in through the entry point `screen`, the only one a guest may use.

## Alternatives

- **Passport or league/oauth2-server:** a large dependency with its own tables and tokens next to agent connections.
- **One grant per administration:** a client would need a separate sign-in and token for each.
- **Only the previous refresh token kept:** an older stolen one would not revoke the grant.
