# ADR-0005: Script policy, htmx and custom elements

Date: 2026-12-19. Status: proposed.

## Context

SEC-6 asks for a content security policy without `unsafe-inline` and `unsafe-eval`. Invoices and emails bring untrusted text into the app (AI-5). Escaping is the first defence; this is the second.

## Decision

- `SecurityHeaders` in `platform` gives every response that passes the middleware the policy, next to any policy it already has. A prerendered maintenance page, fatal PHP errors, the error for an invalid `HSTS_MAX_AGE` and files from the web server do not get it. It starts at `default-src 'none'`; scripts and styles need a nonce that is new per request.
- A policy does not stop injected `hx-*` attributes. `hx-csp`, part of the htmx package, and our `htmx-security.js` ignore them on every element without `hx-nonce="{{ Vite::cspNonce() }}"`, and never run code in attributes. If the protection cannot start, htmx does nothing.
- Every write on the `web` group needs the CSRF token, also from our own origin. The token is never in the HTML of a form, because an injected form around ours would take it over. The script adds it at submit, only to a form with the nonce.
- Of the responses with status 400 or higher only 422 is swapped, so typed input stays.
- `Strict-Transport-Security` lasts one year, or `HSTS_MAX_AGE`. It leaves out `includeSubDomains`, because other subdomains are up to whoever hosts this. Behind a proxy that ends TLS it is missing until that proxy is trusted; a setting for that comes with hosting.
- A custom element wraps a normal field and adds behaviour only. `<ob-amount-input>` submits Dutch notation as a plain decimal, as text; `DutchAmount` reads both on the server. Both stay, but a screen may use them only with an approved design (DS-0, DS-8).

| Package | Why | Maintainer | Alternative |
| --- | --- | --- | --- |
| `@fontsource-variable/bricolage-grotesque`, `@fontsource-variable/inter`, `@fontsource/manrope` | The fonts of the design system, from our own server (OFL-1.1) | Fontsource | Files in the repository: no updates |
| `@playwright/test` | Only a real browser shows that a policy blocks | Microsoft | Laravel Dusk: needs ChromeDriver |

## Consequences

- Forms that post need JavaScript and the nonce. `@vite` goes in the head before variable content.
- Still possible after a missed escape: extra fields in a trusted form, a form that catches typed input but is refused, a meta refresh, and misleading text or links.
- Pushed messages (SSE) and cached HTML carry no `hx-*`, because their nonce differs.
- Fonts may come from our own origin only. Vite never turns files into `data:` addresses, because the policy blocks those.
- Still blocked: frames, workers, a web app manifest, and `blob:` and `data:` images. Extensions cannot open them yet; that will go through `contracts`.
- A redirect to another site after a POST, such as a payment or OAuth consent, needs a page with a link in between because of `form-action 'self'`. Not tested.
- No inline styles or handlers. Laravel's debug page loses its styling, and live reload of `npm run dev` is blocked.
- Open: `Cache-Control: no-store` for administration data, and a visible message after an error, which needs a design.
- The trial page `/trial/scripts` exists locally and in tests only, and goes once approved screens cover these tests.

## Alternatives

- `script-src 'self'`: trusts every file on our origin.
- Escaping only: one missed escape could then post a form.
