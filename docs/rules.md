# Rules

The binding rules by code, in short. Code, commits and reviews refer to these codes. Deviating from a rule requires an ADR in `docs/decisions/`.

This is a working copy for contributors, CI and review agents. The framework documents listed in `CLAUDE.md` are leading and hold more rules, such as those for integrations, administration and compliance.

## LED: ledger

- **LED-1** Debit equals credit per journal entry and currency. Checked in the core, and by a trigger when an entry becomes final.
- **LED-2** A final entry never changes or disappears; correct it with a reversing entry. A trigger per database refuses updates and deletes.
- **LED-3** Amounts are whole minor units, such as cents, with a currency code.
- **LED-4** Rates and unit prices are exact decimals. Floating point is forbidden.
- **LED-5** VAT rounding follows a method recorded per administration.
- **LED-6** VAT rules have a start and end date and are never hardcoded.
- **LED-7** Invoice and entry numbers are sequential without gaps. Issue the number only when the document becomes final.
- **LED-8** Nobody can post in a closed period. Reopening is a separate action.
- **LED-9** A source delivers each fact at most once: unique key on source, number and version.
- **LED-10** Balances can always be recalculated from the entries.

## AUD: audit trail

- **AUD-1** Record who or what, on whose behalf, when, through which entry point, old and new value, and the reason for a correction.
- **AUD-2** Every entry refers to its source, document, posting rule and the version of that rule.
- **AUD-3** Entries carry a chained checksum.
- **AUD-4** Viewing data is logged for accountants, support and AI.

## FIS: tax

- **FIS-1** Every VAT rule, rate and threshold is data with a start date, end date and source link.
- **FIS-2** An invoice is an EN 16931 document. A PDF is a view, not a source.
- **FIS-3** The VAT return can be traced to every invoice line in at most three clicks.
- **FIS-4** Every tax rule has a set of examples from the bookkeeper, with the expected result to the cent.

## ARC: architecture

- **ARC-1** An extension uses `contracts` only, and `ui` for its screens, never tables or classes of `ledger`. All three are namespaces in the core (ADR-0015).
- **ARC-2** Every user operation is one action with input, permission check, output and log entry.
- **ARC-3** The contract follows semantic versioning. Deprecated parts keep working for at least twelve months.
- **ARC-4** Events are stored in the same transaction as the change and sent afterwards.
- **ARC-5** The core starts and posts with all extensions turned off.

## DATA and DB: data

- **DATA-1** Every model with administration data has a mandatory scope. No raw queries on those tables outside the core. Leak tests run on every database.
- **DATA-2** Queue jobs, reports, cache keys and file names carry the administration too.
- **DATA-3** Whoever needs a fully separate environment gets a separate installation, not a database per customer in one app.
- **DB-1** Every supported database runs the full test suite in CI.
- **DB-2** Database-specific SQL lives only in migrations and triggers, each with a test per database. Reports use the query builder.
- **DB-3** PostgreSQL 17 or newer is the default and the reference for performance limits. SQLite is for a single user or a demo.

## QUE and HOST: queues and hosting

- **QUE-1** Every job can run twice without posting twice.
- **QUE-2** Every job carries the administration, the requester and a correlation number for the log.
- **QUE-3** Failed jobs are visible to the administrator, with a reason and a safe retry.
- **HOST-1** The app works without Redis and without Reverb.
- **HOST-2** Settings come from environment variables. Secrets are never stored readable in the database.
- **HOST-3** The container image runs without root and with a read-only file system.
- **HOST-4** CI starts every release on a plain server and on a small Kubernetes cluster.
- **HOST-5** A backup only counts once restoring it has been tested.

## API, MCP and AI: entry points

- **API-1** REST with JSON under `/api/v1`, described in OpenAPI generated from the code and compared with the previous version in CI.
- **API-2** Permissions apply per administration and are split into read, propose, post and manage.
- **API-3** Every write accepts an idempotency key.
- **API-4** Errors have a fixed code, a readable explanation and the field concerned.
- **API-5** Outgoing webhooks are signed, retried, and can be inspected and resent by the customer.
- **API-6** A deprecated version keeps working for at least twelve months.
- **MCP-1** Tools come from the same actions, with a description in plain language.
- **MCP-2** Access is read-only by default. The owner enables proposing and posting separately. For what posting means here, see ADR-0006.
- **MCP-3** Filing a return, preparing payments, closing a period and changing permissions always need confirmation in the app.
- **MCP-4** Answers contain totals and the source reference.
- **MCP-5** Text from invoices, emails and descriptions is marked as untrusted and can never start an action.
- **MCP-6** Send no more data to the AI than the question needs. Shorten personal data by default.
- **MCP-7** Calls that lead to an entry are kept as long as the entry.
- **AI-1** AI proposes. A final entry, return, payment or period closing always needs confirmation by a human in the app.
- **AI-2** Every proposal shows its certainty and source. The entry keeps the service, model and prompt version.
- **AI-3** Every operation on screen is also a tool for agents, with the same permissions.
- **AI-4** Answers about money contain the amount and a link to the entries.
- **AI-5** Text from documents is untrusted input and can never start an action by itself.
- **AI-6** Classification has a test set from the bookkeeper. A new model or prompt goes live only if the score does not drop.
- **AI-7** Tests use fake services and no network.

