# ADR-0014: Drafting and posting journal entries

Date: 2026-12-19. Status: proposed.

## Context

The first actions that write entries. Touches LED-1 to LED-4, LED-7 to LED-9, ARC-2, AI-1, MCP-3, AUD-1, AUD-2, API-4, DATA-1 and DB-1.

## Decision

- **Draft, then post.** A draft has no number and counts in no balance. It may be out of balance, but every line it has is right. Posting checks everything again and is one update, by a person on the screen; AI only proposes.
- **Post what was seen:** posting sends the fingerprint of the entry as shown, and is refused when the draft changed since. The same fingerprint on a final entry gives the posted result again.
- **Who:** `created_by` made the draft, `proposed_by` is the AI that made or changed it, `on_behalf_of` the person behind that AI, and `approved_by` posted it.
- **Numbers** count per journal and fiscal year, from 1. The series is locked after the administration and the checksum chain, and a failed posting undoes it. The database also refuses a gap or a double.
- **Shown as** `2026-MEM-00001`. A year gets its prefix when it is created: `2026`, or `2026/2027` when it crosses the calendar. A second year with the same label becomes `2026.2`. The prefix is unique per administration and has no dash, so the first dash always ends it.
- **Source (LED-9):** type, id, version and part are unique per administration and compared exactly. The same source gives the existing entry, also when that was changed or posted since. Other content is refused; a hash of what was offered tells the difference. A manual entry is its own source, so two equal ones are two entries.
- **Amounts:** both are the same in euro. Only an exchange difference or revaluation has no amount of its own. The lowest 64-bit number is refused, because it cannot be reversed.
- **Rate:** exact, at most 12 digits before and after the point, without zeros at the start or end, as text on SQLite. Without account roles the core cannot tell which line B8 rounds as the total, so it checks the bound every B8 result meets, per currency over its n lines: each base amount is less than a cent from exact (half a cent when n is at most 2), and one line may be off by up to n − 1 half cents.
- **Account 1190** ends at zero in euro in every entry, so exchanging currencies hides no result.
- **Bank and cash accounts** take one currency, in every journal: that of their open journal and of journals with entries.
- **Reversing entries** (ledger task 4) go into the journal of the original. Then a bank journal keeps all changes of its account, and both sit in the same totals. If that journal is blocked, it has to be opened first.
- **Lists in input:** `ListOf` gives an action a list of typed items, one level deep, with a maximum. An entry has at most 500 lines.

## Consequences

- The database repeats the rules for lines, balance, numbers, sources and the books. Only the core knows the list of currencies, whether a rate fits, the lowest number, the opening journal, the 500 lines and who may post.
- Deleting a draft frees its source, so a later offer makes a new draft.
- The database knows 1190 by its code. Renaming it before its first use ends that rule, until accounts have system roles.
- Changing what the hash covers makes old sources look different, so that needs a version.
- More than 12 decimals in a rate: SQLite refuses them, the other databases round them before a trigger sees them. The core refuses them first.
- The bookkeeper still has to confirm the margin, the rule for 1190, the journal of a reversing entry, and exchange differences on any account.

## Alternatives

- **A number for drafts:** deleting one leaves a gap.
- **Reversing entries in the general journal:** it always exists, but a bank journal then no longer explains its account.
- **A margin of one cent:** refuses valid invoices with many lines.
- **Lines as JSON text:** skips the checks of the input reader.
