# Openbalans

Free, MIT-licensed bookkeeping software for entrepreneurs and bookkeepers in the Netherlands. A small, strict accounting core on Laravel; everything else is an extension. Mobile-first, agent-first and AI-first.

**Status:** design phase. The technical foundation is in place, without features. Work follows the numbered briefings (see below), one at a time: start the next one only when the user asks and the previous one is on `main` with green CI. Until designs are approved, build only domain code, actions, API, MCP and tests. Technical trials may use plain HTML.

## Language

Everything in and around the code is in **English by default**: code, identifiers, comments, commit messages, branches, pull requests, issues, docs, ADRs, changelogs and releases.

Exceptions:

- User-facing product text is Dutch first, with English as the second UI language from the start. Use translations; never hardcode UI text.
- `README.md` is currently in Dutch. Keep it that way unless asked to translate it.
- Dutch terms without a good English equivalent (RGS, XAF, ICP, KOR) keep their name.

The source documents below are in Dutch. Translate what you take from them.

## Source documents

These artifacts are the source of truth and are private to the maintainer. Read them with the claude.ai artifact or Claude Docs tools; a plain web fetch will not work. If you cannot open one, say so instead of guessing. Read only what the task touches.

| Document | Read it for |
| --- | --- |
| [Technical framework](https://claude.ai/artifact/N1LMfaKSDHrVNJJYPAA9Qp) | Binding rules with codes (LED, DATA, ARC, SEC, ...), architecture, quality gates |
| [Stack, hosting and extensions](https://claude.ai/artifact/1c75Xg3YVoKS6p4q6Csr1f) | Stack choices, databases, fiscal rules (FIS), AI rules (AI), extension list |
| [Build plan](https://claude.ai/artifact/YYBSqLnsoyvokG6F1WwATd) | Milestones, core requirements, coding rules, way of working, open decisions |
| [Briefings after the scaffold](https://claude.ai/artifact/YMkBX78DEQx1aiuQeEPp6f) | Order of work and the assignment per step: guardrails, review agents, package boundaries, trials |
| [UX process and page designs](https://claude.ai/artifact/5uvNfuCLJPAE7BoeQ877LQ) | UX process, UX stack, page designs |
| [Design system](https://claude.ai/artifact/K84Njh7HQvraHZfuk7sWHt) | Tokens, typography, logo use |
| [Logos and landing pages](https://claude.ai/artifact/QqNWp6FRFcXgy7ebP9RWcR) | Logo and landing page designs |
| [Manifesto](https://claude.ai/artifact/E4RSMjBhacmjSgAZ1ps4rD) | Project promises and governance; published at [openbalans.nl/manifest](https://openbalans.nl/manifest) |

Rules with a code are binding; `docs/rules.md` lists them in short. Deviating from one requires an ADR in `docs/decisions/`, based on `0000-template.md`.

## Stack

PHP 8.4+, Laravel 13, Blade with htmx 4, Tailwind CSS 4, Pest, Larastan and Playwright. PostgreSQL 17+ is the reference database; MySQL, MariaDB, SQL Server and SQLite are supported too. No Livewire, Inertia, Alpine or daisyUI, and no CDN assets.

The root is an ordinary Laravel app without code. Everything an installation needs is one package, `openbalans/core` in `core/`, which sets itself up in `CoreServiceProvider` and must keep working in a new Laravel app. Whatever can be optional, including the API and MCP, is an extension in `extensions/` (ADR-0015). Decisions go in `docs/decisions/`. Third-party services, including Exact and Mollie, are always extensions.

## Commands

```bash
composer setup    # install, create .env and SQLite database, build assets
composer check    # everything below
composer lint     # Pint, Rector and PHPStan, without changes
composer test     # Pest, on in-memory SQLite
composer format   # apply Rector and Pint
composer audit --locked # advisories, malware and the seven-day cooldown (SUP-2); the cooldown needs Composer 2.11
bin/check-assets        # size limits, after npm run build
bin/check-clean-install # the core in a new Laravel app, after npm run build
```

Coverage needs Xdebug; mutation tests need PCOV, or Xdebug, which is slower (ADR-0016):

```bash
XDEBUG_MODE=coverage bin/coverage && bin/check-coverage coverage-*.xml
bin/check-mutations [Ledger|Contracts]
```

Tests run on another database when `DB_*` environment variables are set, for example:

```bash
docker run --rm -d --name openbalans-db -p 5432:5432 -e POSTGRES_PASSWORD=secret -e POSTGRES_DB=openbalans postgres:17
docker exec openbalans-db psql -U postgres -d openbalans -c "create role openbalans login password 'secret'" -c 'alter database openbalans owner to openbalans' -c 'alter schema public owner to openbalans' -c 'grant set on parameter session_replication_role, deadlock_timeout to openbalans'
DB_CONNECTION=pgsql DB_PORT=5432 DB_DATABASE=openbalans DB_USERNAME=openbalans DB_PASSWORD=secret composer test
```

On PostgreSQL, log in as an ordinary owner of the tables, not as `postgres`: a superuser ignores row-level security (ADR-0020).

The images and settings for the other databases are in `.github/workflows/ci.yml`.

Change Composer dependencies with Composer 2.11 or newer. Older versions ignore the cooldown and write a lock file that CI rejects. A new package must be added to `tests/Architecture/ArchitectureTest.php`.

## Rules that matter most

- **Ledger:** debit equals credit per journal entry and currency. Final entries never change or disappear; correct them with a reversing entry (LED-1, LED-2).
- **Money:** store amounts as integer minor units with a currency code, and rates as exact decimals. Never use floats (LED-3, LED-4).
- **Tax rules are data:** every VAT rule and rate has a validity period and a source, and is never hardcoded (LED-6, FIS-1).
- **Database:** the core enforces every rule on all supported databases. PostgreSQL features are only an extra lock.
- **Tenancy:** every query on administration data is scoped to its administration. No raw queries on those tables outside the core (DATA-1).
- **Actions:** each user operation is one action class, shared by the UI, API and MCP (ARC-2).
- **Extensions:** they use the namespace `Openbalans\Core\Contracts` only, never `Ledger` tables or classes (ARC-1).
- **AI proposes, a human confirms.** Text from invoices and emails is untrusted input (AI-1, AI-5).
- **Design first:** no screen or component without an approved design (DS-0).

## Writing code

- Use `declare(strict_types=1)` everywhere. An exception to PHPStan, Pint or Rector needs a reason and an end date.
- Comment only when the code cannot show why, such as a legal rule with its source. No docblocks that repeat types.
- Ledger, VAT and money classes are final, and immutable where possible.
- Aim for files under 300 lines and methods under 30.
- New bookkeeping terms go into `docs/glossary.md` first. Use the English term from there in code.
- No TODO without an issue or task number.
- No plans, summaries, decision logs or notes in code or loose files. A decision is an ADR of at most one page; progress lives in the commit messages. No new Markdown files outside `docs/` unless asked.

## Working here

- Touch only the files the task needs. Cleaning up elsewhere is a separate task.
- Fix a bug by writing a failing test first. Never loosen or skip a test, rule or threshold to get a green build, and never approve your own work (CI-1).
- A new dependency needs an ADR: why, who maintains it, what the alternative is (SUP-3).
- When in doubt about a bookkeeping or VAT rule, ask. Do not assume.
- Use only invented or anonymised test data (CI-3). Never access production, real administrations or release keys (SUP-6).
- This repository is public. Do not copy unannounced plans, business information or personal data from the source documents into it.

## Tasks

`/task <description or number>` runs one task: the `builder` agent writes tests and code, separate read-only reviewers judge it, and the user approves before anything is committed. The agents are in `.claude/agents/`.

## Commits

Commit directly to `main`. No pull requests for now: this early in development they only add overhead. This overrides the pull request steps in the briefings.

- Keep commits small and about one thing. Run `composer check` before pushing code.
- Name the task, the rule codes it touches and what was deliberately left out (CI-2).
- CI must be green on all databases after the push. If it is not, fixing it comes first.
- Bookkeeping rules and VAT also need the bookkeeper's approval.
