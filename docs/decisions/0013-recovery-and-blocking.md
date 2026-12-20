# ADR-0013: Recovery and blocking

Date: 2026-12-20. Status: proposed. Adds to ADR-0009, ADR-0010 and ADR-0012.

## Context

Somebody who lost their phone or password has to get in again, without email. An administrator has to be able to help, without getting into the books (SEC-11), and to shut somebody out at once (SEC-5).

## Decision

- **A recovery link** comes from an administrator, or from `openbalans:recover` on the server. It works once, for an hour, and ends earlier ones. Nobody makes one for themselves or for somebody who is blocked. It shows a guest only the address and the kinds of proof.
- **`users.recover`** takes one complete new method (ADR-0012). It replaces every old method and recovery code and ends all sign-ins.
- **With proof**, the old password or a recovery code, the memberships stay. The link and the proof are two different means: one comes from the administrator, the other only this person has.
- **An app code is no proof.** It has six digits, so it can be guessed, and somebody can ask for it by phone. The lost phone is also the usual reason to recover.
- **Wrong proofs** change nothing. Five end the link. Ten for one person, over all links, leave only recovery without proof. New links and signing in do not reset that; a recovery does. Otherwise whoever makes links could guess without end.
- **Without proof** has to be chosen with `withoutProof`; a forgotten or wrong proof never becomes that. It suspends every membership until an owner there resumes it, and ends the links this person made. `members.list` shows the reason, so an owner checks with the person first. Installation rights stay.
- **Accepting an invitation** with an account locks the installation, as recovery does, and then checks again whether the sign-in still works. So no place slips through during a recovery.
- **Blocking** ends all sign-ins and links of a person at once. A link also checks whether its inviter is blocked, because one can be made at the same moment. Unblocking first withdraws those too, and gives nothing back. Blocked administrators and owners do not count as the last one.
- **Permissions** ask again after locking the installation whether the administrator is blocked.

## Deviations

- **AI-3:** recovery is no API or MCP tool, because it proves that a person is there.

## Consequences

- An administrator can take over an account with a recovery link, with its installation rights, but gets into no books without a proof. The log shows it.
- An administrator can use up the ten wrong proofs of somebody. That person then needs an owner to let them in again.
- A sole owner who recovers without proof needs `openbalans:assign-owner`.
- Every member who may read the members sees that somebody was suspended by a recovery.
- The screens are still missing. Do not release before they exist.

## Alternatives

- **Going on without proof after a wrong one:** a typing mistake would suspend somebody everywhere.
- **Counting wrong proofs per link only:** a new link gives new guesses.
- **The administrator sets a temporary password:** two people then know it.
