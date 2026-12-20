# ADR-0012: Sign-in methods

Date: 2026-12-20. Status: proposed. Adds to ADR-0009, ADR-0010 and ADR-0011.

## Context

Somebody with an invitation has to get an account that they can sign in to (SEC-1), and manage it. Without email, and without half of it staying behind when something goes wrong.

## Decision

- **A complete method** is a passkey, or a password with an app that gave one right code. `NewMethods` is the only class that makes one, and stores nothing before it has worked.
- **Accepting** makes the account, its method, ten recovery codes, what the link promised and a sign-in, in one transaction. What a link gives follows from its purpose: a place in one administration, or installation rights, never both. Somebody who has an account signs in first.
- **Failures with a link** are an outcome, so their counter stays: 10 an hour per IP address. Every bad link gives `invalid_link`; the log has the reason. Wrong codes and passkeys count, and so does a known address on a link that names none. A weak password or `already_member` does not.
- **Not logged:** those mistakes, starting an app or passkey with a link, and opening a link again. They change nothing and have no limit, so a stranger could fill the log.
- **The app secret** comes from the server. The browser keeps a copy, sealed with `APP_KEY`, for an hour and for one link or person.
- **Recovery codes** have 120 random bits, are shown once and stored as SHA-256. While signing in, one takes the place of one app code, never of the password.
- **Registering a passkey** asks for a check of the person and no attestation. Every person has a random handle, so a passkey tells a website nothing about them.
- **The own account** (`account.*`) needs a fresh sign-in, and a confirmation for each change. Every change locks the user, leaves one method that works (`last_method`), ends all other sign-ins and renews the token of this one.
- **What gives no access** differs. `account.rename_passkey` needs no confirmation and ends nothing, and is logged without names. Its rows and those of `account.start_app` and `account.start_passkey` go after a year, because only a change of access is kept.
- **An address is unproven.** `users.invited_by` keeps who vouched for it; `users.list` and the commands show that. An inviter can open their own link and take somebody's address. Recovery without proof (ADR-0013) gives it back.

## Deviations

- **AI-3:** accepting and the own account are no API or MCP tools, because they prove that a person is there.
- **ASVS 6.2.3** asks for the old password when changing it. A fresh sign-in takes its place, because somebody with a passkey may have forgotten it.
- **ASVS 6.3.7** asks for a message when a method changes. There is no email, so `account.view` shows since when each method is there. A notice after signing in waits for its design.

## Consequences

- Whoever has an invitation, the inviter too, can become that person, and learns the address, whether it has an account, the inviter, the administration, the role and the rights.
- Passkeys that insist on sending an attestation are refused.
- After losing `APP_KEY` app codes stop working. A recovery code with the password still signs in.
- The screens are still missing. Do not release before they exist.

## Alternatives

- **Storing a half-finished account:** holds an address for somebody who never finishes.
- **Recovery codes as a method of their own:** one stolen piece of paper would be enough.
