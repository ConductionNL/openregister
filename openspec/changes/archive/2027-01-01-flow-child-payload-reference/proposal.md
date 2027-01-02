# A waited child that does not read payload gets a reference

## Why

A waited sub-flow step without `fanOut` copies the parent run's whole context into its child, `payload` included. The child is seeded from the step's items, so the copied `payload` is stored a second time in the child's run record. The archived change `flow-run-log-size` measured it (task 7): a child of a 200-row parent stored 187,630 bytes of copied payload in its `context`, next to its own 200 items.

Ruben decided on 26 Dec 2026 (ConductionNL/hydra#862, option (b)) that such a child gets a reference to its parent run instead, unless its flow reads `payload`.

## What changes

- A waited sub-flow step without `fanOut` drops `payload` from the child's starting context when the child flow never mentions `payload`, and writes `parentRunUuid` (the parent run's uuid) in its place.
- A child flow whose trigger, step configuration or expressions mention `payload` still gets the parent's payload whole.
- A fanned-out step and a fire-and-forget step are unchanged: a fanned-out child gets its one record as `payload`, and a queued child without a subject is seeded from `payload`.

The check is broad on purpose: any mention of the word `payload` in the child flow's document counts as a read, so a child that might need it keeps it.

## Impact

- `lib/Service/Flow/Nodes/SubFlowChildRuns.php` (child context), new `lib/Service/Flow/Nodes/SubFlowPayloadUse.php` (the check).
- No schema or API change. The child run's `parent_run_uuid` column was already set; the context key makes the reference visible in the stored context too.
