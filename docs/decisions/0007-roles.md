# ADR-0007: Fixed roles per administration

Date: 2026-12-19. Status: proposed. ADR-0009 replaces it on `Access` and on the system, which may run a fixed list of actions outside an administration.

## Context

ADR-0006 refuses everything until roles exist. An entrepreneur, a bookkeeper with many clients, an employee and an auditor need different permissions per administration (API-2, SEC-5, SEC-11), and a change has to apply at once.

## Decision

- A user has one `Membership` per administration, with one role. The roles and their permissions are fixed in code, in `Role`: a viewer reads, a preparer also proposes, a bookkeeper and an owner also post and manage.
- `needsOwner` on `Operation` comes on top of the permission, for managing members and later for API and AI access. The four permissions of API-2 stay as they are.
- `RolePermissions` reads the membership for every action, never from a session or cache. One that ended or is suspended gives nothing.
- The least of all grants counts: what the access was given, what the person behind it may do now, the limit that the owner set, and the fixed limit of its kind. Only the role exists now, so API keys, AI and the system are always refused, as is a user on behalf of another.
- An owner, suspended or not, cannot be demoted or removed when no other active owner remains. An owner has no end date. Support is a viewer with an end date.
- For `needsOwner` the role is checked, the administration locked, and the role checked again. So two owners cannot leave at the same time, and nobody can undo their own demotion. Lock the administration before inserting or locking anything else, otherwise two actions can wait for each other.
- `needsFreshSignIn` (SEC-3) is refused with `needs_fresh_sign_in` without a fresh sign-in. `FreshSignIn` is the only place that answers it, see ADR-0010.
- `Access` is the only class that looks outside the current administration: which administrations one given user has, as plain values.
- Email addresses are lowercase ASCII. The column compares case and accents on every database, but some ignore a space at the end, so `User::normalizeEmail()` is used for storing and looking up.

## Consequences

- Every combination of role, permission and `needsOwner` is tested. A new role is one case and one line of permissions.
- Changing members needs a screen and a sign-in (ADR-0010).
- An action without `needsOwner` takes no lock. Somebody who is demoted at that very moment can still finish that one action.
- All viewing stays logged, for every role (AUD-4).
- A preparer reads everything, including profit and private withdrawals. A role for own receipts only can follow once documents exist.
- Whoever can write to the database can give themselves a role. The rules above are kept by the core, not by the database.
- Members see each other's name, not the address.

## Alternatives

- **Roles that users compose:** combinations that nobody tests and an owner cannot oversee. Hard to take back later.
- **`spatie/laravel-permission`:** well maintained, but made for composed permissions, and it keeps a cache of its own (DATA-2). A new dependency for one enum (SUP-3).
- **A fifth permission for managing members:** deviates from API-2.
- **A role on the user:** would apply in every administration.
