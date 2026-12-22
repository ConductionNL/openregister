# Lane iafc-wp1a-sync-run: finish WP1a (flow dry run, sync writes), 21 Dec 2026

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it. **This is the critical path of the Jira/GitHub sync.**

openregister branch `feat/flow-engine-sync-readiness-run`, head `c739509bc67`, with main merged in (WP1b's #16587 included). No PR yet. Openspec change `openspec/changes/flow-engine-sync-readiness/`, which holds the WP1a tasks and specs REQ-FESR-001..004, 010..013, 020 and 030.

## State (cb-7, 22 Dec 01:47Z): draft PR openregister#16633 is open
Branch `feat/flow-engine-sync-readiness-run`, main merged in. Done and pushed: steps 1 to 5 above; sub-flow dry run (d3e17f0c274) and identity-key skip (12153fe4c9f) brought in with tests; bothAre() explicit; compare reads only schema-declared fields (absent = null; REQ-FESR-014); keep never re-sends readOnly (015); `_write.changed` (016); a refused write in a sync step is a failed item (017); `keep: {unmapped: true}` (018); F10 test/dry run runs the draft (005); F11 `report.performed: false`; F13 inherited `_write` not re-counted; F14 `parentRunUuid` and child outcomes rolled into the sub-flow step's report (021); an empty value compares as the schema default (cb-7 2nd pass, 01:51Z). Static stages clean on every changed lib file; Flow + Db + Controller phpunit green except the inherited reds listed in the PR body.
**Still open, next worker:**
- DONE (2026-12-22T03:40Z, cc-7, a2e740fab..2aa8ea384): `inputs` on object-write (REQ-FESR-019) via `LifecycleTransientInputs` held per uuid around the update and merged/stripped by `LifecycleActionListener`; no interface signature changed. Still to check in a real Nextcloud: the container shares one LifecycleTransientInputs between the node and the listener. Original note:
- **`inputs` on object-write (the Jira blocker).** OR has no transient-value path today: `LifecycleOffEdgeMove::moveOffTheEdges(objectId, toState, app, reason)` saves the object's data with the new state, and dossiq `CaseMoveStamp::inputOf()` reads `$case['resultType']` from the data being saved. So the inputs must ride on that save (and on a create under `keepingStates`) without being stored. Read `TransitionEngine` (how an on-edge move merges accepted `inputs` via `TransitionInputPaths::merge`) and decide where OR strips undeclared keys before the updating event. `LifecycleOffEdgeMoveInterface` is a kernel contract: add a new method rather than change the signature.
- G-OR15 on the app `saveObject` contract path ("not found in the object index"). cc-7 22 Dec: that text is `MagicMapper::findAcross` (line ~6121, `Object with identifier '<x>' not found in the object index`), a find without register/schema answered by the object index with includeDeleted false. So the failing call is a cross-table find of the re-created uuid, probably a refetch after the tombstone reuse or a lookup before it; `ObjectIndexMapper::record()` on the update path does clear `deleted_at`. Needs a live repro (integriq contract save of a uuid whose row is soft-deleted). That text is not in openregister's lib (grep finds only ObjectIndex* classes), so reproduce it from integriq's contract save path first. `MagicMapper::overTombstone()` skips reuse for `failIfExists` writes and `liveRowOnlyWrites`, so check whether the contract path takes one of those.
- DONE (2026-12-22T02:40:51Z, cb-7, 7139129fc): a simulated create/update is validated like the real save (`ObjectWriteSimulatedValidation`, REQ-FESR-022, hard validation only). Start-state rules DONE (2026-12-22T03:42Z, cc-7, 21714bc1e: static initial + createStates, not under import, dynamic initial left to the real write). Draft excusal DONE (2026-12-22T03:45Z, cc-7, ba0e15b86; NotSuppliedHandler records not mirrored). Still open in this item: and check in a real Nextcloud that DI autowires `ObjectWritePlatform::$validator` without a cycle.
- Then mark the PR ready (queue line READY) and append to iafc/RESULTS.md.

## Built
- **G-OR1, dry run that reads and simulates:**
  - The marker `IFlowReadOnly` (ObjectReadNode declares it) and the hook `IFlowWriteSimulation::simulate(FlowNodeCall): array`, generic for writer nodes in any app.
  - `PreviewStepDispatcher` performs side-effect-free and read-only nodes through the run's dispatcher, and simulates writers through `FlowWriteSimulator`. If simulate() throws, the step falls back to a description with `notSimulated`.
  - A stored dry run is `POST /api/flow-runs/test` with `dryRun: true`, which sets `context.mode = dry-run`.
  - The dry-run flag is read only through `FlowRunMode::isDryRun()`. The old key `dryRun: true` counts as the same flag.
- **G-OR2:** `keep` on object-write (fields, propertiesByName, tagPrefixes), applied on update only. It protects a frozen `identifier`.
- **G-OR3:** `compare: semantic`, so an unchanged object is not written. `itemOutcomes: true` puts `_write` on each item. The step report carries `outcomes {created, updated, unchanged, kept, deleted, skipped, failed}`. `keep`, `compare` and `lifecycle` are refused in bulk mode and on a delete.
- **G-OR4:** `lifecycle: import`. A create runs inside `keepingStates`, and an update's state move goes through `moveOffTheEdges`. It fails loudly if either service is missing.
- **G-OR15:** a create over a soft-deleted row reuses the uuid and clears the leftover columns (`MagicTombstoneReuse`).
- **Run summary:** `FlowRun::jsonSerialize` adds `mode` and `summary`. The listing leaves both out.
- **Tests:**
  - New: ObjectWriteKeepTest, ObjectWriteCompareTest, ObjectWriteNodeSyncTest, PreviewStepDispatcherSyncTest, FlowWriteOutcomesTest and MagicTombstoneReuseTest.
  - Goldens updated.

## Verified
- Targeted phpunit: 3,776 tests OK.
- Before the ratchet refactor:
  - Flow, Db and Controller: 25,925 tests, 2 inherited errors.
  - lint, migration-version, phpcs and phpstan: 0.
- After the refactor, unit_ratchet, modularity and deptrac checks pass. phpcs, phpstan, psalm and phpmd have not run since.

## What remains
1. Merge origin/main.
2. Bring in the sub-flow dry run from openregister branch `wp7/integration-or`, commit `d3e17f0c274`: "a dry run runs a sub-flow step, whose child inherits the dry-run mode". Cherry-pick it or re-implement it, with a test and a REQ in flow-sync-dry-run.
3. Run the static stages on the head. Watch `ObjectWriteCompare::bothAre()`, which calls `$this->{$test}()` dynamically; if phpstan or psalm complain, make the calls explicit.
4. Run `phpunit --no-coverage tests/Unit/Service/Flow tests/Unit/Db tests/Unit/Controller` with `XDEBUG_MODE=off`. Without that, the 50k-config grid in ObjectWriteConfigGoldenTest hangs.
5. Open the PR against main. The body holds:
   - the gap ids above;
   - the behaviour notes:
     - `_write` appears only with `itemOutcomes`;
     - a failed delete counts as failed, and an unmatched delete with `onNoMatch: skip` counts as skipped;
     - a re-created tombstone is announced as an update;
   - the inherited reds.
6. Optional: the 9 remaining `--new-units` findings (parameter counts, McCabe 6-7).

## Also from the local integration (WP7), in this PR or a follow-up PR on main
- **F10:** with a published version, a test run (and a dry run) judges and runs the published graph, not the draft the author is editing. It must run the draft.
- **F11:** a dry run records skipped (preview pass-through) steps as 'completed' with no mark. Store the preview's `performed: false` and show it.
- **F13:** the summary counts an inherited `_write` again on later steps (comments-call showed the case's created/updated). Count only the `_write` a step itself produced.
- **F14:** sub-flow child runs have no `parentRunUuid`, so a run cannot be traced to its children and summaries don't roll up. Add the link, and roll the children's outcomes into the parent summary.

- **`compare: semantic` must treat absent and null as equal** (finding from the Tempo dry run). 413 of 873 "updates" differed only by `allocationKey: null` against an absent field, where the reference called them unchanged. Add a test.
- **A would-update's `_write` names the fields that changed** (`changed: [...]`, capped), so a dry run can be checked without diffing by hand.

- **G-OR15 on the contract path:** a create over a soft-deleted row failed on integriq's contract save path ("not found in the object index"), so the tombstone reuse does not cover every save path. Make it cover the path `ObjectService`/`saveObject` uses from apps, and test it from an app-style call.

- **A write simulation must validate like the real write** (schema formats such as `user`, lifecycle rules such as "a new object starts in open"). The CRM dry run reported would-create for writes the real run then refused. Run the same validation in `simulate()`, and report a refused write as `failed` with its reason.

- **`compare: semantic` with `replace: true` must not report fields the source never sends as removed.** It should compare after filling in schema defaults and ignoring server-derived fields; otherwise every replace write to a schema with defaults is "updated" on every run and never converges. Also consider a schema-level way for an app to mark fields it owns, so a sync's `keep` is the default rather than something every package must remember.

- **The real cause of the perpetual "updated" (Tempo idempotence run):** `ObjectWriteCompare::change()` compared the payload's `uuid`, which the timeEntry schema doesn't hold, so it was null in the store on every run. WP7's fix on `wp7/integration-or` (`12153fe4c9f`): the compare skips the identity keys the write matched on (uuid, id, @self). Bring it in with a unit test; WP7 could not run `ObjectWriteCompareTest`. Check every other non-schema key the same way.
- **`keep: {unmapped: true}`:** with `replace: true`, clear only the fields the mapping owns and keep everything else. Today keep takes explicit names only, so dossiq's case-write needed 230 of 246 property names, which go stale when dossiq adds a property. With this option the packages' long keep lists can go.

## Found by the real Jira run (22 Dec, coordinator decision; it blocks the Jira backfill at issue 188 of 445)
- **Transition inputs on an import.** dossiq refuses to close a case without a result ("Pick a result before closing this case"): `CaseMoveStamp` reads a TRANSIENT input `resultType` on a closing move. The package sends it, but object-write/saveObject drops it as an undeclared property before the lifecycle action runs. **Decision:** object-write gets an `inputs` config (a mapping like the payload) whose values are passed to the app's lifecycle or move action as transient inputs. They are never stored and never compared. This applies to `lifecycle: import` too. Do NOT add a "skip the guard on import" option: app business rules stay in force. Test with an app-style lifecycle action that requires an input on a final move. Coordinate with dossiq if its import path reads inputs differently: a small dossiq PR is fine.
- **Compare only schema-declared fields** (generalises the uuid/id/@self fix). A key the schema doesn't declare can never be "changed".
- **`keep` never re-sends readOnly properties.** dossiq derives isFinalStatus, portalTranslations, statusPublicLabel and statusRole from the status; keeping their stored values made the write fail with "Cannot modify readOnly properties". keep should skip readOnly fields by itself (except an explicitly frozen field such as `identifier`), or a readOnly field holding its stored value should count as no change.
- **One refused write must be a failed ITEM, not a failed backfill** (`_write.outcome = failed` plus the reason, the run continues), unless the flow opts into fail-fast. Today one refused case stops the whole Jira backfill; 257 issues would otherwise have gone through. iafc-synced-notes does the same for notes; share the mechanism.

## Traps
- Don't run php-cs-fixer on existing files.
- **Goldens:**
  - `OBJECT_WRITE_GOLDEN_RECORD=1` re-records the ObjectWrite goldens.
  - `OR_GOLDEN_RECORD=1` records NodeSurfaceSnapshot goldens only when the file is missing.
- **New lib files:**
  - list each in `sigrid.components.yaml`;
  - run `python3 tools/sig/deptrac_areas.py`.
