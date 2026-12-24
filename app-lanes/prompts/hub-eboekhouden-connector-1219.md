# Lane hub-eboekhouden-connector-1219: live e-Boekhouden.nl connector into shillinq

Goal (Ruben 19 Dec 2026): Conduction's books move from e-Boekhouden.nl to shillinq with a **live connector for a parallel-run period**, not a one-off file import.

## State on 19 Dec
- shillinq imports files only: `lib/Service/Import/ImportProfile/EBoekhoudenProfile.php` reads the XAF auditfile plus the open-items CSV, through `ImportPipelineService`, `AuditfileParser` and `ImportBatchController` (spec `administration-import-migration`). The XAF route stays the way to take the opening balance.
- integriq mentions e-Boekhouden only in the text of `openspec/specs/saas-productivity-connectors/spec.md`. There is no adapter.

## Do
1. **Verify the API from the vendor before writing anything.** Use e-Boekhouden.nl's current official API documentation (REST, and whether the old SOAP API is still supported or being retired), including auth, session or token handling, rate limits, and the endpoints for ledger accounts (grootboekrekeningen), relations (relaties), mutations (mutaties/journal), invoices and articles. Cite the URLs in the spec. Do not guess endpoints.
2. **Spec** (opsx change in integriq, `accounting-source-eboekhouden`, with a delta in shillinq): a generic accounting-source adapter, so Exact, Moneybird and Snelstart can follow later.
   - It is read-only towards e-Boekhouden.
   - It syncs incrementally by mutation date or id, idempotently, keyed on the remote id.
   - It reuses shillinq's existing import mapping (the same target entities as `EBoekhoudenProfile`), so the file import and the API produce identical records.
   - It includes a reconciliation report: trial balance per period, e-Boekhouden against shillinq.
   - Credentials live in integriq's credential store, set by an admin.
   - A board is needed for the connection settings screen.
3. **Build** in small PRs to main. Test against fixtures built from the documented response shapes, and test that a re-run creates no duplicates.

Finished when the spec is archived and the connector plus its reconciliation pass on fixtures. Write in FOR-RUBEN which API credentials he must create in e-Boekhouden, and the parallel-run checklist. Create accounts/done/hub-eboekhouden-connector-1219.

## Rules (apply to every hub-migration lane)
- Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. App repos: base `main`, branch `feature/<lane>`, small PRs, `Refs #n` never `Closes`. Commits as Ruben van der Linde; no Co-Authored-By, Signed-off-by or Assisted-by trailers. Kill processes by PID only.
- Never read, print, log or commit credential files or token values (`~/.jira-migration.env`, `.npmrc`, `*.env`, keychains). You get no real Passwork, Jira, Tempo, GitHub-App or e-Boekhouden credentials: build against fixtures and dry runs. A real run is Ruben's, from the laptop, after he approves your dry-run report.
- Client data never leaves private repos. Public app repos get generic code and generic config only: no client names, people, amounts or issue text from the Jira dump, not even in tests, fixtures, PR bodies or COORDINATOR-QUEUE.md.
- Code is generic and named by what it does (an issue-tracker sync, an accounting source), never by a customer or procedure. Spec first (opsx change in the owning repo), then build. A new screen needs a drawn board on identity.conduction.nl/screens first; if none exists, draw it before building the screen.
- Verify per CLAUDE.md: diff check while building, the full suite once before pushing. Do not fix inherited findings.
- You may take several runs. Push what you reach, and log where you stopped in `accounts/app-state/<lane>.md`. Hand back each PR as `READY <repo>#<pr> <lane> <one line>` in COORDINATOR-QUEUE.md. Put anything that needs Ruben in accounts/FOR-RUBEN.md under `## <lane>`.
