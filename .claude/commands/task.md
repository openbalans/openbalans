---
description: Build one task with tests first, separate reviewers and approval by the user
argument-hint: <description or task number>
disable-model-invocation: true
---

Carry out this task: $ARGUMENTS

You coordinate. The `builder` agent writes the code and the reviewers judge it; do not do their work yourself.

1. **Understand.** Start from a clean working tree on an up-to-date `main` with green CI; otherwise stop and say what is in the way. Read the task, its requirements and the rules it touches in `docs/rules.md`. Ask the user when something about a bookkeeping rule, VAT or the scope is unclear. A task above about 400 changed lines, excluding tests, must be split first.
2. **Build.** Give `builder` the task, the acceptance criteria and the rule codes.
3. **Check.** Run `composer check` yourself. Do not rely on the report alone.
4. **Review.** Run `git add --intent-to-add .` so new files are included, and write `git diff` to a file outside the repository. Start the relevant reviewers at the same time, with the task and the path of the diff:
   - always `review-conventions`
   - `review-architecture` and `review-security` for any code change
   - `review-bookkeeping` when ledger, VAT, amounts, numbering, periods or the audit trail are touched
   - `review-ux` only when a screen is touched
5. **Fix.** Send every `blocking` and `must` finding back to `builder`, then repeat steps 3 and 4 with the reviewers that had findings and any whose field the fix touches. Stop after three rounds and show the user what is still open. Never drop a finding silently: if you disagree, show it to the user with your reason.
6. **Report.** Show the user the result, the rule codes, what was deliberately left out, the findings with how they were solved, and the open `may` findings. Bookkeeping rules and VAT also need approval from the bookkeeper. Ask for approval and wait.
7. **Finish.** Only after approval: commit to `main` and push. The commit message names the task, the rule codes, what was left out and which reviewers ran (CI-2, CI-4). Follow CI until it is green on all databases; fixing a red build comes first.
