# ADR-0002: The database refuses unbalanced and changed final entries

Date: 2026-12-19. Status: proposed.

## Context

LED-1, LED-2, LED-3, LED-8 and DATA-1 must also hold when code has a bug or someone runs raw SQL, on all five databases (DB-1, DB-2).

## Decision

- Triggers guard `periods`, `journal_entries` and `journal_lines`. An entry starts as a draft; one update makes it final and runs every check. After that the entry and its lines are fixed. MariaDB uses the SQL of MySQL.
- A line has an `amount` in its own currency (positive is debit) and a `base_amount` in the base currency, never with opposite signs or both zero. A balance with opposite signs needs two lines. Both add up to zero for each currency in the entry, so exchanging currencies runs through a clearing account. An exchange difference has only a base amount.
- Periods of an administration never overlap, but may have gaps. A closed period, or one with entries, keeps its dates, number and fiscal year. Closing in order is up to the core.
- There is no period 13: year-end entries go into December, with a purpose of their own. The bookkeeper still has to confirm this.
- An administration with periods or entries keeps its base currency and cannot be deleted. That trigger is here, because `platform` does not know the ledger.
- Changes lock what they depend on, so simultaneous ones wait. Some deadlock instead: the figures stay right and the caller tries again.
- MySQL, MariaDB and PostgreSQL run in READ COMMITTED: stricter levels make other administrations wait, or are refused (PostgreSQL). So a report needs one query or a snapshot, and MySQL and MariaDB need `binlog_format` ROW or MIXED.
- After a lost connection, a deadlock, a refusal on SQL Server or any error on PostgreSQL the whole transaction is gone. `Transaction::run` asks the database before it commits and then refuses. On SQL Server it reads the transaction number for that, an exception to DB-2.
- Migrations change these tables and `administrations` inside `LedgerTriggers::without`, so in the ledger package. SQLite rebuilds a table, which loses its triggers or, for `administrations`, stops halfway.

Measured with one million lines, in local containers: the triggers on entries and lines add less than half a millisecond to a booking.

## Rights

The application account gets SELECT, INSERT, UPDATE and DELETE only: no TRIGGER, ALTER, CREATE or ownership. Migrations use another user. `ledger:check-triggers` runs as that user, because others may not see triggers. It finds missing or disabled ones, by name.

## What this does not stop

- **The owner of the tables,** and on MySQL and MariaDB whoever may `TRUNCATE`. SQLite gives no protection against its own connection.
- **`TRUNCATE`:** all tables on MySQL and MariaDB once key checks are off, `journal_lines` also without; `journal_lines` on SQL Server, where bulk loads can skip triggers too. A PostgreSQL superuser can set `session_replication_role`.
- **Temporary tables** on MySQL and MariaDB with the name of one of these tables, or `administrations`, hide the real one from the triggers.
- **Claims of the caller:** `finalized_at` and `closed_at`, and reopening a period to post in it, until briefing 10 records events.
- **Fractions:** most databases round or cut `10.5` in a query before a trigger sees it.

The checksums of AUD-3 only reveal tampering with an anchor outside the database and periodic recalculation.

## Consequences

- **Only test data** in these tables until briefing 10 replaces these migrations with the full schema.
- From briefing 10 the core has to check first: for readable errors, fractions, dates written as Y-m-d, the base amount against the rate, the same amount in both columns of a line in the base currency, and lines with only a base amount.
- Briefing 10 also adds: entry numbers (LED-7), the source key (LED-9, AUD-2), a link from a reversing entry to its original with at most one reversal per entry, the minor unit digits (ADR-0004), the line kind, a period lock when a draft is added, a refusal of `without` outside maintenance, the trigger check after migrating and at start, and tests with a limited account, dump and restore. On MySQL a restored trigger fails when its `DEFINER` does not exist, which the check does not see.
- Creating triggers with binary logging on needs `log_bin_trust_function_creators` or a privileged user.
- Let a refusal by the database go up to the outermost call. Inside an action it is a failure (ADR-0006).

## Alternatives

- Checks in PHP only: a bug, an import or raw SQL goes around them.
- A deferred constraint trigger: only PostgreSQL has it.
