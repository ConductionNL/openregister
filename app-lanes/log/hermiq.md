# hermiq app lane log
2026-12-05T07:19:32Z run 1 start (development 0340074). Scope: every open change of hermiq; 16 with open tasks, almost all live/external.
PHASE 1 BUILD
2026-12-05T07:21:32Z BUILD: only one code-ish task open across 16 changes (hydra-console-agent-leaves T1, ticked: work is on development). Two decisions recorded (agents-sharing T5, exapp-stage-workload 10). hermiq#2201 merged. All other open tasks are live/external.
PHASE 2 BOARD COMPARISON
2026-12-05T08:49:16Z BOARD: run 1 compared HmAdmin (admin-settings-tabs, the only screen touched) side by side; two differences need a decision (nc-vue version card fact list; instance answer-cache switch), recorded in admin-settings-tabs 2.2. hermiq#2202 merged.
PHASE 3 TESTING
2026-12-05T08:49:16Z run 2 start (development cab535d). Run 1 already merged hermiq#2203 (npm run lint was red on stale suppressions). New since run 1: Ruben's ANSWER on agents-sharing Task 5 (build the page half), or-02 quota handover, or-10 /graphs handoff, or-06 kill-switch relay.
- 2026-12-05T08:50:56Z START agents-sharing-and-catalog-columns branch app-lane/hermiq/agents-sharing-and-catalog-columns (Task 5 page half, per Ruben's 08:25Z answer)
- 2026-12-05T08:53:43Z MERGED hermiq#2204 agents-sharing-and-catalog-columns Task 5 page half (Implement ticked; Test = Playwright as admin, testing phase)
- 2026-12-05T08:57:08Z MERGED hermiq#2205 or-02 handover: Schedule schema x-openregister-quota perOrganisation 100 (register 0.86.2), quotaStatus reads OR's count and cap
- 2026-12-05T09:00:10Z MERGED hermiq#2206 or-06 relay (organisation-capability-halt 3.1): kill switch engages/releases OR's organisation halt, TenantKillSwitch reads OR halts. or-10 6.3 handed back: already true on development.
- 2026-12-05T09:25:16Z (re-logged; state writes from 09:05Z failed on a local file-mode change) TESTING: composer check:strict once on development 86d266f: lint ok, phpcs 3 errors, phpmd ~100 design findings (left), psalm 21, phpstan 5, PHPUnit 4E/1F; fixed all but phpmd in hermiq#2207 (PHPUnit 6989 green). npm run lint 0 errors.
- 2026-12-05T09:25:16Z LIVE stack (NC34, PG16 embedded, OR main, hermiq development): #2205/#2206 fell back on a real instance (hermiq container has() false for OR services); fixed hermiq#2208, live: quota limit 100 from schema, halt engaged+released in OR.
- 2026-12-05T09:25:16Z MERGED hermiq#2209 agents-sharing-and-catalog-columns e2e 5/5 live incl. the admin-only page; Newman full 241/253 (reds outside the change).
- 2026-12-05T09:25:16Z MERGED hermiq#2210 agent-data-migration D.1 + 7.2 verified live (legacy rows migrated, second run no-op, Schedule.agentId resolves).
- 2026-12-05T09:25:16Z MERGED hermiq#2211 testing notes (exapp-stage-workload 9 palette seen; skill-install-idempotency 5 blocked on dev-instance data).
PHASE 4 ARCHIVE
- 2026-12-05T09:25:16Z MERGED hermiq#2212 archived agents-sharing-and-catalog-columns and agent-data-migration. 14 changes left open, every open task blocked (COORDINATOR-QUEUE NOTE).
DONE
- 2026-12-05T09:49:55Z OVERFLOW run start
- 2026-12-05T09:49:55Z START OVERFLOW openregister/or-mcp-registration-event (hermiq migration; dossiq's unleased changes all deferred/externally blocked) branch app-lane/hermiq/or-mcp-registration-event-hermiq
- 2026-12-05T09:58:28Z MERGED hermiq#2213 OVERFLOW openregister/or-mcp-registration-event: hermiq announces HermiqToolProvider on RegisterMcpToolProvidersEvent (alias kept only without the event); diff check green, live not run (sandbox refused PostgreSQL start)
- 2026-12-05T10:05:50Z OVERFLOW or-mcp-registration-event: built nextcloud-app-template#203, decidiq#2648, buildiq#2089 (diff checks green), openregister#11910 status note; all four merges refused by this session's permission check (MERGE PLEASE queued). opencatalogi has no provider to migrate. dossiq's unleased changes all deferred/externally blocked. Run end; lease released.
- 2026-12-05T13:49:27Z OVERFLOW run start
- 2026-12-05T13:49:27Z START OVERFLOW openregister/register-document-store (V tasks only; or-11 DONE, or-12 remainder all blocked) branch app-lane/hermiq/register-document-store
- 2026-12-05T14:03:47Z OVERFLOW register-document-store: V.2 seen (9 test files red on ea4117fc, the commit before the build; 87 tests green on main f5eb388a); phpcs+phpmd fix on branch app-lane/hermiq/register-document-store (pushed); hydra gates running
- 2026-12-05T14:07:24Z OVERFLOW register-document-store: openregister#12062 opened (V.2 ticked with evidence; V.4 gates recorded; phpcs+phpmd fixed); merge refused by the session permission check, MERGE PLEASE queued. V.1/V.3/V.4/V.5 stay open (full suite + whole-tree check:strict red on inherited findings), so no archive. Lease released. Run end.
- 2026-12-05T14:49:39Z OVERFLOW run start
- 2026-12-05T14:49:39Z START OVERFLOW openregister/or-mcp-registration-event alias-scan removal (migrate the remaining alias registrations: petstore, portaliq) branch app-lane/hermiq/or-mcp-alias-removal
- 2026-12-05T15:00:56Z OVERFLOW or-mcp-registration-event: petstore#101 and portaliq#3632 opened (listener on RegisterMcpToolProvidersEvent; diff checks green, unit suites green); petstore merge refused by this session's permission check (MERGE PLEASE queued). Fleet development scan: shillinq, stackiq next; launchpad still on the alias (local lanes own launchpad).
- 2026-12-05T15:07:26Z OVERFLOW or-mcp-registration-event: shillinq#3623 and stackiq#2428 opened (same listener pattern, unit suites green: shillinq 13865 incl. re-recorded golden register(), stackiq 4568); openregister#12155 status note. Merges not done from this session (petstore merge refused by the permission check; MERGE PLEASE queued for all five). Alias removal stays open: those four PRs plus launchpad (local lanes). Leases released. Run end.
- 2026-12-05T15:49:28Z OVERFLOW run start
- 2026-12-05T15:49:28Z START OVERFLOW openregister/api-client-libraries 4.2 (e2e: client User-Agent in the caller record, Deprecation header) branch app-lane/hermiq/api-client-libraries
- 2026-12-05T15:56:39Z OVERFLOW openregister/api-client-libraries: openregister#12198 opened (4.2 ticked: e2e live 3/3, scenario annotations); merge refused by the session permission check, MERGE PLEASE queued. Rest of the change stays blocked (2.x/3.x new repos and package accounts, 1.3 and 4.1 wait on the first release), so no archive. Lease released. Run end.
- 2026-12-05T16:19:32Z MERGED shillinq#3623 OVERFLOW or-mcp-registration-event (merged by the coordinator)
- 2026-12-05T18:50:05Z OVERFLOW run start
- 2026-12-05T18:50:05Z START OVERFLOW openregister/leaf-mount-render-escape-hatch (hermiq half: tasks 1-2 already on hermiq development, live check 3 on NC34) branch app-lane/hermiq/leaf-mount-render-escape-hatch
- 2026-12-05T19:01:04Z OVERFLOW leaf-mount-render-escape-hatch: live NC34+PG16 (OR main 2f6ab824, hermiq development d2fccd7) found the Agent tab blank under Integrations on OR's object page, mount() never called: nc-vue CnIntegrationWidget tabbed mode had no CnLeafMountHost branch. Fix nextcloud-vue#2890 (jest red->green); live re-check with the built dist next.
- 2026-12-05T19:10:57Z MERGED OVERFLOW nextcloud-vue#2890 (fea9ee97) tabbed CnIntegrationWidget mounts mount-mode leaves; live re-check green (mount, unmount on tab switch, re-mount on return and on object change). PR openregister#12382 ticks leaf-mount hermiq tasks 1-3; merge refused, MERGE PLEASE queued.
- 2026-12-05T19:19:47Z OVERFLOW openregister/leaf-mount-render-escape-hatch: all tasks ticked (decidiq + integriq leaves live, ratification already in hydra ADR-066 decision 7, gate-24 run on hermiq/decidiq/integriq) and archived (new spec leaf-mount-render) on branch app-lane/hermiq/leaf-mount-render-escape-hatch, openregister#12382; merge refused, MERGE PLEASE queued. Lease kept until it lands.
- 2026-12-05T19:27:16Z MERGED OVERFLOW nextcloud-vue#2894 (745ed00d) + #2896 (96a6c2c1): CnIcon draws Creation, Signature, CloudSyncOutline (hermiq agent / decidiq sign-off / integriq synced-from leaf tabs drew the help circle on OR's object page; live-checked).
- 2026-12-05T19:29:11Z MERGED hermiq#2215 admin-settings-tabs 2.2: the two HmAdmin decisions taken conservatively (DECISION in COORDINATOR-QUEUE); 2.2 stays open for a pixel pass.
- 2026-12-05T19:29:11Z PR integriq#4370 (synced-from leaf icon SyncOutline -> CloudSyncOutline); merge refused, MERGE PLEASE queued.
- 2026-12-05T19:29:11Z OVERFLOW run end. Waiting on MERGE PLEASE: openregister#12382 (finishes + archives leaf-mount-render-escape-hatch), integriq#4370. Lease overflow-openregister-leaf-mount-render-escape-hatch kept until #12382 lands (expires 20:50Z). OpenRegister needs the next @conduction/nextcloud-vue@dev (after dev.22) for nc-vue #2890/#2894/#2896.
- 2026-12-05T19:30:07Z MERGED openregister#12382 (by Ruben, at ad16ca5c: every leaf-mount task ticked). The archive commit missed it; it is now openregister#12405 (MERGE PLEASE queued).
- 2026-12-05T19:38:36Z MERGED integriq#4370 (synced-from leaf icon CloudSyncOutline), merged from MERGE PLEASE.
- 2026-12-05T19:45:00Z ARCHIVED OVERFLOW openregister/leaf-mount-render-escape-hatch: openregister#12405 merged from MERGE PLEASE (new spec leaf-mount-render). Lease released.
- 2026-12-05T19:52:15Z OVERFLOW run start
- 2026-12-05T19:52:15Z START OVERFLOW nextcloud-vue/form-conditions-from-schema (filed 19:50Z, unleased; OR/dossiq tails all blocked per 19:2x surveys) branch app-lane/hermiq/form-conditions-from-schema
- 2026-12-05T19:58:24Z MERGED OVERFLOW nextcloud-vue#2927 (686e7c50) form-conditions-from-schema 1, 2, 5, 7-implement: schema x-openregister-visible-when/required-when to visibleWhen/requiredWhen (endpoint/source dropped), one predicate for both forms ({field,op,value} via evaluateVisibleWhenLocal), CnFormPage requiredWhen, OR rule refusals under their fields, root export + docs. jest 14 new green, mutation check 5/11 red, wider suites 4719 green (same 5 reds as on development).
- 2026-12-05T20:01:14Z MERGED OVERFLOW nextcloud-vue#2930 (14de5b19) form-conditions-from-schema 4: requiredFields on CnFormDialog/CnFormPage/CnIndexPage (list or per-schema map), config.requiredFields in the v2 schema; jest 6 green, mutation red, check:docs green.
- 2026-12-05T20:04:16Z MERGED OVERFLOW nextcloud-vue#2937 (c512c3c4) form-conditions-from-schema 6: Show when / Required when in CnSchemaPropertyActions (writes the two annotations, clear removes); jest 4 green, mutation red, l10n green.
- 2026-12-05T20:07:31Z MERGED OVERFLOW nextcloud-vue#2941 (27725363) form-conditions-from-schema 3 (CnFormPage dependent values) + 7 test half (root export test, public-safe OK, partials regenerated)
- 2026-12-05T20:07:31Z ARCHIVED OVERFLOW nextcloud-vue/form-conditions-from-schema (all 14 tasks ticked; requirements merged into openspec/specs/dialog-system; 12 @spec repointed) in #2941. Lease released.
- 2026-12-05T20:08:50Z START OVERFLOW nextcloud-vue/sandboxed-code-frame (task 2 protocol checks first; filed 19:50Z, unleased) branch app-lane/hermiq/sandboxed-code-frame
- 2026-12-05T20:10:30Z MERGED OVERFLOW nextcloud-vue#2946 (6d27e4fb) sandboxed-code-frame 2: src/codeFrame/protocol.js message checks (source, origin->remove, shape, 64KB bytes, channel, type per kind) + channel and connect/inputs builders; jest 12 green, mutation red.
- 2026-12-05T20:13:19Z MERGED OVERFLOW nextcloud-vue#2952 (0ca392f9) sandboxed-code-frame 1 (code half): schema 2.234.0 codeBlock on config.code and widget code, D1 refusals in validateManifestV2; jest 6 green, schemas 657 green. Open in 1: expression keys.
- 2026-12-05T20:15:39Z MERGED OVERFLOW nextcloud-vue#2958 (cafc4a0f) sandboxed-code-frame 1 complete (expression keys, schema 2.235.0; validateManifestCode 10 green, schemas 661 green).
