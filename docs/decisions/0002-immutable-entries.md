# ADR-0002: The database refuses unbalanced and changed final entries

Date: 2026-12-19. Status: proposed.

## Context

LED-1, LED-2, LED-3, LED-8 and DATA-1 must also hold when code has a bug or someone runs raw SQL, on all five databases (DB-1, DB-2).

## Decision

- Triggers guard `periods`, `journal_entries` and `journal_lines`, and since ADR-0014 also what a final entry refers to: `accounts`, `account_rgs_mappings`, `journals` and `fiscal_years`. An entry starts as a draft; one update makes it final and runs every check. After that the entry and its lines are fixed. MariaDB uses the SQL of MySQL.
- A line has an `amount` in its own currency (positive is debit) and a `base_amount` in the base currency, never with opposite signs or both zero. A balance with opposite signs needs two lines. Both add up to zero for each currency in the entry, so exchanging currencies runs through a clearing account. An exchange difference has only a base amount.
- Periods of an administration never overlap, but may have gaps. A closed period, or one with entries, keeps its dates, number and fiscal year. Closing in order is up to the core.
- There is no period 13: year-end entries go into December, with a purpose of their own. The bookkeeper still has to confirm this.
- An administration with periods or entries keeps its base currency and cannot be deleted. That trigger is here, because `platform` does not know the ledger.
- Changes lock what they depend on, so simultaneous ones wait. Some deadlock instead: the figures stay right and the caller tries again.
- MySQL, MariaDB, PostgreSQL and SQL Server run in READ COMMITTED: stricter levels make other administrations wait, or are refused (PostgreSQL). So a report needs one query or a snapshot, and MySQL and MariaDB need `binlog_format` ROW or MIXED. Laravel's prepared SET does not last on SQL Server, so the core's own connector sets it with `exec`, an exception to DB-2; an app that binds another `db.connector.sqlsrv` loses that.
- After a lost connection, a deadlock, a refusal on SQL Server or any error on PostgreSQL the whole transaction is gone. `Transaction::run` asks the database before it commits and then refuses. On SQL Server it reads the transaction number for that, an exception to DB-2.
- Migrations change these tables and `administrations` inside `LedgerTriggers::without`, so in the ledger package. SQLite rebuilds a table, which loses its triggers or, for `administrations`, stops halfway.

Measured with one million lines, in local containers: the triggers on entries and lines add less than half a millisecond to a booking.

## Rights

The application account gets SELECT, INSERT, UPDATE and DELETE only: no TRIGGER, ALTER, CREATE or ownership. Migrations use another user. `ledger:check-triggers` runs as that user, because others may not see triggers. It finds missing or disabled ones, by name.

## What this does not stop

- **The owner of the tables,** and on MySQL and MariaDB whoever may `TRUNCATE`. SQLite gives no protection against its own connection.
- **`TRUNCATE`:** all tables on MySQL and MariaDB once key checks are off, `journal_lines` and `account_rgs_mappings` also without; those two on SQL Server, where bulk loads can skip triggers too. A PostgreSQL superuser can set `session_replication_role`.
- **Temporary tables** on MySQL and MariaDB with the name of one of these tables, or `administrations`, hide the real one from the triggers.
- **Claims of the caller:** `posted_at`, `approved_by` and `closed_at`, and reopening a period to post in it, until closing records events.
- **Fractions:** most databases round or cut `10.5` in a query before a trigger sees it.

The checksums of AUD-3 only reveal tampering with an anchor outside the database and periodic recalculation.

## Consequences

- **Only test data** in these tables until briefing 10 is finished, because it changes these migrations in place.
- The core checks first, for readable errors and for what a database cannot see (ADR-0014).
- Briefing 10 still adds: checksums, reversing and closing, a refusal of `without` outside maintenance, the trigger check after migrating and at start, and tests with a limited account, dump and restore. On MySQL a restored trigger fails when its `DEFINER` does not exist, which the check does not see.
- Creating triggers with binary logging on needs `log_bin_trust_function_creators` or a privileged user.
- Let a refusal by the database go up to the outermost call. Inside an action it is a failure (ADR-0006).

## Alternatives

- Checks in PHP only: a bug, an import or raw SQL goes around them.
- A deferred constraint trigger: only PostgreSQL has it.
