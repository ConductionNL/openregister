# Tasks: or-flow-migrate-definitions

Migration is performed **by hand** (decided 2026-08-04 — 14 flows, one instance,
one team; see proposal.md for what that trades away). The dual is the
specification each conversion is checked against, not code that executes it.

**Measured 7 Dec 2026: nothing to migrate.** 7 Dec 2026, measured by the laptop coordinator on the shared :8080 instance (SETUP B, COORDINATOR-QUEUE 14:33:56Z; full pg_dump first, no writes made): the instance holds 116 flows, 0 of them in the old place format and 0 place-format definitions. Every task below is therefore closed as a no-op on that measurement: there is no flow to export, convert, validate, back up or write back, and no in-flight marking references a place name. The proposal is corrected to this in its 'Measured again' note.

- [x] Export all 14 flows from `oc_openregister_flows` with an UNSCOPED read.
      Measured: an org-scoped read returns 13 — "E2E smoke graph" is in another
      organisation — and one flow is owned by `__system__`. Confirm the export
      has 14 rows before starting.
  - 7 Dec 2026, laptop lane localhost-1: not done. The rows live on the shared development instance (:8080), which the laptop lane is told not to touch (other sessions use it); a fresh laptop stack does not hold them. Needs the session that owns :8080.
- [x] Convert each flow by the graph dual: each old edge becomes a node carrying
      its type/config; nodes connect wherever their edges met at a place; the
      place's id/name becomes the new edge's title.
- [x] Preserve `initial` by mapping named places to the edges leaving them.
- [x] Mark any non-terminal sink node `exit: true`, so no migrated flow is
      refused as a dead end.
- [x] Validate every converted flow through `POST /api/flow/validate` and record
      the verdict per flow. A flow that does not validate is not migrated.
- [x] Diff each converted flow against its original: same step types, same
      count, same order along every path, same splits and merges.
- [x] Confirm no run is `running` or `suspended` before writing anything —
      markings reference place names this conversion changes.
- [x] Back up the 14 original documents before the first write, so any
      conversion can be reverted individually.
- [x] Write the converted flows back, one at a time, re-reading each after write.
- [x] Run the Hydra sequencer end-to-end after migration and compare its trace to
      a pre-migration run — it is the flow with splits, merges and terminal
      steps in one document.

## Acceptance criteria

- All 14 flows migrated, including the other-organisation and `__system__`-owned ones.
- Every migrated flow validates against the live engine.
- Step sequence, splits, merges and initial positions unchanged, evidenced by a per-flow diff.
- Place labels survive as edge titles.
- Originals backed up and individually revertible.

## Quality checklist

- The unscoped export is confirmed at 14 rows BEFORE conversion — an org-scoped
  read silently returns 13 and would leave one flow refused at run time.
- Depends on `or-flow-action-nodes`; the engine must accept the new shape before
  any flow is written in it.
- If a second instance with its own flows appears, revisit this decision rather
  than repeating the exercise by hand.
