# ADR-0010: Signing in with a password and an app code

Date: 2026-12-19. Status: proposed. Adds to ADR-0007 and ADR-0009.

## Context

SEC-1 asks for a passkey, or a password with an authenticator app. It has to work without email, internet or Redis (HOST-1), and tell a stranger nothing. Passkeys are in ADR-0011.

## Decision

- **Both at once.** `sign_in.with_password` takes password and code in one call. A failure is an outcome, so the counters stay. Every failure gives the same code, queries, locks and one hash check, whether somebody has the email address or not. Only the security log has the reason, never an unknown email address.
- **Passwords** have 15 to 128 characters of any kind. Refused are the names of the product, host and person, and a supplied list of leaked passwords (`bin/build-leaked-passwords`). Hashes are Argon2id with 19 MiB, 2 rounds and 1 thread.
- **App codes:** a secret of 160 bits, encrypted with `APP_KEY`. Each code works once. Signing in renews the hash and the encryption after a change of cost or key.
- **Brakes** are locked rows, so they hold with several servers. An IP address, or IPv6 /64, gets 20 failures in 15 minutes. From the fifth wrong password in a row a user waits 1 minute, doubling to 15. Ten wrong codes after the right password close the password until a recovery code, a new app (ADR-0012) or recovery.
- **Confirming** with a password and code, or a passkey (ADR-0011), has its own counter: five failures end that sign-in. It ignores the wait of the user, so a stranger cannot stop it. Wrong codes also count for the user.
- **Sign-ins** store a hash of their token and end after 60 minutes of silence or 12 hours. Signing in, confirming and changing a method (ADR-0012) give a new session number and token. A fresh sign-in lasts 5 minutes (SEC-3). Every request and action checks for blocking.
- **Locks** go in this order: IP row, email row, passkey challenge, installation, administration (several by number), rights or membership, invitation, user, recovery code or passkey, sign-in. The email row has a keyed hash and exists for unknown ones too.
- **Log.** Rows have the IP address and device for a year. Not logged, or a stranger could fill the log: invalid input of a guest, asking for a passkey where browsers have none, and a waiting IP address after the first time per waiting period. AUD-1 asks who did what; here nobody is known and nothing was done.
- **HTTPS** is required in production, unless `APP_URL` is localhost. The cookie then starts with `__Host-`. Only `TRUSTED_PROXIES` may tell the IP address and HTTPS, never the host name.
- **Screens** ask for the password and the code in two steps, but send them in one request. After a failure they say what to try and never which part was wrong; what was typed stays in the browser. The pages are not stored (`no-store`), so the back button shows no password.
- **Package:** `pragmarx/google2fa` 9.1, MIT, maintained by one person, Antonio Carlos Ribeiro, with one dependency, `paragonie/constant_time_encoding`. Only `Totp` uses it.

## Deviations

- **AI-3:** signing in and confirming are no API or MCP tools, because they prove that a person is there.
- **ASVS 6.3.3 (level 3)** asks for hardware that resists phishing. SEC-1 allows an app code. Short sign-ins and fresh confirmation limit the damage; screens offer passkeys first.
- **ASVS 6.5.5 (level 3)** gives a code 30 seconds. We also accept the previous window, as RFC 6238 advises.

## Consequences

- With one wrong password every 15 minutes a stranger can keep somebody out, unless that person has a passkey. Whoever knows the password can close it with ten wrong codes. Then a recovery link helps (ADR-0013). Do not release this before its screens exist.
- People behind one IP address share its limit, also for confirming.
- Argon2 runs inside the locks, for some tens of milliseconds. Tries from one IP address or for one email address run one at a time; on SQLite every other write waits too.
- After a change of hash cost, timing differs until that person signs in.
- While confirming, a parallel request with the old cookie loses the sign-in. Screens have to send one request at a time there.
- The origin of the leaked passwords is not documented. Their shortened hashes are not readable.

## Alternatives

- **`spomky-labs/otphp`:** does not return the time window, which using a code once needs.
- **`laravel/fortify`:** skips the runner (ARC-2) and remembers used codes in the cache.
- **Writing it ourselves:** our own cryptography needs its own review.
- **Laravel's rate limiter:** forgets everything when the cache is emptied.
- **bcrypt:** ignores everything after 72 bytes.
