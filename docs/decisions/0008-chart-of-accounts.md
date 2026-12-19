# ADR-0008: Our own chart of accounts, with RGS as a reference

Date: 2026-12-19. Status: proposed.

## Context

A new administration needs accounts, journals and a fiscal year before anything can be posted. RGS is the Dutch reference chart, and the audit file (XAF) can carry its codes. Version 3.9 has over a thousand accounts. Touches LED-2, LED-8, ARC-2, AUD-1, API-4, DATA-1 and DB-1.

## Decision

- **Chart:** our own numbers and names, in `packages/ledger/data/chart.php`, per legal form. Names are stored in the language of that moment.
- **RGS:** an account has at most one code per RGS version, which can be removed, and accounts can share one. The list is not in this repository, so only the form is checked: B or W and three or four groups of a capital and two small letters. We found no source for digits in a group, so those are refused. B fits asset, liability and equity, W fits revenue and expense.
- **Type and side:** the type decides between balance sheet and profit and loss, and does not move between them while an RGS code or journal contradicts that. The normal side is for display only.
- **Codes** of accounts and journals are unique per administration: at most 35 capitals, digits, dots, dashes and underscores. Small letters become capitals.
- **Fixed after use:** the code, type and uuid of an account stay once a final entry uses it. From then on its RGS code can only be replaced, not removed. No entry can refer to an account yet, so these rules, their look-up of final lines and their trigger on accounts arrive in the same change as the first way to finalize an entry.
- **Journals:** a bank or cash journal has one balance sheet account and one currency. One open journal per account, which decides its currency; once entries refer to journals, blocked journals with entries count too. One open opening journal. An account with an open journal cannot be blocked.
- **Fiscal years** start the day after the last one. Above 12 months gives a warning, above 24 a refusal. Periods are calendar months, with a part of one only at the start or end, and no period 13. The last year can be deleted while no period is closed or has an entry, to repair a typing error.
- **Base currency:** only euro, also when an administration is created.
- **Lock order:** every write that touches accounts, journals, fiscal years or entries starts with `LedgerLock::administration()`, drafting and posting included. Then its members, invitations, the checksum chain, the number series, and the rest.

## Consequences

- The core keeps these rules. The database only keeps unique codes, references within one administration, and the fiscal year, number and dates of a period with entries. One open journal per account, for example, is a rule of the core only.
- **Not confirmed:** permission to ship these RGS codes as a reference. We found no license, and have to ask before a release.
- Two short years in one calendar year have the same label, so entry numbers cannot rely on the label alone.
- Later: refusing final entries on a blocked account or one without an RGS code, open items, revaluation, system roles, closing, the opening balance and the RGS importer.

## Alternatives

- **Shipping RGS:** license unclear, and far too many accounts for a sole trader.
- **A chart without RGS:** then the audit file has no reference.
- **A mark on the account when it is used:** it can differ from the entries, and the look-up cannot.
