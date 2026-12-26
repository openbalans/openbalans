# ADR-0016: Fast test runs

Date: 2026-12-26. Status: proposed.

## Context

The jobs for coverage and mutations ran past their time limits, and a plain run took four minutes. Slow tests block building. The causes:

- Xdebug keeps every branch it visits until the process ends, in a table that a restart of the coverage does not empty. Each call into measured code makes later calls slower, so the cost grows with the square of those calls per process.
- Merging coverage from several processes loses the branches of closures and trait methods, whose names differ between processes. Parallel runs that merge are no way out for branch coverage.
- pest-mutate passes the coverage mode of Xdebug on to every mutant process, and a mutant times out at the duration of the first run plus 20%.
- Tests that need real commits migrated a new SQLite file for every test, mostly waiting on fsync. Entry tests set up a full chart of accounts for every test.

The minimums for coverage and mutations stay as they are (CI-1), and every test still runs on all five databases (DB-1).

## Decision

- **Coverage per group of source files.** `bin/coverage` starts one Pest process per group, side by side. Each runs the whole suite with branch coverage, measures only its group, and writes `coverage-<group>.xml`. CI runs each group on a runner of its own and a last job checks the reports together, so a run takes as long as the slowest group. This adds GitHub's own `upload-artifact` and `download-artifact` actions, pinned like the others. A group is never split across processes, so nothing is merged. Groups follow how often the tests call the code, not its size. `bin/check-coverage` reads all reports, applies the same minimums, and fails when a file that `phpunit.xml` measures is in no report or in more than one.
- **Mutations on PCOV.** The mutation jobs use PCOV with `pcov.directory=core`, and run Ledger and Contracts as two jobs. The Ledger job takes long, so it runs only when the ledger, its migrations, its data or its tests change since the previous push; then it blocks as before. PCOV measures lines only, which is all pest-mutate needs. Coverage stays on Xdebug, because PCOV has no branches.
- **A template database.** On SQLite, a test that needs real commits gets a copy of a file that was migrated once per process. Entry tests copy a file in which each test file set up its books once, and still roll back per test. The other databases are migrated once and emptied after each test, around the triggers as ADR-0002 allows, or set up the books per test. These files skip fsync: a test database never has to survive a crash.
- **Emptying covers every table**, except `migrations` and `installation`, whose row comes from its migration.

## Consequences

- PCOV is a new tool in CI, from `shivammathur/setup-php`. Locally the mutation check needs PCOV or Xdebug; with Xdebug it is slower.
- Each group pays the time of the whole suite under Xdebug, about twice a plain run. More groups cost more processors, so code that the tests call very often must stay cheap to call.
- `bin/coverage-filter.php` stays: Xdebug measures code that was compiled before PHPUnit sets its filter, such as Pest itself.
- A table that a migration fills must be added to the kept tables of `tests/Support/EmptyTables.php`.

## Alternatives

- **Paratest with a process per file:** fast, but merging loses branches.
- **One process with a narrower `<source>`:** fast, but it measures only part of the core.
- **Xdebug for mutations:** every mutant runs 3.3 times slower, and many time out.
- **A transaction per test for the concurrency tests:** a second connection would not see the changes.
