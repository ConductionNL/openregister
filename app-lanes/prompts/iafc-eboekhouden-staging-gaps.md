# Lane iafc-eboekhouden-staging-gaps: fix the package and staging gaps the first full e-Boekhouden read found (23 Dec 2026, priority 1)

First read `app-lanes/prompts/iafc/COMMON.md`, and follow it. integriq (package `eboekhouden-shillinq`) and shillinq; small PRs to main. e-Boekhouden itself is never called in this lane (no live token in the pool): work from unit fixtures only.

On a local test the full read staged 10,819 mutations, 94 ledgers and 101 relations, read-only, idempotent. Fix only the mechanical gaps below. The posting design (sign rules for types 1-6, VAT split, booking staged mutations as JournalEntry, how `parse` treats an accounting-source batch) is Ruben's decision and NOT part of this lane.

1. `transactionId` is empty: the mapping uses `entryNumber` (an empty string in e-Boekhouden's API) and never falls back to the mutation `id`. Fall back to `id` when `entryNumber` is empty, test both.
2. The `sourceRef` carries the literal `administration`: no administration id is set. Take the administration id from the source/connection settings (or the session response), and refuse to stage without one.
3. Every bounded batch re-reads all relation details. Read relation details only for new or changed relations (by sourceRef + a hash of the list item), as RESULTS.md's pull-size entry already lists as open.
4. `ImportPipelineService::stage()` stores neither the findings nor the cursor reached on the ImportBatch. Persist both (`findings`, `sourceCursor`), so a run's outcome lives on the batch, not only in a log.
5. The batch idempotency key hashes administration, files and scope only, so every accounting-source batch of one administration shares a key. Include the cursor range (from, to) for accounting-source batches. Test that two different pages get different keys and the same page twice gets the same key.

When the PRs are open and green, append to `iafc/RESULTS.md`, create `accounts/done/iafc-eboekhouden-staging-gaps`, say finished.
