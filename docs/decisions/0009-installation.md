# ADR-0009: Actions outside an administration

Date: 2026-12-19. Status: proposed. Adds to ADR-0006, and replaces ADR-0007 on `Access` and on the system.

## Context

Creating an administration, inviting people and leaving happen outside an administration. ADR-0006 could not run or log them. They need the same checks and log (ARC-2, AUD-1, SEC-5), without opening administration data (DATA-1).

## Decision

- `Operation` has a `scope`: `Administration`, `Installation` or `Account`. The runner refuses the last two for a class outside the core packages. Outside an administration, `Read` and `Manage` only say whether an action writes.
- `Entrance::enterInstallation()` leaves the administration empty and locked, so touching administration data throws, reading too.
- `Installation` needs an `InstallationRight`: `create_administrations` or `manage_installation`. Neither gives a role. Before a change the right is read twice, the second time with a lock, as for `needsOwner`.
- `Account` is about the person who asks, so its input never names a user. A test lists every field.
- A guest and the system may only run the actions on a fixed list, a guest on the screen and the system in a command. An `Installation` action without a right is for those two lists only. The list of a guest holds only `sign_in.with_password` (ADR-0010), `sign_in.start_passkey` and `sign_in.with_passkey` (ADR-0011).
- These calls are logged in `security_log`, with every guarantee of ADR-0006. A refused or failed call for an unknown administration goes there too, with `outcome` `unknown_administration`; the caller only hears `forbidden`. Unlike ADR-0006, viewing is logged without its filters and counts.
- Viewing, refusals and failures go after a year, as do IP addresses and devices. ADR-0010 leaves out two kinds of rows about strangers. What changed has no end date. The clean-up will work that out from the closed administration or user, seven years later, so the log stays append-only. `openbalans:clean-security-log` runs daily and is the only code that changes or removes rows.
- `Access` is the only class that reaches memberships without a current administration. Inside one it refuses any other. Two methods differ: `of()` shows a person their own administrations from anywhere, and `overview()` shows administrators a page of owners and member counts, only outside an administration.
- Locks go in one order: the installation, the administration, its members, invitations. ADR-0010 has the whole order. The installation is one row that always exists, locked for every change that needs an installation right. Two administrators therefore cannot step down together, and the last one is refused.
- What administrators do with people is named `users.*`, because `accounts.*` is the ledger: `users.invite`, `users.withdraw_invitation`, `users.grant_right` and `users.revoke_right`.
- An invitation link holds 256 random bits and is shown once. Only its SHA-256 hash is stored. It works for 7 days, 24 hours for an owner or installation right, and 60 minutes for the first administrator. It only works for the invited address; the link for the first administrator has none.
- `InvitationLinks` checks again whether the inviter may still give this. Whoever loses the owner role or right also loses their open invitations for good.
- `administrations.create` makes the person who asks the owner. `administrations.create_for_owner` invites the owner and gives no access; it needs confirmation and a fresh sign-in, because its link makes an owner. That invitation ends for good with the first member, which `administrations.first_member_at` remembers.

## Consequences

- Whoever can reach the server or the database can read everything. This separation holds in the app only.
- Changes that need an installation right run one at a time. They are rare and short.
- `invitations` has no administration scope, because whoever opens a link has none. Every action of an owner filters on the administration itself.
- A ledger action sets up the ledger of a new administration, inside it (ADR-0001).
- Nobody can use this without accepting links. Do not release before that exists.

## Alternatives

- **An empty `administration_id` in `action_log`:** breaks the mandatory scope of DATA-1.
- **A hidden administration for the system:** pollutes lists, exports and retention.
- **Opening an administration during an installation action:** simple, but every such action could then read all its data.
- **A super administrator:** breaks SEC-11.
