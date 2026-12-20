# ADR-0011: Signing in with a passkey

Date: 2026-12-20. Status: proposed. Adds to ADR-0009 and ADR-0010.

## Context

SEC-1 prefers passkeys: they resist phishing, and nobody has to type anything. Checking them means parsing binary data and verifying signatures, which we should not write ourselves. This covers signing in and confirming; ADR-0012 covers setting up a passkey.

## Decision

- **Two actions for guests.** `sign_in.start_passkey` gives a challenge and `sign_in.with_passkey` takes the answer. Nobody types an email address, and the challenge names no keys, so it tells nothing about who is a user.
- **Confirming** (SEC-3) is the same with `sign_in.start_passkey_confirmation` and `sign_in.confirm_with_passkey`. This person is known, so the challenge names their passkeys and only those count. A failure also counts for the sign-in, as in ADR-0010.
- **A challenge** has 256 random bits, works once, also after a wrong answer, and lasts 5 minutes. Only registering one in the own account differs: a refusal there undoes everything, so that person can use the challenge again until it ends. We store only its hash, in our own table, because this has to work with several servers and without Redis.
- **The check** asks for a verified person (finger, face or PIN), exactly our `APP_URL` as origin, its host name as RP ID, and a counter that does not go back. A passkey belongs to one user.
- **Failures** all give `sign_in_failed`, as with a password. The security log has the reason.
- **Brake:** 20 failures in 15 minutes per IP address, apart from those of passwords. There is none per user, so a stranger cannot keep somebody out: this route works while the password route waits.
- **Where browsers have no passkeys** (an IP address, or no HTTPS except on localhost) the screen goes straight to the password, and the action gives `passkeys_unavailable`.
- **Locks** go in the order of ADR-0010: IP row, challenge, user, passkey, sign-in.
- **Faults:** what the library does not expect, such as a stored key that was cut short, is reported to the administrator. The visitor sees the same failure.
- **Log.** Giving a challenge is not logged: nobody is known and nothing was done, and a stranger could fill the log. Unused ones are removed by `openbalans:clean-sign-ins`.

| Package | Why | Maintainer | Alternative |
| --- | --- | --- | --- |
| `laravel/passkeys` 0.3 | Sets up the checks of the next one | Laravel | Only the next one: more setup of our own |
| `web-auth/webauthn-lib` 5.3 | Parses and checks the answers | Florent Morselli, Spomky-Labs | Our own cryptography |
| `paragonie/constant_time_encoding` 3.1 | base64url; both already need it | Paragon Initiative | Our own decoding |

Only `PasskeyCheck` uses `laravel/passkeys`. Its provider is off, so its routes, migrations and model do not exist here; they skip the runner (ARC-2). It is below 1.0, so an update can break things; `PasskeySignInTest` signs by hand and would show it.

## Deviations

- **AI-3:** these actions are no API or MCP tools, because they prove that a person is there.

## Consequences

- After a change of the host name in `APP_URL` no passkey works any more. People then need their password, or recovery.
- Nothing limits asking for a challenge, so a stranger can fill that table until the daily cleaning, as with sessions. Rows are small. A limit per IP address belongs to hosting.
- `APP_URL` has to hold a name with other letters as browsers send it (`xn--`). Otherwise the screen offers the password only.
- Do not release this before the screens for adding a passkey and for recovery exist.

## Alternatives

- **The routes of `laravel/passkeys` or `laravel/fortify`:** no runner, log or brakes.
- **The challenge in the session:** could be answered twice at the same time.
