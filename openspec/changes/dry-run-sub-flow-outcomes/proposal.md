# Proposal: a dry run's summary counts what its sub-flows would write

## Why
A poll that hands each record to a waited sub-flow reported zero outcomes at the parent in a dry
run, while every child run recorded its creates and updates. The sub-flow step adds its
children's outcomes to its step report, and the dry-run simulator then put a recount of the
step's own output items over them. For a sub-flow step with `keepItems` that recount is always
zero. Inside a repeat step it was worse: every pass calls the body's sub-flow step anew, and each
pass put its own children's total over the earlier passes'.

This matters now because a backfill reads its source one page at a time, as the body of a repeat
step, so that a run holds one page instead of every record. A dry run of that backfill must still
show what the whole backfill would do, at the parent.

## What changes
- A sub-flow step adds each finished child's outcomes to what its step report already holds, so
  the children of every pass of a repeat step add up.
- The dry-run simulator keeps the outcomes a step reported itself, and counts the write records
  of the step's own items only for a step that reported none.
- `FlowStepReport::value()` answers a detail recorded for the current step.

## Impact
Generic; no provider is named. A real run already counted the children's outcomes, and still
does. A writer that does not report outcomes itself is counted as before.
