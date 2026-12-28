# ADR-0015: One core in an ordinary Laravel application

Date: 2026-12-21. Status: accepted. Replaces the package layout of ADR-0001.

## Context

The core was split into six packages: `platform`, `ui`, `contracts`, `ledger`, `api` and `mcp`. Nobody can use one without the others, so the split only cost structure. The root application also held code that the core cannot do without. The maintainer wants the shape of Kopling, which follows Flarum: one core, and an extension for everything that can be optional.

## Decision

- One package, `openbalans/core` in `core/`, holds everything an installation cannot do without. Whatever can be optional is an extension in `extensions/`, a Composer package too.
- `api` and `mcp` were empty and are gone. They come back as extensions. Actions, entry points and the runner stay in the core, so an extension only opens a door to them.
- The root holds no code: no `app/`, `routes/`, `lang/` or `resources/`. It has the configuration of this installation and the tools for development. The `App` namespace stays in `composer.json`, because Blade asks for it.
- `CoreServiceProvider` sets up everything: middleware, error handling, routes, views, translations, migrations, commands and assets. `RequiredSettings` sets the configuration that a rule depends on, over whatever the application says.
- The core works in a new Laravel application. `bin/check-clean-install` proves it in CI.
- The boundaries inside the core stay, as namespaces with architecture tests: `Contracts` and `Ui` know nothing else of the core, and only `Ledger` knows the ledger. Extensions use `Contracts` and `Ui` only (ARC-1).
- Screens of ledger data therefore live in `Ledger\Http`, and their views format amounts with `Ui`.
- The table with users is called `people`, because a new Laravel application already has a table `users`.
- `npm run build` writes to `public/vendor/openbalans` and `core/dist`. An application publishes the second to the first.

## Consequences

- Classes move from `Openbalans\Platform` to `Openbalans\Core`, and from `Openbalans\Ledger` to `Openbalans\Core\Ledger`. A development database has to be made again.
- Views and translations use the prefix `openbalans::`, components `<x-ob::...>`.
- In another application, its own route for `/` or `/up` replaces ours, so the welcome page of Laravel has to go. Strict models and the security headers apply to that whole application. Proxies that it trusts in `bootstrap/app.php` win from `TRUSTED_PROXIES`.
- `laravel/passkeys` is discovered there. The core closes its routes, which would skip the runner and the brakes. Its migration cannot be used next to ours: both make a table `passkeys`.
- `core/dist` is not in Git. The first release has to add it to the package.
- There is no extension manager yet: finding, turning on and off, and the contracts for screens, settings, permissions and MCP tools. It comes before the first extension.
- Signing in stays in the core, unlike in Kopling, because recovery, permissions and the log depend on it (SEC-1).

## Alternatives

- **Six packages:** boundaries that Composer checks, but the architecture tests check them too.
- **Everything in `app/`:** the core could then not be installed or updated as a package.
