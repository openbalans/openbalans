# ADR-0001: Foundation of the repository

Date: 2026-12-18. Status: proposed. ADR-0015 replaces the package layout.

## Decision

- One monorepo. The root is a thin Laravel application; the core lives in Composer packages under `packages/`, loaded as path repositories. Own extensions go in `extensions/`.
- Dependencies between packages point one way: `contracts` and `ui` depend on nothing, `platform` on `contracts` and, for its screens, `ui`, `ledger` on `platform`, `api` and `mcp` on `ledger`. Architecture tests enforce this.
- Shared operations live in `Actions`, Eloquent models in `Models`. Actions take and return plain data, never models.
- Input, output and exceptions for callers live under `Actions` or in `contracts`. `api` and `mcp` use only those, never the database (ARC-2).
- `contracts` uses only PHP and `Illuminate\Contracts`, apart from its service provider.
- Only what is needed now is installed. Passport, `laravel/mcp`, `laravel/ai` and others follow with the task that needs them, each with its own ADR (SUP-3).
- CI runs every test on SQLite, PostgreSQL 17 and 19, MySQL 8.4, MariaDB 11.8 and SQL Server 2022 (DB-1).
- New releases wait seven days (SUP-2). npm enforces this through `.npmrc`, Composer 2.11 or newer through its cooldown policy in `composer.json`. Reviewed security updates are listed there by exact version. `laravel/*` and `symfony/*` do not wait: known teams maintain them, and their fixes should arrive soon. Advisories and malware still block them.

## Dependencies

| Package | Why | Maintainer | Alternative |
| --- | --- | --- | --- |
| `laravel/framework` | Framework | Laravel | Symfony components: more glue code |
| `pestphp/pest`, `pestphp/pest-plugin-laravel` | Tests and architecture rules | Pest | PHPUnit: no built-in architecture tests |
| `larastan/larastan` | Static analysis at the highest level | Larastan | PHPStan alone: does not understand Laravel |
| `laravel/pint`, `rector/rector` | Code style and safe refactoring | Laravel, Rector | PHP-CS-Fixer: more configuration |
| `mockery/mockery`, `nunomaduro/collision` | Used by Laravel's test tooling | Mockery, Nuno Maduro | None needed |
| `htmx.org` | Server-driven screens, bundled without a CDN | Big Sky Software | Livewire, Inertia: rejected in the framework document |
| `tailwindcss`, `@tailwindcss/vite`, `vite`, `laravel-vite-plugin` | Asset build only | Tailwind Labs, Vite, Laravel | Hand-written build |

## Consequences

- There is no user model, screen, component or ledger code yet. Those need approved requirements and designs first (DS-0).
- Laravel's default health page loads assets from a CDN, so `platform` provides its own `/up`.
- Coverage and mutation thresholds per directory are in `bin/check-coverage` and `bin/check-mutations`. The rule that total coverage never drops starts with the first ledger code; with this little code the total says nothing.
