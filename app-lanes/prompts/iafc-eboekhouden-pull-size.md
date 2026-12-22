# Lane iafc-eboekhouden-pull-size: a pull from shillinq can be bounded, and relations are not re-read on every page (22 Dec 2026, priority 1)

First read `app-lanes/prompts/iafc/COMMON.md`, and follow it. integriq (eboekhouden-shillinq package and the accounting-source pull) plus shillinq (`AccountingSourceReader`); PRs to their main branches.

Found preparing the first real e-Boekhouden read on the local :8080:
1. `AccountingSourcePullRequestedEvent` carries app, connection, cursor, period and batch, but no page size. So every page holds up to 2,000 mutations, and an operator can't run a small first batch. Add an optional `pageLimit` to the event (shillinq batch setting → event → the pull flow's `pageLimit` input from #5055), with tests.
2. Every page re-reads ALL ledgers and ALL relations, plus one `GET /v1/relation/{id}` per relation. Read ledgers and relations once per batch (the first page, or when the batch asks), not per mutation page. Detail reads only for relations that are new or changed (by `sourceRef` and hash). Keep reads bounded, and respect 429 and Retry-After.
3. A direct run of `eboekhouden-pull` without `context.pull` (no cursor, no period) should refuse clearly instead of reading with empty values.
4. Document the first-run procedure for an operator in the README: link the connection, create a bounded batch, check the call log.
5. **shillinq's ImportBatch can't store a starting cursor** (found on the local :8080, 22 Dec). `AccountingSourceReader` starts from `$batch['sourceCursor']`, but the ImportBatch schema (id 669, v0.4.0) doesn't declare `sourceCursor`, and register.d doesn't either. OpenRegister drops it, so every batch starts at cursor 0 and reads the full history. Declare `sourceCursor` and `pageLimit` on ImportBatch (in shillinq's register.d, with a schema version bump), let the reader pass both into the event, and test that a batch with a cursor starts there and reads one bounded page.
6. **Linking a connection to a DISABLED source** probes it and leaves the connection in `error` ("This source is not enabled"). Show a clear "source disabled" state instead of an error, without probing.

**Priority:** these block the first bounded real read of Conduction's live e-Boekhouden administration. Do 5 first.

Synthetic tests only. When the PRs are open and green, append to `iafc/RESULTS.md`, create `accounts/done/iafc-eboekhouden-pull-size`, say finished.
