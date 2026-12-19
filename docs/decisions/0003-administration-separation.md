# ADR-0003: Separating administrations

Date: 2026-12-19. Status: proposed.

## Context

All administrations share one database (DATA-3). Code working for one must not reach another through a model, job, cache or file, on every supported database (DATA-1, DATA-2, QUE-2, SEC-5, DB-1). Laravel skips a global scope for `save`, `refresh`, `forceDelete`, inserts and models in jobs.

## Decision

- `CurrentAdministration` holds the administration of one request or job. Without one, using administration data throws.
- Models use `BelongsToAdministration`: a scope, and a query builder that puts all conditions between brackets and adds the administration to every statement. It refuses what it cannot limit, such as `upsert` and `truncate`.
- Saving a record of another administration, or moving one, throws. Reading one finds nothing.
- Jobs carry the administration, requester and correlation id, also in batches, chains and retries.
- `AdministrationCache` and `AdministrationFiles` put the administration in every key and path.
- Architecture tests refuse the rest: raw SQL, joins, connections, removed scopes, direct `Cache` and `Storage`, and pivot tables without a model. Exceptions are listed per file, call and number of uses. `Transaction` is the way to run a transaction.

## Consequences

- **Tests only:** those architecture tests read names, not types, and can be evaded on purpose. Raw SQL can close the bracket and escape, and a subquery changed after use inside a condition on a base query is not copied. Review stays necessary.
- **References:** a foreign key can still point to another administration. Tables need a composite foreign key with `administration_id`.
- **Later code:** generators and commit callbacks use the administration current at that moment. A job waiting for a commit keeps its own, on `sync` through our own queue class. The connections `deferred`, `background` and `failover` are off, because they make the payload later or in another process.
- **Shared locks:** unique, debounced, rate limited and non-overlapping jobs are refused in `ledger`, `api`, `mcp` and extensions, because their cache keys lack the administration. They need a helper first.
- **Extensions** cannot have models or use these helpers until `contracts` has an interface.
- **Accepted risk:** the job payload is not signed. Whoever can write to the queue can choose the administration, but can then usually write to the database too.
- A model in memory stays readable after switching. Never keep `CurrentAdministration` in a singleton.
- Permissions decide later who may open an administration. Row-level security in PostgreSQL follows as an extra lock.

## Alternatives

- **Global scope only:** skipped by the calls above.
- **Laravel Context:** any code can change it, and it does not give a synchronous caller its values back.
- **A database per administration:** rejected by DATA-3.
- **Row-level security only:** missing on MySQL, MariaDB and SQLite.
- **Laravel's `scoped` disk:** needs an extra package.
