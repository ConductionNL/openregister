# Lane iafc-eboekhouden-pull-size: a pull from shillinq can be bounded, and relations are not re-read on every page (22 Dec 2026, priority 1)

First read `app-lanes/prompts/iafc/COMMON.md`, and follow it. integriq (eboekhouden-shillinq package and the accounting-source pull) plus shillinq (`AccountingSourceReader`); PRs to their main branches.

Found preparing the first real e-Boekhouden read on the local :8080:
1. `AccountingSourcePullRequestedEvent` carries app, connection, cursor, period and batch, but no page size. So every page holds up to 2,000 mutations, and an operator can't run a small first batch. Add an optional `pageLimit` to the event (shillinq batch setting → event → the pull flow's `pageLimit` input from #5055), with tests.
2. Every page re-reads ALL ledgers and ALL relations, plus one `GET /v1/relation/{id}` per relation. Read ledgers and relations once per batch (the first page, or when the batch asks), not per mutation page. Detail reads only for relations that are new or changed (by `sourceRef` and hash). Keep reads bounded, and respect 429 and Retry-After.
3. A direct run of `eboekhouden-pull` without `context.pull` (no cursor, no period) should refuse clearly instead of reading with empty values.
4. Document the first-run procedure for an operator in the README: link the connection, create a bounded batch, check the call log.
Synthetic tests only. When the PRs are open and green, append to `iafc/RESULTS.md`, create `accounts/done/iafc-eboekhouden-pull-size`, say finished.
