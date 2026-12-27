# Lane shillinq-accounting-source-import: build the import batches from an accounting source (22 Dec 2026, priority 0)

ConductionNL/shillinq, branch from its working branch (ConductionNL/.github `fleet-apps.json`, `main-branch`). Follow the repo's CLAUDE.md. No AI trailers in commits or PR bodies. Open a PR; do not merge.

## Context
The spec is merged: shillinq #4059 "import batches from an accounting source, with reconciliation". It is NOT built yet.

The integriq side exists on integriq main:
- package `configurations/eboekhouden-shillinq/` (#5028), read-only source behind the guard (#5018, #5052);
- the generic accounting-source pull: shillinq asks through `AccountingSourcePullRequestedEvent`, and integriq answers with one page in shillinq's exchange shape (ledgers, relations, mutations, balances, findings, `nextCursor`, `complete`) from the flow the source names.

A local dry run against Conduction's live administration worked (24 GET calls, all 200; a page of 10 ledgers, 10 relations, 10 mutations and 52 balances; 10 `sign-rule-unverified` findings).

## Build (per the #4059 spec)
- **An import batch per pull:** shillinq asks integriq for the next page (the cursor from the previous batch), stores the page as an import batch, and repeats until `complete`.
- **Writing:** ledgers, relations and mutations go into shillinq's own objects, idempotent on `sourceRef` + content hash, so a re-run changes nothing.
- **Reconciliation:** compare the period balances from the source with shillinq's computed balances, and record differences as reconciliation findings. Keep the source's findings (`sign-rule-unverified`, `unbalanced-mutation`) visible for review; never drop or guess them.
- **Starting point:** the XAF auditfile import stays for the opening balance. The accounting-source import is the parallel run on top of it.
- **A dry-run mode:** count what a batch would create or update, and write nothing.
- **Tests**, with synthetic data only (never real e-Boekhouden data):
  - a three-page pull until complete;
  - a re-run changes nothing;
  - a balance difference becomes a finding;
  - the source's findings are kept;
  - a dry run writes nothing.
When the PR is open and green, create `accounts/done/shillinq-accounting-source-import` and say finished.
