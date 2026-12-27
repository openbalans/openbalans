# ADR-0006: Actions, the runner and the action log

Date: 2026-12-19. Status: proposed.

## Context

Screen, API, MCP, jobs and commands need the same checks and log (ARC-2, AUD-1, API-2, MCP-3, AI-1). Extensions define actions with `contracts` only (ARC-1).

## Decision

- An action is a final class without a parent, with the attribute `Operation` and one protected `handle(Input, Changes): Output`. Only `Runner::run()` reaches it. `Definition` refuses any other shape, also at run time. Only `platform` implements `Runner`.
- The runner checks requester, entry point, permission, confirmation, reason and input. Work and log entry share one transaction, which is tried again after a deadlock. If something fails after the work, the runner looks for the log entry: committed, not committed, or `OutcomeUnknown` when the database does not answer or the connection was lost without a log entry. Jobs do not retry that. Only the idempotency key (API-3) prevents posting twice then.
- Administration data can only be written during an action that does not just read. The administration cannot change during an action, and nested actions have the same requester and entry point. An action inside another transaction is refused.
- `Refused` carries a fixed code. Refused and failed calls are logged after the rollback, without input, reason or message. An outer action may handle a nested refusal, not a nested failure. A database error is always a failure and never becomes a `Refused` inside an action, because databases differ in what survives it. The core checks first.
- Input and output are plain readonly classes. Text has a maximum length and no invisible or direction characters. Form text and JSON are read the same way.
- Every action names its subject and changes; nothing else is logged. In the changes and the reason, the runner masks an IBAN with a right length and checksum and at least 10 digits, and any text in the Dutch form; it misses numbers without a country code, foreign ones with a typing error or fewer digits and unusual separators, and now and then masks other text that happens to pass. All viewing is logged until roles exist (AUD-4).
- `Entrance` sets requester, entry point and administration, and will carry the idempotency key (API-3). Through MCP only AI enters, always on behalf of a user. `Permissions` must allow both, and refuses everything until roles exist.
- A human always confirms (AI-1). "Enable posting" in MCP-2 therefore means that AI may submit something for posting, never finalize it. The runner stops AI at `propose`.
- `needsConfirmation` only checks for a user on the screen. The screen must ask. There the binding to action and input is the form, protected by its CSRF token, which sends back what it showed for the action to check, as `extensions.enable` does with its capabilities (ADR-0017). A token bound in the runner comes with the first screen that confirms something its form does not show.
- `SameEverywhere::prove()` compares all entry points. A test finds actions without it.

## Consequences

- **Queues** outside the database wait for the commit. One failing callback drops the rest, so jobs can be lost until events are stored first (ARC-4). The `sync` queue does not retry jobs and is for tests only.
- **Not enforced:** an action that forgets `changed()`, a write after a database error that the action itself caught (it can be stored on its own, but the action fails), SQL that changes log rows (triggers follow), models without administration data, files and cache, values in the database's own error messages, and code that gets around this on purpose.
- **Log size:** refused calls can fill the log, so entry points limit the rate, with the real API and MCP.
- **Untrusted text** in output is marked with the real API and MCP (MCP-5).
- **SQLite:** actions that only read also take the write lock.
- **Without an administration**, such as signing in, nothing can run or be logged yet.
- Lists, nested input, dates and amounts as input follow with the first action that needs them.

## Alternatives

- **Public `handle` with an architecture test:** one forgotten call skips permission and log.
- **Base class:** siblings can call each other's protected method.
- **Middleware per entry point:** each can forget a step or differ.
- **Logging model events:** logs secrets by accident, misses queries and does not know the reason.
- **Laravel validation and gates:** text rules allow database rules, and a gate does not know the administration.
