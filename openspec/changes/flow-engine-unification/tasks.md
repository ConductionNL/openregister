# Tasks — flow-engine-unification

## Phase 1 — Native flow storage (OpenRegister)
- [x] 1.1 Migration: `oc_openregister_flows` (uuid, name, description, app, enabled, trigger, trigger_register, trigger_schema, cron, execution_mode, nodes, edges, limits, retention_days, owner, organisation, notes, created, updated) + indexes on (app), (trigger, enabled), (organisation), (uuid). (verified: lib/Migration/Version1Date20260803000000.php, tests/Unit/Migration/Version1Date20260803000000Test.php)
- [x] 1.2 Migration: `oc_openregister_flow_run_steps` (run_uuid, flow_id, node_id, node_type, sequence, status, started, finished, duration_ms, output, error) + indexes on (run_uuid, sequence), (node_type, status), (flow_id). (verified: lib/Migration/Version1Date20260803000100.php creates it as `openregister_flow_steps`, tests/Unit/Migration/Version1Date20260803000100Test.php)
- [x] 1.3 `lib/Db/Flow.php` + `lib/Db/FlowMapper.php` — organisation-scoped queries, `app` filter, `findByTrigger`. (verified: lib/Db/FlowMapper.php, tests/Unit/Db/FlowMapperApplicationSlugTest.php)
- [x] 1.4 `lib/Db/FlowRunStep.php` + `lib/Db/FlowRunStepMapper.php` — `findByRun`, `findByNodeType`, `deleteOlderThan`. (verified: lib/Db/FlowRunStepMapper.php, tests/Unit/Db/FlowRunStepMapperSequenceTest.php)
- [x] 1.5 `lib/Service/Flow/FlowService.php` — the surface apps consume (find/findAll/save/delete/run), owner + organisation stamping, ownerless-flow dispatch refusal. (verified: lib/Service/Flow/FlowService.php, tests/Unit/Service/Flow/FlowOwnershipRequiredTest.php)
- [x] 1.6 `FlowController` CRUD + `/api/flows/{id}/run`; per-flow guard on run/update/delete (do not repeat the `retry()` IDOR, or#2290). (verified: lib/Controller/FlowController.php, tests/Unit/Controller/FlowControllerTest.php)
- [x] 1.7 Point `OpenRegisterFlowResolver` at `FlowMapper`; delete `IFlowResolver`, `FlowResolverRegistry`, `RegisterFlowResolversEvent`. (verified: lib/Service/Flow/FlowLocator.php, tests/Unit/Service/Flow/FlowLocatorTest.php)
- [x] 1.8 Enforce namespaced node ids end to end: an unresolvable node type fails its step visibly instead of being skipped. (verified: lib/Service/Flow/FlowNodeRegistry.php, tests/Unit/Service/Flow/FlowUnresolvableNodeTypeTest.php)

## Phase 2 — Execution history + retention
- [x] 2.1 `FlowEngine`/`FlowRunService` write a step row per node execution (output, error, timing, sequence); appended, not replaced, across a resume. (verified: lib/Service/Flow/FlowStepHistory.php, tests/Unit/Service/Flow/FlowStepHistoryTest.php)
- [x] 2.2 `flow_run_retention_days` admin app setting, default 31; `retention_days` per-flow override honoured shorter **and** longer. (verified: lib/Service/Settings/ConfigurationSettingsHandler.php, tests/Unit/BackgroundJob/FlowRunRetentionJobTest.php)
- [x] 2.3 `FlowRunRetentionJob` daily `TimedJob` sweeping runs + their step rows (model on `ExecutionHistoryCleanupJob`). (verified: lib/BackgroundJob/FlowRunRetentionJob.php, tests/Unit/BackgroundJob/FlowRunRetentionJobTest.php)
- [x] 2.4 Admin settings UI section for flow log retention (admin only — not personal settings). (verified: src/views/settings/sections/FlowConfiguration.vue, src/views/settings/sections/FlowConfiguration.spec.js)

## Phase 3 — Remove the old engines
- [x] 3.1 Delete `FlowActionService`, `FlowActionListener`, `EventCatalogListener`'s dispatch into it, `WorkflowEngine/RunFlowOperation`.
  `FlowActionService`, `FlowActionListener` and `EventCatalogListener` are gone from `lib/`. `WorkflowEngine/RunFlowOperation` remains: it now resolves a native flow by name and queues its run (`RunFlowOperationFlows`), so deleting it removes the Nextcloud Flow operation administrators can select; that is a product decision, not a cleanup.
  DECISION (or-10, 5 Dec 2026): `RunFlowOperation` stays. It no longer belongs to an old engine: it resolves a native flow and queues it on the one engine, and it is the only way a Nextcloud Flow rule can start an OpenRegister flow. Removing it would take that surface away without replacing it.
- [x] 3.2 Delete `CnEditFlowsModal` + its OpenBuild wiring; ensure `CnFlowCanvas`/`CnFlowCanvasModal` on `codeberg/feat/vue-3` are not merged to `beta`. (verified 5 Dec 2026: none of `CnEditFlowsModal`, `CnFlowCanvas`, `CnFlowCanvasModal` exists on nextcloud-vue `development` or `beta`; `docs/components/cn-flow-edit-modal.md` records them as removed and superseded by `CnFlowEditModal`.)
- [x] 3.3 Delete hermiq `Service/Graph/GraphExecutor`, `Controller/GraphController`, `Flow/HermiqFlowResolver` + listener, `AgentFlow`/`AgentFlowRun` schemas. Keep `HermiqAgentNode`, `HermiqWorkloadNode`, `HermiqFlowNodeListener`. (verified in hermiq development: no GraphExecutor, GraphController or HermiqFlowResolver under lib/; the AgentFlow/AgentFlowRun schemas left the descriptor in register v0.30.0 and `lib/Repair/PruneRetiredAgentFlowSchemas.php` removes the leftovers; the three kept classes remain in `lib/Flow/`)
- [x] 3.4 Port GraphExecutor's advances into the engine as ENGINE-WIDE but OPTIONAL behaviour (admin default + nullable per-flow override, mirroring retention):
  - [x] 3.4a Per-hop audit trail for every node type. `flow_audit_enabled` default **off** (write volume; step rows already carry operational history). `FlowHopAudit`, fed the step row from `FlowStepHistory::record()` and `FlowRunCommit::commitFiring()`.
  - [x] 3.4b `RegisterFlowOversightEvent` + `IFlowOversightCheck`: apps contribute checks the way they contribute nodes. The engine hardcodes none. (verified: lib/Service/Flow/FlowOversightRegistry.php, tests/Unit/Service/Flow/FlowOversightRegistryTest.php)
  - [x] 3.4c Oversight gate consulted before each hop. `flow_oversight_enabled` default **on** (a safety rail that defaults off protects only the flows someone configured). A veto STOPS the run with its reason; a check that throws refuses rather than failing open. (verified: lib/Service/Flow/FlowEngine.php, tests/Unit/Service/Flow/FlowEngineOversightTest.php)
  - [x] 3.4d hermiq's kill-switch and budget become registered checks, not engine branches. (hermiq: `lib/Flow/OrganisationKillSwitchCheck.php` and `lib/Flow/OrganisationBudgetCheck.php`, registered by `lib/Listener/FlowOversightRegistrationListener.php`; tests `tests/Unit/Flow/OrganisationBudgetCheckTest.php`, hermiq#1777)
  - [x] 3.4e State-delta trace onto the step row's `output`.
- [x] 3.5 Retire the `visual-flow-builder` change and `flow_register.json` + `ImportFlowRegister`.
  The `visual-flow-builder` change is retired: moved to `openspec/changes/archive/2026-12-05-visual-flow-builder/` as superseded, without syncing its delta specs (they describe the removed `CnFlowCanvas` editor and the action-list dialect).
  DECISION (or-10, 5 Dec 2026): `flow_register.json` and `ImportFlowRegister` stay. `MigrateRegisterFlowsToTable` copies flows that people authored in the `flows` register into the table and leaves the register rows in place on purpose, and six api-direct e2e suites still look the register up by slug. Deleting the descriptor would make that migration source vanish on a fresh install of an old export. The table is the one store the engine reads; the register is a migration source only.

## Phase 4 — `x-openregister-flows` redefinition
- [x] 4.1 Import path: a schema's `x-openregister-flows` seeds engine flows into `oc_openregister_flows` on register import, scoped to declaring app + schema. (verified: lib/Listener/SchemaFlowImportListener.php, tests/Unit/Listener/SchemaFlowImportListenerTest.php)
- [x] 4.2 Amend ADR-031: add `x-openregister-flows` to the extension table; record the action-list dialect as removed. (verified 5 Dec 2026 in hydra main `openspec/architecture/adr-031-schema-declarative-business-logic.md`: `x-openregister-flows` row in the extension table and the section "`x-openregister-flows` declares ENGINE flows (amended 2026-08-03)" recording the action-list dialect as removed.)

## Phase 5 — Shared UI (`@conduction/nextcloud-vue`, branch `beta`)
- [x] 5.1 `useFlowStore` (from hermiq `graphEditor.js`), talking to `/api/flows`. (verified 5 Dec 2026 in nextcloud-vue development: `src/composables/useFlowStore.js`, exported from `src/index.js`.)
- [x] 5.2 `CnFlowDetail` + `CnFlowSidebar` (from `GraphBuilder.vue`/`GraphSidebar.vue`) on `CnGraphCanvas`; config panes keyed by catalogue id. (verified 5 Dec 2026 in nextcloud-vue development: `src/components/CnFlowDetail/CnFlowDetail.vue` + `CnFlowSidebar.vue` on `CnGraphCanvas`; tests `CnFlowDetail*.spec.js`, `CnFlowSidebar*.spec.js`.)
- [x] 5.3 `CnFlowIndexPage` — index over `/api/flows` with an `app` prop. (verified 5 Dec 2026 in nextcloud-vue development: `src/components/CnFlowDetail/CnFlowIndexPage.vue`.)
- [x] 5.4 `CnFlowEditModal` — `NcDialog size="full"` wrapping the same `CnFlowDetail` internals. (verified 5 Dec 2026 in nextcloud-vue development: `src/dialogs/CnFlowEditModal.vue`.)
- [x] 5.5 Run/trace panel reads step rows, so a past run is inspectable per node. (verified 5 Dec 2026 in nextcloud-vue development: `src/components/CnFlowDetail/CnRunDetailSidebar.vue` lists the run's step rows from `useFlowStore().steps`; `CnFlowStepLog.vue`.)

## Phase 6 — Consumers
- [x] 6.1 OpenRegister: `/flows` + `/flows/:id` pages, menu entry, no app filter. (verified: `src/manifest.json` page `flows` is an index over the named source `flows` with no app filter and an `app` column, page `flowDetail` at `/flows/:id` is the shared `flow` page type, menu entry `Flows`)
- [x] 6.2 OpenConnector: `/flows` + `/flows/:id` pages, menu entry, `app=openconnector`. Live-verified 2026-08-16: list + detail (shared CnFlowDetail canvas), real run against openwoo.zaaksysteme.net, hard-reload survives the router-history-mode conversion. Left the pre-existing openconnector-native `flow`/`steps[]` backend running unmigrated — see openconnector#1255.
- [x] 6.3 hermiq: `/graphs` → `/flows` on the shared components, `app=hermiq`, old route kept as alias. (Already on hermiq development, hermiq lane HANDBACK 5 Dec 08:57Z: FlowIndex `/flows` over the named source flows with app=hermiq, FlowDetail `/flows/:id` on the shared flow page type, `/graphs` and `/graphs/:id` alias pages onto the same types, menu Flows. No hermiq change needed.)
- [x] 6.4 OpenBuild: "Edit flows…" opens `CnFlowEditModal`. Live-verified 2026-08-16: button gated on an app selection, modal opens the shared canvas scoped to the selected app.

## Phase 7 — Verification
- [ ] 7.1 `composer check:strict` green in openregister and hermiq.
- [ ] 7.2 Hydra gates green (spec-coverage, route-auth, no-admin-idor, modal-isolation, redundant-controller).
- [ ] 7.3 Live UI verification per surface in a fresh browser context — API-green is not UI-green. (live pass, decision 139)
- [ ] 7.4 Positive control on the node-dispatch fix: a flow authored from the palette must change observable state, proving the run is not a no-op.
