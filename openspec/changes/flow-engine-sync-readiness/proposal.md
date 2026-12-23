# Flow engine sync readiness

Companion change of integriq's `integrations-as-flow-configuration` (work package WP1). Syncs move from
integriq's background jobs to OpenRegister flows, and every run must be an inspectable flow run that can be
held against the old sync log. The engine could not yet run or measure a sync. This change closes that.

The change is built by two packages that land in separate pull requests. Each adds its own spec files and its
own section below, so neither edits the other's.

## WP1a: run and measure a sync (G-OR1, G-OR2, G-OR3, G-OR4, G-OR15, summary)

### Why

- A dry run only performed `IFlowSideEffectFree` steps, so a sync's source read never happened and every
  count was empty (design D8.1).
- object-write had no "keep": `immutable` and `readOnly` refuse the whole write instead of holding the stored
  value, so a frozen field (a dossiq case `identifier`, a publication state) could not be protected on update.
  It reported no outcome per item, and only the bulk path told created, updated and unchanged apart (D8.3).
- A sync mirrors history that already happened elsewhere, so it must write a lifecycle state without the
  transition check; integriq did this with a retry around a refused save.
- A soft-deleted object kept its uuid, so a sync whose uuid is a function of the source id re-created the
  deleted row with the deleted object's other fields (openregister#2459, D8.7).
- A run had no summary counts to compare with a sync log (D8.10).

### What changes

- `IFlowReadOnly`: a node that reads but never writes. A dry run performs it. `object-read` declares it.
- `IFlowWriteSimulation`: a writer the dry run simulates. object-write implements it: it reads the stored
  object it would match and decides the outcome, and writes nothing.
- A test run (`POST /api/flow-runs/test`) with `dryRun: true` is stored as a normal run with
  `context.mode = dry-run`, dispatched through `PreviewStepDispatcher` around the run's own guarded
  dispatcher. A dry run leaves the flow's state (cursors, slots) as it found it.
- object-write options: `keep {fields, propertiesByName {path, names}, tagPrefixes}`, `compare: semantic`,
  `lifecycle: import` and `itemOutcomes: true`. The step report gains `outcomes {created, updated,
  unchanged, kept, deleted, skipped, failed}`.
- `FlowRun` serialises `mode` and `summary` (the step outcomes summed, in total and per step).
- A create over a soft-deleted row clears the deleted object's leftover property columns and its deletion
  marker.

### Impact

No new route and no schema change. `POST /api/flow-runs/test` accepts `dryRun`. object-write accepts four new
keys; a step without them behaves as before (no `_write` on items unless `itemOutcomes` is set). `keep`,
`compare` and `lifecycle` are refused in bulk mode and on a delete. integriq's `KeptFields` and `PayloadDiff`
fixtures are ported as the tests of `ObjectWriteKeep` and `ObjectWriteCompare`.

## WP1b: nodes and triggers (G-OR5 to G-OR10, G-OR13, G-OR14)

Added by the WP1b pull request.
