# App lane filinq (repo filinq)
- 2026-12-05T08:39:49Z run start, lease app-filinq; scope: every open change of filinq (13, 19 open tasks)
PHASE 1 BUILD
- 2026-12-05T08:40:52Z MERGED filinq#2664 blockers named, competitor-parity 11 ticked. BUILD: no other code task is buildable (migrate-signing 5.1 waits on the deferred write path; image-redaction 3.1/3.4 on openregister#11367 and redaction-guarantees-from-the-engine)
- 2026-12-05T09:03:35Z live stack up: NC 34.0.6 on PG 16 (embedded-postgres :55432), OR main 1c2eed1e, filinq development, eurooffice 11.0.7 + Euro-Office DS (docker :8081), Collabora CODE (docker :9980) + richdocuments 11.1.3
- 2026-12-05T09:03:35Z MERGED filinq#2665 document-editing-tools 3.3 measured (Euro-Office connector brokers no conversion; Collabora office_app). document-editing-tools now fully ticked.
- NOTE Euro-Office DS refuses to fetch from Nextcloud's private docker address unless ALLOW_PRIVATE_IP_ADDRESS is set; this run's permissions refused that setting, so the in-editor Euro-Office checks (edit-through-the-open-editor) stay open.
- 2026-12-05T09:13:39Z START edit-through-the-open-editor branch app-lane/filinq/edit-through-the-open-editor (live Collabora found two relay defects; fix pushed)
- 2026-12-05T09:17:53Z MERGED filinq#2666 edit-through-the-open-editor: relay fixed for Collabora in the Files viewer (frame name, form-post origin, "unmodified" save); unsaved-changes test ticked; open-in-each-suite has Collabora done, Euro-Office connector half blocked (private-IP filter)
PHASE 2 BOARD COMPARISON
- 2026-12-05T09:18:49Z no screen with a board was touched this run (docs, the editor relay script and its toast only); nothing to compare
PHASE 3 TESTING
- 2026-12-05T09:21:14Z MERGED filinq#2667 archived boot-skips-an-up-to-date-settings-import, dashboard-widgets-on-demand, competitor-parity-2026-09, document-editing-tools. npm run lint: 0 errors (136 warnings). composer check:strict running
- 2026-12-05T09:21:47Z MERGED filinq#2668 blockers named for image-redaction 5.4 and the portaliq signing walk
- 2026-12-05T09:22:33Z TESTING on filinq development: composer check:strict: lint, phpcs (0 errors), psalm, phpstan, PHPUnit 8798 tests OK (7 skipped) green; phpmd red on inherited debt in untouched files (no PHP changed this run). npm run lint 0 errors. Live: Collabora relay flow (filinq#2666), conversion on Euro-Office/Collabora (filinq#2665). No Playwright spec added or touched.
PHASE 4 ARCHIVE
- 2026-12-05T09:22:33Z archived 4 changes (filinq#2667). Left open, every remaining task blocked and named in its tasks.md: companion-knows-the-open-document, hermiq-ai-tooling 4.2, mcp-generation-tools 2.3/2.4 (Hermiq with a language model); edit-through-the-open-editor (Euro-Office private-IP filter); image-redaction 3.1/3.4/5.1/5.4 (openregister#11367, anonymiq); migrate-signing-to-or-tasks 5.1 (deferred write path); portal-signing-actions (portaliq walk); propose-grondslag-per-entity-type 7.x (OpenAnonymiser team); zgw-document-bridge 2.5 (OpenConnector + ZGW API). filinq development at b3756188.
DONE
- 2026-12-05T09:45:27Z OVERFLOW run start
- 2026-12-05T09:45:27Z START OVERFLOW openregister/scoped-api-tokens (or-12 NOTE BUG 09:43:05Z: scoped token refuses default-open schemas; then 4.1/4.2b) branch app-lane/filinq/scoped-api-tokens
- 2026-12-05T09:57:33Z PR openregister#11899 OVERFLOW openregister/scoped-api-tokens: default-open token bug fixed, 4.1 ticked (e2e 4 passed live), 4.2b list+actorVia live; merge refused, MERGE PLEASE queued. Left open: 4.2b Newman, W.1, V.*
- 2026-12-05T10:00:15Z openregister#11899 +Newman 30/30 (4.2b ticked); W.1 blocked (no route authenticates a Consumer), V.* process tasks left; change not archivable this run
- 2026-12-05T10:00:34Z START OVERFLOW openregister/record-tasks-tab (3.2, then archive) branch app-lane/filinq/record-tasks-tab
- 2026-12-05T10:01:57Z PR openregister#11905 OVERFLOW openregister/record-tasks-tab 3.2 ticked + ARCHIVED (validate --strict valid); merge refused, MERGE PLEASE queued
- 2026-12-05T10:01:57Z OVERFLOW run end: 2 PRs open for the coordinator (openregister#11899, #11905); both leases released. dossiq had nothing unleased and buildable (all remaining tasks blocked/deferred or in dossiq-N lanes).
- 2026-12-05T13:37:31Z OVERFLOW run start
- 2026-12-05T13:38:49Z resuming own open PRs openregister#11899 #11905 (both conflict with main; leases adopted and renewed)
- 2026-12-05T13:49:15Z openregister#11905 and #11899: main merged in, conflicts resolved, re-verified (unit 9073 OK); merge refused again, MERGE PLEASE queued for both. Leases kept until they land.
- 2026-12-05T13:50:17Z OVERFLOW run end: openregister#11899 (scoped token on a default-open schema) and #11905 (archive record-tasks-tab) brought up to main and re-verified; merges refused by this session's permission check, MERGE PLEASE queued; both leases released. Next run: or-mcp-registration-event alias removal (migrate portaliq + petstore onto RegisterMcpToolProvidersEvent first) or the end of or-11.
- 2026-12-05T14:37:27Z OVERFLOW run start
- 2026-12-05T14:38:48Z START OVERFLOW openregister/an-object-lists-its-grants-with-their-origin (5.1 consumer evidence + archive) branch app-lane/filinq/an-object-lists-its-grants-with-their-origin
- 2026-12-05T14:39:55Z PR openregister#12123 OVERFLOW openregister/an-object-lists-its-grants-with-their-origin: 5.1 ticked (dossiq consumer archived 4 Dec), ARCHIVED, @spec repointed; merge refused, MERGE PLEASE queued
- 2026-12-05T14:39:55Z OVERFLOW run end: dossiq has no unclaimed buildable change (dossiq-3 DONE, rest blocked or leased); or-12/or-11 ends blocked or leased. 3 PRs wait on the coordinator: openregister#11899, #11905, #12123. This session's permission check refuses every merge.
- 2026-12-05T15:40:58Z openregister#11905 closed by the owner without merge; record-tasks-tab is archived on main by another route, nothing left to do
- 2026-12-05T15:43:05Z OVERFLOW run start
- 2026-12-05T15:43:05Z openregister#11905 closed: main archived record-tasks-tab itself (#12169), so the PR is redundant. openregister#11899 brought up to main again (merge clean, @spec repointed to the synced auth-system spec, PermissionHandler/Token unit 560 OK); merge still refused, MERGE PLEASE stands. #12123 merge refused again.
- 2026-12-05T15:43:05Z START OVERFLOW openregister/a-file-text-read-for-consuming-apps 3.1 (FileTextReaderInterface into hydra-gates contracts in ConductionNL/.github) branch app-lane/filinq/a-file-text-read-for-consuming-apps
- 2026-12-05T15:44:02Z a-file-text-read-for-consuming-apps 3.1 dropped: already open as .github#1022 (or-x5) and #1026 (or-09). Lease released.
- 2026-12-05T15:44:02Z OVERFLOW run end: no unleased, unblocked change left at the OR list ends (rest leased, in an active OR lane, or blocked per its notes; dossiq not attachable this run and DONE/leased per earlier runs). Open for the coordinator: openregister#11899, #12123 (MERGE PLEASE). Notes queued on .github#991 false positives and the duplicate contract PRs. No leases held.
- 2026-12-05T18:37:18Z OVERFLOW run start
- 2026-12-05T18:41:04Z openregister#12123 superseded by #12331 (archived on main 18:34Z); close refused by this session's permission check, NOTE queued. #11899 re-checked: merges clean into main f23baa44, merge refused again, MERGE PLEASE stands.
- 2026-12-05T18:41:24Z OVERFLOW run end, nothing taken, no leases held. Surveyed every unleased open change in dossiq (all dossiq-3 tails: release-after removals, live drains, deferred retirements), openregister or-12/or-11 ends (notification-links 6.4, anonymisation 8.1, production-observability, instance-hardening 4.2, api-client-libraries: all blocked; 4.2 already open as #12198), integriq (integriq-2 surveyed 17:33Z, rest leased), pipelinq (drains, screen-reader audit, live portal-sign), portaliq (resident-menu-link-items 4 waits on workspace-demo kvk.tsv; others time-gated), decidiq, keepiq, opencatalogi, shillinq, learniq, humaniq, hermiq (all open tasks need people, accounts, LLM/ExApp, proxy-refused hosts or a release drain). launchpad and planninq have no open change.
- 2026-12-05T19:37:08Z OVERFLOW run start
- 2026-12-05T19:40:13Z START OVERFLOW openregister/flow-typed-principals 7.4 (PHPMD structural: UserTaskNode, UserTaskPerformers, TaskMapper, TaskInboxCriteria) branch app-lane/filinq/flow-typed-principals
- 2026-12-05T20:27:59Z PR openregister#12448 OVERFLOW openregister/flow-typed-principals 7.4: PHPMD structural findings cleared (UserTaskConfigForm, UserTaskAgentRequest split out of UserTaskNode/UserTaskPerformers; reasoned suppressions on TaskMapper/TaskInboxCriteria), 2 new unit tests, Flow 3268 + Db 6921 unit OK; merge refused, MERGE PLEASE queued. 7.4 stays open for the l10n gates (red at HEAD) and a full-suite pass. Lease released.
- 2026-12-05T20:27:59Z OVERFLOW run end: 1 PR for the coordinator (openregister#12448). No leases held.
- 2026-12-05T20:37:24Z OVERFLOW run start
- 2026-12-05T20:39:54Z openregister#12448 MERGED by the coordinator (flow-typed-principals 7.4 PHPMD structural cleared); 7.4 still open for the l10n gates and a full-suite pass.
- 2026-12-05T20:42:08Z START OVERFLOW nextcloud-vue/archive-refused-m-to-r (fully ticked changes m..r still open after #2970: sync delta specs, move to archive) branch app-lane/filinq/archive-refused-m-to-r (lease overflow-nextcloud-vue-archive-refused-m-to-r)
- 2026-12-05T20:44:50Z MERGED OVERFLOW nextcloud-vue/archive-refused-m-to-r nextcloud-vue#2997 (7fa13952): 26 fully ticked changes m..r archived, delta specs synced (missing MODIFIED targets in manifest-delta-merge and json-manifest-renderer appended; 5 new living specs), @spec repointed; 26 touched jest suites 119/119, check:docs green, eslint 0 errors. BOARD: none.
- 2026-12-05T20:45:55Z MERGED OVERFLOW nextcloud-vue/cn-tasks-entity-source 4.4 nextcloud-vue#2998 (3e5a268e): hydra-gates schema on .github main already carries entitySource tasks; ticked with that evidence. 6.2 (live) left open.
- 2026-12-05T20:46:50Z MERGED OVERFLOW nextcloud-vue/flow-board-canvas-chrome nextcloud-vue#3002 (7d0f0fa9): ARCHIVED (4 ADDED synced into specs/flow-board, refs repointed); the two 'not in this change' lines became follow-up notes + coordinator NOTE. jest 22/22, eslint 0 errors. BOARD: none.
- 2026-12-05T20:47:56Z CLOSED OVERFLOW nextcloud-vue/checklist-run-start-at-first-open nextcloud-vue#3009: duplicate, another lane archived it unleased as #3007 a minute earlier. Nothing lost.
- 2026-12-05T20:48:49Z START OVERFLOW openregister/rbac-cross-organisation-is-explicit 5.1 (filinq's marker PR) branch app-lane/filinq/rbac-cross-organisation-is-explicit-filinq
