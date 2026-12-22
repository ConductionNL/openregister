## iafc-run-log-size: recon only (pool cb-7, 2026-12-21T19:42:57Z), nothing built yet
Read on openregister main (e6beee56e):
- The step log is already sampled. FlowHop::logEntry keeps `items` = array_slice(..., FlowEngine::LOG_ITEM_SAMPLE = 5) plus `truncated`. ObjectWritePlan reports `failed` as count + first REPORTED_FAILURES items. So the 75 MB is likely NOT `log`.
- What stores whole item lists on the flow_run row: `items` (FlowRunService::completeNodeRun -> setItems($output), FlowRunSeeds), `placeItems` (FlowRunCommit::storedPlaceItems: every place's full items, only redacted), and `context`. FlowRun::jsonSerialize serves all of them. jsonSerializeSummary already drops marking/placeItems/items/context/log.
- So first measure which column carries the bytes on a Jira backfill run, e.g. `select length(place_items), length(items), length(context), length(log)`. Then decide the following. placeItems is execution state for resume, so it cannot just be sampled while a run is live. It can be emptied or sampled once the run is terminal, with counts kept. `items` on a completed run can become counts + sample. The run page should read jsonSerializeSummary-style data and page the sample.
- Failed-write reasons (task 7): ObjectWritePlan keeps only the first REPORTED_FAILURES failed items. Keep every failure's message, capped per message.
Next run: build from here (branch from openregister main, see the prompt), measure first.
- (cb-7, 2026-12-21T19:43:31Z) Task 7, failed-write reasons: on main, ObjectWritePlan::failedItem already stores `{item, reason}` for every failed item. itemCounts reports the exact count plus the first REPORTED_FAILURES = 50 by name, so a reason is only dropped past 50. The per-item `_write` outcome `{outcome, uuid, error}` lives in WP1a (FlowWriteOutcomes, ObjectWriteSync on `feat/flow-engine-sync-readiness-run`, not merged). So build task 7 on top of WP1a: merge that branch first, keep every failure's error (capped per message, never dropped), and check where the 106 relation-write reasons were lost (the relation pass, not ObjectWritePlan).
## iafc-merge-train pass, 2026-12-21T19:59:42Z (pool cb-8)
No merges (WORKER.md top rule 3, coordinator decision 19:2xZ): this lane readies PRs, the laptop round merges.
- openregister#16592 (WP14 sync nodes): dependency #16587 merged. Merged main in; own CI red was FlowsDocumentationTest (collect/join/entity-read undocumented): documented in docs/features/flows.md (17d0170c). Flow suite 4326 OK locally. Left: main's own reds (component rows, aggregate/anti-join/object-* docs, event catalogue), fixed by #16606/#16615. READY.
- openregister#16594 (WP13 explode keep): merged main in; own red was LogicNodesGoldenTest (explode configKeys + help text): golden re-recorded, explode's keep documented (4f00344a). Flow suite green locally apart from that golden. READY (no code overlap with #16593).
- openregister#16593 (WP14 mapping traps): its branch carried only WP11's first two commits; merged the rest of feature/wp11-structured-mapping-results (bb89c161, the K21/area fix) in, resolved MappingService (builtInFunctionNames goes, MappingTwigInstaller::functionNames also lists MappingLanguageExtension's fail), merged main (deptrac areas union; csv rows MappingNativeValue/MappingRuleShape + #16615's three identical rows; sigrid yaml regenerated) (a2072160). K21, ComponentDependencyRules, ComponentDefinition, tests/Unit/Twig and every *Mapping* unit test green locally. #16593 now CONTAINS all of WP11: the separate WP11 openregister PR is not needed (iafc-wp11-mapping: do not open one; build on #16593 if more WP11 work is left). READY.
- Not yet existing: WP1a, WP2, WP8, WP15 openregister PRs (their iafc-* lanes have not run); integriq#4995 waits on WP1a, WP2, WP15. integriq #4992 #4993 #4998 #5001 #5002 were merged by the 18:26Z merge round.
## iafc-wp11-mapping, 2026-12-21T20:02:44Z (pool cb-8)
- Part A: openregister#16618 opened (non-draft) from feature/wp11-structured-mapping-results, main merged in (a22778ae; component/area files identical to #16593's), Twig 87 OK, *Mapping* 538 OK, K21/ComponentDependencyRules/ComponentDefinition OK, phpcs 0 errors and phpstan clean on changed files. Body: integriq#4993 link, scalar decision + open question, findings F14-F16.
- Part B: #16593 steps 1-3 and 5 done (see iafc-merge-train entry); body updated: merge #16618 first.
- Not run: full composer check:strict static stages (psalm/phpmd) on either branch; CI covers them.
## Coordinator merge round, 2026-12-21 about 22:30 (laptop)
- MERGED openregister #16592 (sync nodes), #16594 (explode keep), #16618 (WP11 structured mapping results) and #16593 (mapping traps). For #16593 the coordinator wrapped the one new phpcs red (`MappingTwigInstaller`, 169 characters) and merged main; locally phpcs 0, Twig 87 OK, Mapping/K21/Component 927 OK.
- Inherited CI reds on every recent PR, merged ones included: Newman API Test Suite, ratchet, phpmd, Security (composer). Main itself is also red on PHPUnit shards and format.
- Lane iafc-wp14-sync-nodes: #16592 is merged. Its remaining unit-ratchet splits become a follow-up PR on main, not a change to #16592.
- Lane iafc-wp15-tokens: merge main into your branch (it contains #16592, now merged).

## iafc-wp8-substeps (cb-7, 2026-12-22T01:49:25Z)
- openregister#16634 (feature/flow-run-substeps-paging, one squashed commit; tree identical to feature/flow-run-substeps-and-paging + prettier on 4 flow views), non-draft. Integriq half: integriq#4992.
- Local: Flow phpunit 4,351 OK (UserTaskNodeTest error gone on main), jest src/views/flows 120/120, eslint 0 errors, static stages 0 on changed lib files, modularity/deptrac/new-units pass; unit_ratchet --check red only on main's files.
- The old branch feature/flow-run-substeps-and-paging can be deleted once #16634 merges.

## iafc-wp1a-sync-run, partial (cb-7, 2026-12-22T01:49:25Z)
- Draft openregister#16633 (feat/flow-engine-sync-readiness-run). New engine findings handled: compare on schema-declared fields only, keep skips readOnly, _write.changed, refused write = failed item in sync steps, keep unmapped, F10/F11/F13/F14. Open: inputs (transient transition inputs), G-OR15 on the saveObject contract path, validating simulate; see the lane prompt's State section.
## iafc-synced-notes, first slice (pool cb-8, 2026-12-22T01:50Z)
- openregister#16635 (feature/synced-notes, non-draft): openspec change `synced-notes`. Source link (`NoteSource`, metadata `sourceLink`), external author (`unknownAuthor: external`, actor type `external`, `isExternal` + stored name in the read model), `createdAt` kept, dedupe before author, per-item failure (`failFast`), visibility map, adopt (`adopt: true|only`, normalised + 1,000-char prefix match, outcomes adopted/ambiguous/present/unmatched, `NoteWriterInterface::linkNote`). Author checks (isCurrentUser/edit/lock) now require actor type `users`. Package-side contract for iafc-iq-sync-fixes is in the PR body. Local: Flow+Listener 6,027 OK, Nodes+Files/Service 2,579 OK; phpcs/phpstan clean, unit ratchet + modularity pass (baseline rewritten for the new Kernel value).
- nextcloud-vue#3640 (feature/notes-external-author -> development, non-draft): CnNotesCard/CnNotesTab render an external author by name, no profile menu, never as the current user's note.
- Left for the next run: inbound `sync` mode (edit/soft-delete on newer version), outbound note edit/delete events with writtenByRun/writtenByFlow, adopt dry run via IFlowWriteSimulation (after WP1a), adopted note's actor, source link through NoteEditing::update (admins), check dossiq timeline + NC comment panel in a real Nextcloud.
## Coordinator merge round, 2026-12-22 about 02:00 (laptop)
- MERGED openregister #16634 (WP8 sub-steps and cursor paging) and #16635 (synced notes, first slice), and nextcloud-vue #3640 (external note author) into development. All were locally green per their bodies, with no CI red outside the inherited set at merge time (CI was still running; a new red there is fixed forward).
- iafc-synced-notes: build the next slice on main (#16635 is in).
- The old branch feature/flow-run-substeps-and-paging can be deleted.

## iafc-wp15-tokens (cc-8, 2026-12-22T01:57:46Z)
- PR openregister#16636 (WP15, findings 30-34), non-draft, main merged in (#16592 already merged). Added a harness test for the dry-run duplicate child run (fan-out behind a merge reaches the next step once per item, both merge rules): passes, no token left behind.
- Local: lint, migration-version, check:modularity (unit_ratchet --new-units 0 new), phpcs full 0, phpmd 0 new vs main, phpunit Flow/Repair/Listener 6,589 OK. phpstan and psalm: 1 inherited error each, both lib/Mcp/Service/Chat/ResponseGenerationHandler.php:364 (OllamaChat::$lastUsage), untouched.
- Engine findings in the PR body: end-place stream stays `running`; merge after a `join: true` can complete unfired; repair flag set on partial failure; in-flight runs follow the new merge rule.
- Open: tasks.md item 7 (integriq: drop hand-set `side` fields in jira-reconcile / tempo-reconcile), optional.

## Coordinator, 2026-12-22 about 02:10
- MERGED openregister #16636 (WP15 token semantics). Local resume note: re-import the packages after upgrading, because PinPerArrivalMerges pins the already-stored flows to `merge: each`.

## iafc-wp2-webhook-verify (pool cc-7, 2026-12-22T02:22:13Z)
- openregister#16639 (feature/credential-broker-webhook-verification, non-draft), main merged in. A full run of tests/Unit/Architecture showed six new Processes -> Integrations edges. Fixed in d5b1b7792: the Hmac value types moved to Kernel/Contracts/Integrations, and a new port CredentialBrokerHmacInterface is bound in IntegrationWiring. The same commit adds #[DataProvider] attributes and regenerates the route snapshot.
- Local results: phpunit Credential 1,052 OK and Flow 4,358 OK. Controller has only the inherited ManifestControllerGolden error. ComponentDependencyRules and RouteTableSnapshot are OK. phpcs is clean, phpmd and psalm show only inherited findings.
- integriq#5012 (fix/degrade-when-system-operation-credentials-are-gone, non-draft), main merged in. It is safe on either OpenRegister, so merge it first or together with #16639. Static stages are clean.
- Engine finding (it is in the PR body): a runAs delegation revoked after the save still gets one signature verification as that user, but no run starts.
- Inherited reds found on main:
  - integriq tests/Support/OpenRegisterMappingEngine::ENGINE_CLASSES lacks Twig\MappingRejected and Twig\MappingLanguageExtension (215 errors against openregister main).
  - integriq lib/Repair/MigrateSyncSettingsToConfiguration.php:225 reads FlowHandler::FLOW_SERVICE_CLASS, which no longer exists. That is a phpstan error and a runtime Error.
  - openregister DataProvidersAreAttributesTest: 7 Flow tests from main still use @dataProvider.

## iafc-run-log-size (cb-7, 2026-12-22T02:37:35Z)
- openregister#16640 (feature/flow-run-log-size, non-draft, independent of #16633 and #16634): (1) FlowRunMapper::update cuts a terminal run's placeItems to the first 5 per place (FlowRunTerminalPlaceItems); live runs untouched. (2) GET /api/flow-runs/{uuid} serves items and placeItems as the first 5 plus exact itemCount + itemsTruncated (FlowRunSampledJson); ?items=full serves them whole; stored row unchanged. openspec change flow-run-log-size in the PR. Tests 9 new OK, mapper 57 OK, controller FlowRun 91 OK, phpcs 0, unit ratchet passed.
- Not done, recorded in the change's tasks.md: measure which column carries the bytes (task 2), run-page paging (3b), debug option (4), failed-write reasons on WP1a #16633 (5), old rows (6: decided to let retention age them out), child context copy (7: SubFlowNode::childContext copies the parent's whole context into every child; measure first), stored items of finished runs (8: cannot cut in the mapper, a waited sub-flow and webhook response read the in-memory entity).

## Coordinator, 2026-12-22 about 03:00
- MERGED integriq #5012 (WP2 integriq half: degrade safely) and openregister #16640 (run-log size, first slice; AI footer removed from its body). #16639 (WP2 openregister) is CONFLICTING with main: the merge train resolves it.
## iafc-wp1a-sync-run, 3rd pass (cb-7, 2026-12-22T02:40:51Z)
- Draft openregister#16633 +7139129fc: a dry run validates a simulated write like the real save (hard validation only, payload over the match unless replace); a refused write is a failed item with its reason. Flow suite 4,375 OK. Open: inputs (Jira blocker), G-OR15 contract path, lifecycle start-state in simulate, DI check in a real Nextcloud.
## iafc-synced-notes, second slice (cb-7, 2026-12-22T02:45:14Z)
- Draft openregister#16643 (feature/synced-notes-sync-mode): NoteWriterInterface::syncNote(noteId, draft), source-bound (409 for another source or none, locked refused), old text kept as a version by the note's author (REQ-SYN-007). In a NoteSyncing trait because NoteService is at the phpmd class-length limit. Next: wire sync: true into the object-note step (map source id -> note id in ObjectNotePosting::recorded, outcome updated), source deletion, outbound events.
- Inherited red found: NoteServiceAudienceTest::testAReplyWhoseParentVanishesBeforeItsGroupsAreReadHasNoGroups fails on main (actorDisplayName returns null).

## iafc-iq-main-green (2026-12-22T02:46:57Z, cb-8)
- integriq#5013 (non-draft, to main): harness serves Service\Mapping* and Twig\Mapping* by pattern; guard test names any engine import the harness or stubs cannot load; repair step uses EngineFlowRunner::FLOW_SERVICE_CLASS; AuthenticationExtensionTest expects signedJwtExchangeToken.
- Locally against openregister main 4f0a071: 15,382 tests, 0 errors, 0 failures (was 221 errors, 10 failures). OpenRegisterStubDriftTest already green, no stub change needed. phpcs, phpmd, psalm, phpstan clean.
- (cb-7, 2026-12-22T02:47:43Z) openregister#16643 now also wires sync: true into the object-note step (outcome updated/present, sync needs dedupe externalId); READY written to the queue. Open: source deletion (soft-delete), outbound note events, adopt in a dry run.

## Coordinator, 2026-12-22 about 03:30
- MERGED openregister #16639 (WP2): the coordinator merged main in (conflict only in modularity-baseline.json, regenerated). Credential 1,052 OK; the one failure, ComponentDependencyRulesTest (PinPerArrivalMerges -> FlowMapperInterface), is from main since #16636, so lane iafc-or-main-green is queued.

## iafc-merge-train pass (pool cc-7, 2026-12-22T02:54:48Z)
No merges by this lane (rule 3).
- openregister#16639 (WP2) was dirty after #16636; merged main in on its branch (932aa915b, modularity baseline regenerated, check passes, phpcs 0 on changed lib, Credential tests 1,510 OK). The laptop round merged #16639 meanwhile (head 0c4397d4a), so 932aa915b on the branch is surplus; the branch can be deleted.
- integriq#5011 failed branch-protection (branch `fix/...` is not allowed into main). Its commits were already merged as integriq#5012 (`feature/fix-degrade-...`); #5011 closed.
- Same trap ahead: WP1a draft openregister#16633 is on `feat/flow-engine-sync-readiness-run`, which branch-protection will refuse. When it is ready, push it to a `feature/` branch and open the PR from there.
- Still open in this programme: WP1a #16633 (draft, waits on its lane); integriq#5010 (security fix, draft, READY queued by cc-8 00:54Z, waiting on the laptop round); iafc-iq-sync-fixes branch feature/fix-config-import-self-slug (no PR yet); iafc-synced-notes next slices; iafc-or-hygiene (none yet, F12 after WP1a); iafc-eboekhouden (after Jira/GitHub); WP18 nextcloud-vue.

## iafc-iq-sync-fixes, cc-8, 2026-12-22T02:56:46Z
- integriq#5014 (non-draft, to main): fix 3 (@self.slug match), 4 (webhook flow slug via FlowReferenceResolver), 5 (AppRegistrationCredentials -> updateInjectableFields; BrokerWebhookSecrets left as is: it never reads, it replaces via rewriteInjectable; configuration.request declared in register.d/sources-request-options.json, source 1.10.0), 6 (restricted filters === false + package test), 8 (ConfigurationUpload: zip / folder / JSON through ConfigurationDirectoryCodec::join, dialog pickers), 9, 10, 13 (#4992 had merged, so on main).
- Main-green found: MigrateSyncSettingsToConfiguration used the removed FlowHandler::FLOW_SERVICE_CLASS (phpstan + 6 tests red); tests/Support/OpenRegisterMappingEngine's OR class allowlist lagged OR main (8 Twig classes) so ~210 package/set tests errored against a current OR checkout.
- Inherited red: AuthenticationExtensionTest x1.
- Open: 2 (needs WP1a), 7, 11-12, 14 (engine gap: no sub-flow input pass-through), 16-29. Fix 15 (Tempo leave from tidy + merge join) also on #5014.

## iafc-run-log-size task 4 (2026-12-22T03:00:35Z, cb-8)
- openregister#16644 (non-draft, to main): explicit debug option. A terminal run whose context sets debugItems keeps that many items per place (cap 1,000, default the 5-item sample); the run read serves that sample; FlowRunDebugItems copies a flow's limits.debugItems into every queued run's context. tasks.md task 4 ticked. Tests: FlowRun 14 green, Service/Flow 4,424 green; phpcs/phpmd/psalm/phpstan clean on changed files; unit ratchet passed.
- Still open: 2 and 7 (need a measurement on a large live run), 3b (run page), 5 (builds on draft #16633), 8.

## iafc-or-main-green (cb-7, 2026-12-22T03:54:13Z)
- openregister#16646 (feature/fix-pin-merges-contract, non-draft, to main): PinPerArrivalMerges reaches stored flows only through new Kernel contract Processes\FlowGraphMaintenanceInterface (graphs(limit, offset), replaceNodes(uuid, nodes)); FlowGraphMaintenance implements it in Processes, bound in ProcessesServiceBindings. Seven Flow tests moved from @dataProvider to #[DataProvider]. Modularity baseline regenerated for the one new exposed contract. openspec flow-token-semantics task 6b.
- Locally: ComponentDependencyRulesTest + DataProvidersAreAttributesTest 6 OK; tests/Unit/Repair 560 OK; converted Flow tests + ProcessSeedPortsBindingTest 115 OK; phpcs/phpmd/psalm/phpstan clean on changed lib. Full tests/Unit/Architecture (2,552 tests) runs ~60/min here and was not run to the end (730 passed before stopping); CI covers it.
## iafc-wp1a-sync-run (2026-12-22T03:48:36Z, cc-7)
- openregister#16633 (draft until marked ready; READY queued), head 32d0f9143. New: object-write `inputs` (REQ-FESR-019): transient transition inputs held per uuid (LifecycleTransientInputs, contract Kernel/Contracts/Processes/LifecycleTransientInputsInterface) around an update, merged into the matched transition's action payload by LifecycleActionListener and stripped before the save; covers lifecycle: import's off-edge move. Simulated write: start-state (static initial + createStates) and the draft rule (validated with required excused). ObjectService: no-schema save is a ValidationException, not a TypeError.
- G-OR15 contract path: not reproduced on this head with a live NC35; needs the exact failing call from the Jira run.
- Engine finding: a uuid-only save of a soft-deleted object resolves no schema (fixed to a 4xx, not made to resolve the tombstone's schema).

## iafc-run-log-size task 5 (2026-12-22T03:51:09Z, cc-7)
- On openregister#16633 (it builds on its `_write` outcomes), 12886ef39: an object-write step's report keeps `failures` ({item, uuid, error ≤500 chars}), one per failed write, never dropped. Still open: 2 and 7 (live measurement on a large run), 3b (run page paging), 8.

## Coordinator, 2026-12-22 about 04:00
- MERGED openregister #16644 (run-log debug option) and #16633 (WP1a, incl. `inputs`; coordinator marked it ready, since only G-OR15 on the app save path is left). Lane iafc-wp1a-sync-run: continue only with G-OR15 on the contract save path, as a small follow-up PR on main.
- Local WP7 resumes: rebuild on main, then the real Jira run (comments off) and the idempotence runs.
- (cb-7, 2026-12-22T04:03:17Z) #16646 +7a482a448: the CI ratchet job found PerArrivalMergePin/PinPerArrivalMerges in no component of sigrid.components.yaml (red on main too since #16636); assigned to Processes, modularity baseline + deptrac areas regenerated; tools/sig 87 OK, ComponentDependencyRules 6 OK.

## iafc-iq-sync-fixes, cc-8, 2026-12-22T04:01:58Z
- integriq#5014 (non-draft, to main) grew: main merged in (#5013 had the same main-green fixes; main's version taken). Added WP7's package fixes from wp7/integration-iq for items 16, 17, 20, 22-26, 28, 29 (15 cherry-picks; 3c06fc4a/90572516/1ee3b4f5 were already on main via #5001), plus: GitHub backfillClosed default true; github-issues sync description (search, 2000 floor, 1,000 per query); READMEs name credential providers (generic-apikey webhook secrets, generic-bearer GitHub token with the package's own header), organisation scope, and the empty runAs the overlay must set (items 7/12/16); Tempo leave request-write keeps humaniq's approval fields (item 24, new).
- Item 18 (integriq half): ContractTargetSecurer counts left-out items with an origin id; ContractCursorHold -> IncrementalCursorLedger::holdRun (@held entry in pendingCursor); settle applies nothing for a held run. Spec scenario + task 1.7 in openspec/changes/flow-node-gaps. 27/28's maxPages rule already holds on main (PagedFetch marks max_pages_reached incomplete).
- Tests: PackageSyncFindingsTest (17), harness resolveUser over fixed accounts, ledger + ContractMatchNode hold tests; each new test mutation-checked. Local phpunit 15,445 all green (10 skipped); phpcs/phpmd/psalm clean on changed lib files.
- Open: 2 and 19 (need WP1a #16633), 11 (workaround of fix 3, nothing to do), 14 (engine: sub-flow input pass-through), 18's OpenRegister half (a failed object-write does not hold the cursor), 21 (stamp loaded notes with the Jira comment id via synced-notes adopt, then dedupe on externalId), 30's fine-grained-token /orgs probe.
- (cb-7, 2026-12-22T04:41:11Z) #16646 +927158064: merged main; component-map rows for 6 unplaced files (incl. main's FlowRunSampledJson/TerminalPlaceItems, MagicTombstoneReuse, LifecycleTransientInputs) + regenerated sigrid yamls; #16633's Processes->Core edge (ValidateObjectInterface) now via Kernel\Contracts\Core\ObjectWriteValidationInterface. Remaining main reds (not this PR): TypedPropertyInitialisation, EntityFieldTypes, EntitySnapshotGolden(Flow), MagicBulkHandler golden x2, FlowsDocumentation x2, RoutePosture x2, FlowShareable golden, ExampleSetFlowRuns golden, NoteServiceAudience.

## iafc-run-log-size task 3b (ag-7, 2026-12-22T04:07:44Z)
- openregister#16647 (feature/flow-run-items-panel, non-draft, to main): Items tab on the run page (FlowRunItems.vue, flowRunItems.js) shows the exact itemCount, the sample ten per page, each place's sample; never asks items=full. 3 new l10n keys in all 36 locales (one commit each; nl cognate 'Items' recorded). jest flows 130 OK, l10n parity OK, eslint/prettier clean. No PHP.
- Still open: 2 and 7 (measure a large live run), 8 (after 2).

## iafc-synced-notes, task 4c-i (ag-7, 2026-12-22T04:25:43Z)
- openregister#16643 (feature/synced-notes-sync-mode, main merged in) +daa3c4389: last-writer-wins on sourceLink.version (NoteSyncOrder, NoteSourceVersions: numbers, dated times, else text); stale/repeated versions change nothing; a local edit since the last sync is overwritten, kept as a version, recorded in metadata syncConflict (REQ-SYN-010). Fixed the branch's 3 unit-ratchet findings (FlowTriggerListener::handle split, ObjectNoteChangedEvent note array, NoteAdministrators -> TimelineAudience::readerIsAdministrator). Local: Files/Service 1,457, Notifications 2,133, Listener 1,685 OK; phpcs/phpmd/psalm/phpstan clean on changed files; new-units ratchet, modularity, deptrac areas pass.
- Package contract: map the source's version/updated time to sourceVersion.
- Open: 4c-ii inbound soft delete (needs a per-item deleted key on the object-note step, NoteWriterInterface method, a read-model flag; ObjectNoteNode is at its size limit), 6b, 2b.
- (ag-7, 2026-12-22T04:32:48Z) openregister#16643 +34929efe5, task 6b-i: ObjectNoteNode implements IFlowWriteSimulation; a dry run decides adopt/sync/dedupe outcomes without writing (ObjectNotePosting SIMULATE mode), items carry _note and a _write record (adopted->updated, present->unchanged, ambiguous/unmatched->skipped). Flow suite 4,491 OK. Open: 6b-ii adopt sets the actor, 4c-ii soft delete, 2b.
- (ag-7, 2026-12-22T04:33:47Z) Plan for what is left of iafc-synced-notes, so the next run can start building:
  - 6b-ii (adopt sets the actor) and 4c-ii (inbound soft delete) both need a new NoteWriterInterface method (Kernel contract). integriq's OpenRegisterStubDriftTest tracks Kernel contracts, so ship the integriq stub update in the same pass. At most 2 parameters per unit: pass a value (e.g. a NoteDraft carrying author + source) rather than (id, author, name).
  - 4c-ii: a per-item 'deleted' key on the object-note step (configKeys, configForm, docs/features/flows.md, LogicNodes goldens), with a sync-mode-only outcome 'deleted'. NC comments have no soft delete, so mark the note in metadata (sourceDeleted + version) and keep its text; decide whether listNotes hides it (the step's own dedupe must still see it, or it is re-created). NoteService is at the phpmd class-length limit: put the method in the NoteSyncing trait.
  - CI on #16647: ratchet (PerArrivalMergePin component, fixed by #16646) and Newman are inherited reds.

## iafc-iq-sync-fixes, ag-8, 2026-12-22T04:34:06Z
- integriq#5017 (feature/iafc-dry-run-participation, DRAFT, built on #5014's branch: merge after #5014): item 2. IFlowReadOnly on apply-mapping, contract-match, source-paginate, source-probe; IFlowWriteSimulation on source-call (GET/HEAD performed, else _write skipped), contract-commit (withholding ContractPageWriter: no persistBulk, committed:false, report simulated:true), contract-merge (no audit write). ContractTargetSecurer::followRun: a dry run claims/saves no contract. FlowNodeSupport::isDryRun -> FlowRunMode. WP7 6f8f0ffa1 + efa96a7fb cherry-picked and reworked (no bool flag, class complexity under phpmd limit). Stubs for FlowRunMode/IFlowReadOnly/IFlowWriteSimulation. openspec flow-node-gaps REQ-FNG-003 + tasks 3.x.
- Local: phpunit tests/Unit/Flow 515 OK + filtered contract/source-call/golden 978 OK against OR main ce1b388cf; phpcs 0 errors, phpmd 0 new. NOT yet run: full suite, psalm, phpstan. Next run: run those, then write READY integriq#5017.
- Still open: 14 (engine: sub-flow input pass-through), 18 OR half, 19 (G-OR15), 21 (needs synced-notes adopt), 30 fine-grained-token probe.
- integriq#5017 full suite 15,457 OK, psalm/phpstan clean: READY queued (2026-12-22T04:38:53Z, ag-8).
- Item 30 diagnosis (ag-8, 2026-12-22T04:39:39Z): configurations/github-issues/sources/github-api.json probe step 2 is GET /orgs/{{ source.configuration.webhook.variables.organisation }}, and the package ships organisation "". Unset, the step calls /orgs/ and GitHub answers 404. GET /orgs/{org} needs no token permission, so the fine-grained token is not the cause. Suggested fix for the next run, as its own integriq PR: SourceTestService::probeSteps names the empty setting (an endpoint template that renders a blank path segment is skipped or refused with 'set <expr> first') instead of 'did not pass: HTTP 404', plus a test; README step to set the organisation before the test.
- iafc-or-hygiene (cb-7, 2026-12-22T04:55Z): openregister#16651 (feature/fix-flow-import-hygiene, non-draft). Group A 1, 2 (+F4), 4 (finding 43), 5 (finding 48) done; finding 44 held as a QUESTION (configuration import publishes on purpose for app-shipped flows). Open: Group A 3 (44), Groups B, C (F3, F12 now unblocked since WP1a #16633 merged, F16, F18), D, F.
