# ADR-0020: Row-level security in PostgreSQL

Date: 2026-12-29. Status: proposed. Adds to ADR-0003.

## Context

ADR-0003 keeps administrations apart in PHP, on every database, and promised row-level security in PostgreSQL as an extra lock. A raw query that escapes the core, a bug in a scope or a mistake in a later class should still find nothing of another administration. Touches DATA-1, DATA-2, DB-2, SEC-5, QUE-2 and HOST-3.

## Decision

- **Tables.** On PostgreSQL every table with `administration_id` gets `ENABLE` and `FORCE ROW LEVEL SECURITY`, in a migration with `down()`. `FORCE`, because on most hosting the login of the application owns the tables, and an owner would otherwise see everything. A test fails when a table with that column has no policies.
- **Policy** `administration`: only rows where `administration_id = nullif(current_setting('openbalans.administration', true), '')::bigint`, for reading and writing alike. Without the setting nothing is shown and nothing is accepted.
- **Setting.** `RowSecurity` sets it before every statement from `CurrentAdministration`, so it follows `Entrance`, `CurrentAdministration::run()`, jobs and their end without any of them knowing. Inside a transaction it uses `set_config(..., true)` on the first statement, whatever the session has, and again when the value changes or after a rollback to a savepoint. Outside a transaction it sets the session, only when the value differs. A session gets it when it connects, so a read replica is only opened for a statement that reads; a session lost while setting it is closed, so the next statement connects again.
- **Across administrations.** Policy `installation`, on `memberships`, `invitations`, `agent_connections` and `extension_administrations` only, lets rows through while `openbalans.scope = 'installation'`. `RowSecurity` sets that only inside `AcrossAdministrations::run()`, which `Access`, `Invitations`, `InvitationLinks`, `RecoveryLinks`, `AgentConnections` and `Extensions` use for their own statements, and an architecture test only for them. Work on one administration inside that administration does without it. The scope refuses results that read later. The ledger tables and the action log never let it through.
- **Triggers** run as the caller and see what it sees. The guard of `administrations` sets the administration it guards for its own check and then sets the value back; the others only look at rows of the row's own administration. Foreign keys and unique keys are checked by PostgreSQL regardless of the policies.
- **Other databases** have no such lock. There the core alone keeps administrations apart, as before.

## Consequences

- Statements outside the core that do not pass through Laravel's connection, such as a `psql` session or a reporting tool, see nothing until they set the setting themselves. Whoever may set it can choose any administration: this lock is against mistakes in code, not against somebody with the password.
- A superuser or a role with `BYPASSRLS` sees everything. `openbalans:install` warns about such a login. CI runs as an ordinary role that owns the tables; a test checks this.
- **Backups:** because of `FORCE`, `pg_dump` as the owner fails with "query would be affected by row-level security policy", and dumps no rows of these tables only with `--enable-row-security`. Restoring them as the owner is refused. Back up and restore with a separate role that has `BYPASSRLS`, never the login of the application (HOST-5). Restoring final entries also fires the ledger triggers, so a restore needs them off as well, as a superuser or with `session_replication_role`; that predates this decision (ADR-0002).
- Transaction-mode poolers, such as PgBouncer in that mode, are safe only for statements inside a transaction. Outside one a statement may meet a session that another client set, so use no pooler or a session-mode pooler.
- Migrations and seeders that write administration data must do so inside `CurrentAdministration::run()`.
- The tests see every row with a policy that only the test database has, for statements that a test makes itself. Code that a test calls directly, and code in `tests/Support` that the runner calls, is therefore not covered by row-level security in the tests; code of the core and the extensions is.
- Every new table with `administration_id` needs its policies in its migration.

## Alternatives

- **Only `set_config(..., true)` in transactions:** reads outside a transaction, such as checking whether a commit arrived, would find nothing.
- **Setting it once in `Entrance`:** misses `CurrentAdministration::run()`, jobs and a rollback, and leaves the value behind on a reused connection.
- **A separate database role per administration:** thousands of roles and connections, against DATA-3.
- **A blanket bypass for installation work:** would reach ledger data too.