## SEC and SUP: security

The standard is OWASP ASVS 5.0 level 2, and level 3 for login, permissions, ledger and secrets.

- **SEC-1** Passkeys preferred, otherwise a password with an authenticator app. Mandatory for bookkeepers, accountants and administrators.
- **SEC-2** External login through OAuth or OpenID Connect with Socialite.
- **SEC-3** Confirm again when changing a bank account number, paying, exporting and changing permissions.
- **SEC-4** Whoever enters a payment or new bank account number cannot approve it.
- **SEC-5** Everything is forbidden unless allowed, checked in the action and again in the database.
- **SEC-6** Strict content security policy without `unsafe-inline` and `unsafe-eval`.
- **SEC-7** Secrets are encrypted with a replaceable key kept outside the database.
- **SEC-8** Files are scanned for viruses, never executable and served from a separate domain.
- **SEC-9** XML has no external references and a maximum size and depth.
- **SEC-10** Outgoing traffic goes only to allowed addresses. Internal addresses are blocked.
- **SEC-11** Support can only watch along with temporary permission from the customer, visible and logged.
- **SEC-12** Logs contain no passwords, keys, full bank account numbers or document contents.
- **SUP-1** Composer 2.10 or newer with the malware filter on, and pinned versions.
- **SUP-2** New versions wait at least seven days, except reviewed security updates and packages of the Laravel and Symfony teams.
- **SUP-3** A new package in the core needs an ADR: why, who maintains it, what the alternative is.
- **SUP-4** CI actions are pinned to an exact version and read-only unless needed.
- **SUP-5** Every release has an SBOM, a signature and a reproducible build.
- **SUP-6** Agents and development machines have no access to production or release keys.

## UX, MOB, PRO and DS: interface

- **UX-1** Every amount is clickable and leads to the source document in at most three steps.
- **UX-2** The entrepreneur never sees the words debit, credit, ledger or memorial unasked.
- **UX-3** Every screen has one clear main action and at most seven key figures.
- **UX-4** A forecast, a proposal and a final figure look visibly different.
- **UX-5** An error says what went wrong, what it means for the figures and what to do now.
- **UX-6** Undo is the default. Only irreversible actions ask for confirmation, with amount and consequence.
- **UX-7** Empty screens explain what will appear and offer the first step.
- **MOB-1** Every screen is designed and tested at 360 pixels wide first.
- **MOB-2** Tables become readable rows on a phone, without sideways scrolling.
- **MOB-3** Buttons are at least 44 by 44 pixels. The main action is within reach of the thumb.
- **MOB-4** The app can be installed from the website (PWA).
- **MOB-5** Without a connection you can capture receipts, not post.
- **PRO-1** The bookkeeper can handle the whole work list with the keyboard.
- **PRO-2** Proposals can be approved per group, with deviations on top.
- **PRO-3** There is a compact view, filters are remembered and search finds every amount, number or customer.
- **DS-0** No screen without an approved design, and no component without a design that contains it.
- **DS-1** Extensions use components and layout blocks, not their own Tailwind classes.
- **DS-2** Every component has an example in the style guide with all states, light and dark, in Dutch and English.
- **DS-3** Every component meets WCAG 2.2 AA and works with keyboard and screen reader.
- **DS-4** Use the browser first: `<dialog>`, popover and plain form fields. JavaScript only where that falls short.
- **DS-5** Colour is never the only signal. Negative amounts also get a sign.
- **DS-6** Amounts use tabular figures and are right-aligned.
- **DS-7** A component change shows its visual difference in CI and needs approval.
- **DS-8** A new component needs a proposal first.

## CI: way of working

- **CI-1** An agent never approves its own work and never loosens a limit or test.
- **CI-2** Every change names the rule codes it touches.
- **CI-3** Test data is invented or anonymised, never taken from a real administration.
- **CI-4** Every change has an audit trail: which agent, model, instruction and reviews, and who approved it.
- **CI-5** Periodic internal and external audits, with public results.
