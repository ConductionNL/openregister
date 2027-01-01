# Tasks: flow-engine-sync-readiness

## WP1a: run and measure a sync

- [x] 1.1 `IFlowReadOnly` marker; `PreviewStepDispatcher` performs read-only steps (through the run's own dispatcher when there is one) and simulates `IFlowWriteSimulation` writers; `object-read` is read-only (REQ-FESR-001, REQ-FESR-002)
- [x] 1.2 Stored dry run: `dryRun` on the test-run endpoint, `context.mode = dry-run`, flow state not persisted (REQ-FESR-003)
- [x] 1.3 object-write `keep` (`ObjectWriteKeep`, KeptFields fixtures) (REQ-FESR-010)
- [x] 1.4 object-write `compare: semantic` (`ObjectWriteCompare`, PayloadDiff fixtures); an unchanged object is not written (REQ-FESR-011)
- [x] 1.5 Per-item `_write` under `itemOutcomes`, step report `outcomes` (REQ-FESR-012)
- [x] 1.6 object-write `lifecycle: import` through the historic-import scope and the off-edge move (REQ-FESR-013)
- [x] 1.7 `FlowRun.summary` and `mode` (REQ-FESR-020)
- [x] 1.7a One dry-run flag on every node call context, `FlowRunMode::isDryRun()` (REQ-FESR-004)
- [x] 1.8 A create over a soft-deleted row writes only the new object (REQ-FESR-030)
- [x] 1.9 PHPUnit: ObjectWriteKeepTest, ObjectWriteCompareTest, ObjectWriteNodeSyncTest (with an engine-level read then write dry run), PreviewStepDispatcherSyncTest, FlowWriteOutcomesTest, MagicTombstoneReuseTest
- [x] 1.10 Live check on a scratch stack: a dry run of a synthetic read then upsert flow, then the real run twice (second run all unchanged), then delete one object and run again (re-created, no leftover fields)
      Done 2026-12-26 on the sandbox stack (Nextcloud 35, SQLite): the dry run reported 3 created and wrote nothing; the first real run created 3, the second reported 3 unchanged; after one object got an extra field and was deleted, the next run re-created it under a new UUID without that field (1 created, 2 unchanged). The check first found that every flow run failed on SQLite (`FlowRunMapper::lockByUuid()` asked for FOR UPDATE); fixed in the same branch.
- [x] 1.11 A dry run's simulated create or update is validated like the real save (hard validation only, payload merged over the match unless replace); a refused write is a `failed` item with its reason (REQ-FESR-022, `ObjectWriteSimulatedValidation`)
- [x] 1.11a A simulated create is refused in a state a new object may not start in (static `initial` and `createStates`; not under `lifecycle: import`; a dynamic initial is left to the real write) (REQ-FESR-022)
- [x] 1.11b A simulated draft write is validated whatever the hard-validation flag, with `required` excused, as the real save does (REQ-FESR-022)
- [x] 1.12 object-write `inputs`: transient transition inputs held per object while an update is written, merged into the payload the lifecycle actions read and stripped before the save (REQ-FESR-019, `LifecycleTransientInputs`)
- [x] 1.13 object-write declares its `inputs` config key, so a step with transition inputs passes the publish preflight (REQ-FESR-019); every `ObjectWriteSync` key is in the node's vocabulary
- [x] 1.14 A field `keep.fields` names is written back at its stored value, readOnly or not, so a frozen generated identifier survives a replace write; only `keep.unmapped` leaves readOnly fields out (REQ-FESR-015, REQ-FESR-018)
- [x] 1.15 `compare: semantic` converges on what a mapping sends: date-times compare at the stored value's precision in UTC, and a JSON string equals the list or object it encodes for an array or object property (REQ-FESR-011)

## WP1b: nodes and triggers

Added by the WP1b pull request.

- [x] 2.1 A restricted note's text stays out of the `object.noteAdded` run context: an internal note or one limited to `audienceGroups` starts the flow with `noteId`, author and `visibility` only (G-OR9, #17809)
