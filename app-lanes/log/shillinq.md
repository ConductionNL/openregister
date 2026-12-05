# app lane shillinq (repo ConductionNL/shillinq, base development)
- 2026-12-05T08:44:39Z run 1 start: scope = every open change (7): competitor-parity-2026-09 hours-to-humaniq leges-at-intake mcp-action-tool-surface platform-help-agent receivables-payment-links tax-cbcr-and-pillar2-returns; all shillinq leases expired
PHASE 1 BUILD
- 2026-12-05T08:55:41Z START tax-cbcr-and-pillar2-returns branch app-lane/shillinq/tax-cbcr-and-pillar2-returns
- 2026-12-05T09:01:58Z MERGED tax-cbcr-and-pillar2-returns shillinq#3608 (7ae99e26): 4.1-4.3 ticked on real-XSD runs (public mirrors, not bundled); new open 4.4 (computed GLoBETax). Still open: 2.1 (Ruben, OECD terms), 4.4, 6.2 (live)
- 2026-12-05T09:03:13Z START hours-to-humaniq branch app-lane/shillinq/hours-to-humaniq
- 2026-12-05T09:03:39Z MERGED hours-to-humaniq shillinq#3609 (820556af): 5.3 delta specs. Open: 2.2/2.3/4.4/4.5 need runs on reachable installs (live in TESTING), 4.4 also the WBSO-tag decision
- 2026-12-05T09:03:39Z BUILD notes: tax-cbcr 4.4 (computed GLoBETax) blocked: needs a per-entity GloBE computation data model (FANIL, adjustments, deferred tax per entity) the records lack, a design change; leges-at-intake 2.2 blocked (ADR-085 payment step kind in portaliq); competitor-parity 1.2 waits on leges-at-intake; mcp/platform-help-agent chat halves need hermiq + an LLM; receivables 4.1 needs Mollie's network
PHASE 2 BOARD COMPARISON
- 2026-12-05T09:04:01Z BOARD COMPARISON: touched screens = minimum tax return detail (one new field, Accounting standard); no board on design-system main covers that page (zuiddrecht ShTaxes is the taxes overview, unchanged); hours-to-humaniq was docs-only. Nothing to fix.
PHASE 3 TESTING
- 2026-12-05T09:08:12Z TESTING: npm run lint on development had 1 error (import order, from #3605): fixed + merged shillinq#3610; 75 warnings left as is. Live stack up: NC 34.0.6 + embedded PostgreSQL 16.13 + OR main 6f743c4f + shillinq development
- 2026-12-05T09:17:37Z TESTING: check:strict on development: PHPUnit 13861/0 green; phpcs 8 errors -> 7 fixed (shillinq#3612), 1 left (Server::get in FilteredObjectListenerTrait, needs a signature change); phpmd 184 + psalm 594 inherited (psalm: stale OR stub, classes exist on OR main). Live bug fixed: CbC Checks endpoint 500 on NC34 (vsprintf on '1%' statement) shillinq#3613
- 2026-12-05T09:26:41Z TESTING: tax-cbcr e2e live green (tax director files 2026 report with CBC-2027-0001, report page, Assess scope, GIR safe-harbour file valid against real GIR XSD), spec fixes + 6.2 ticked: shillinq#3615 merged. Read figures needs a booked ledger (seed data). Other changes' live tasks blocked externally (see COORDINATOR-QUEUE NOTEs)
PHASE 4 ARCHIVE
- 2026-12-05T09:26:41Z ARCHIVE: no change has all tasks ticked (each keeps an externally blocked task, see NOTEs); nothing to archive
DONE
- 2026-12-05T09:43:34Z OVERFLOW run start
- 2026-12-05T09:43:34Z START OVERFLOW openregister/tasks-progress-report 4.2 (task inbox reads flow/node/overdue from the URL; or-12 NOTE 09:38:36Z) branch app-lane/shillinq/tasks-progress-report
- 2026-12-05T09:52:27Z MERGED OVERFLOW openregister/tasks-progress-report 4.2 inbox half: nextcloud-vue#2853 (c6c913a7, jest components 14562 green); openregister#11894 tasks.md note: MERGE PLEASE (refused). Left for or-12: dev bump + e2e follow-through (NOTE queued)
- 2026-12-05T13:43:38Z OVERFLOW run start
- 2026-12-05T13:43:38Z START OVERFLOW openregister/production-observability (Structured Logging: sensitive-data-in-logs audit) branch app-lane/shillinq/production-observability; dossiq and the tail of or-12 have no startable task (all time-gated, external or held)
- 2026-12-05T13:49:42Z MERGE PLEASE OVERFLOW openregister/production-observability openregister#12034 (Structured Logging ticked: 3 logger calls carried object data incl. DSAR gdprEntities, fixed + guard test). Merge refused (permission check), queued. BOARD: no screen touched. Left open in the change: Database Connection Monitoring (no query timing hook in IDBConnection, NOTE queued by or-11), Nextcloud Dashboard Integration (serverinfo has no extension point; no board) -> not archivable. Lease released.
- 2026-12-05T14:42:40Z OVERFLOW run start
- 2026-12-05T14:43:17Z START OVERFLOW dossiq/kvk-designed-confirmation-letter (all tasks ticked: verify + archive) branch app-lane/shillinq/kvk-designed-confirmation-letter
- 2026-12-05T14:53:03Z MERGE PLEASE OVERFLOW dossiq/kvk-designed-confirmation-letter dossiq#8313 (archive, all 3 tasks ticked, unit test 3/3, docx nl-NL + names checked; BOARD: no screen, it is a docx). Merge refused, queued. Lease released.
- 2026-12-05T14:54:29Z START OVERFLOW portaliq/an-inbox-shows-a-conversation-once (all tasks ticked: verify + archive) branch app-lane/shillinq/an-inbox-shows-a-conversation-once
- 2026-12-05T14:55:38Z MERGE PLEASE OVERFLOW portaliq/an-inbox-shows-a-conversation-once portaliq#3631 (archive; tests 10/10 + 18/18 green, requirement synced). Merge refused, queued. Lease released.
- 2026-12-05T14:55:38Z OVERFLOW run end: 2 archive PRs waiting on MERGE PLEASE (dossiq#8313, portaliq#3631); merges outside shillinq/nextcloud-vue/design-system are refused for this lane. No other unleased change with a startable task: dossiq rest blocked (dossiq-3 notes) or leased; or-12..or-09 tails blocked/time-gated/leased; pipelinq client-messages T07 waits on helper-pipelinq-1's QUESTION, others are instance drains; launchpad is local-only; integriq held by integriq-1/2.
- 2026-12-05T15:27:03Z portaliq#3631 closed by the coordinator: an-inbox-shows-a-conversation-once was already archived in portaliq#3636. dossiq#8313 still waits on MERGE PLEASE.
- 2026-12-05T15:41:54Z MERGED OVERFLOW openregister/production-observability openregister#12034 (0aeb42b6, merged by the coordinator from MERGE PLEASE): Structured Logging ticked; change stays open on Database Connection Monitoring and Nextcloud Dashboard Integration (recorded blockers)
- 2026-12-05T15:43:11Z OVERFLOW run start
- 2026-12-05T15:43:11Z START OVERFLOW shillinq/tax-cbcr-and-pillar2-returns 4.4 (GIR GLoBETax for a computed jurisdiction: per-entity computation record + renderer; dossiq/openregister/integriq/pipelinq/portaliq tails all leased or blocked per the 15:20-15:39Z overflow logs) branch app-lane/shillinq/tax-cbcr-gir-globetax
