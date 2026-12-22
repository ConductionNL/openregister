# A run's end names its failed writes

## Why

The Jira sync package (integriq, `integrations-as-flow-configuration` lane iafc-iq-sync-fixes item 18) advances an incremental cursor when a flow run ends `completed`. A run completes even when some of its object-write items failed: the step reports them as `failed` and carries on. In the real Jira run every item was left out and the run still completed, so the cursor moved past issues that were never written, and the next poll would have skipped them for good.

integriq already holds the cursor for items its own contract step leaves out. It cannot see failed object writes: the terminal event carries only the run's uuid and status.

## What changes

- `FlowRun::failedWrites()` counts the failed item writes in the run's write summary, over every write step (a waited sub-flow's writes are in its report).
- `FlowRunTerminalEvent::getFailedWrites()` carries that count; `withFailedWrites()` sets it.
- The Kernel contract `RecordEventsInterface::flowRunTerminal()` takes a new Kernel value `FlowRunEnding` (uuid, status, failed writes), built by `FlowRunMapper::update()`, the one choke point every terminal write passes.

## Impact

- `lib/Kernel/Contracts/FlowRunEnding.php` (new, exposed Kernel contract; modularity baseline regenerated), `lib/Db/FlowRun.php`, `lib/Db/FlowRunMapper.php`, `lib/Event/FlowRunTerminalEvent.php`, `lib/Kernel/Contracts/EntityEvents/RecordEventsInterface.php`, `lib/Service/Registers/EntityEventPublisher.php`.
- integriq's `FlowRunCursorListener` settles a completed run with failed writes as not completed (the cursor stays), after this merges.
- No change for a listener that reads only uuid and status.
