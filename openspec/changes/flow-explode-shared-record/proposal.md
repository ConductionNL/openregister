# Proposal: an explode step costs its source record once, not once per item

## Why

On a server with `memory_limit` 512M a Jira backfill died on one issue of 700 KB whose 25 comments
were split into 57 note parts. `openregister.explode` with the default `keepRecord` gives every item
the whole source record. Inside the step the items share one copy, but the firing commit
JSON-encodes the run's items and decodes them again (`FlowRunCommit::writeFiring()` re-reads the
run row under its lock, then redacts every item), and after that round trip each item holds its own
full copy: 57 items of 700 KB peaked at 450 MB. integriq#5230 works around it in its package by
keeping only the fields its later steps read. The engine should not multiply memory like that for
any flow. Story: ConductionNL/openregister#17084.

## What changes

- An explode step that keeps the whole record stores that record once per source item in the run,
  and each item carries only its own entry and a reference to it. The engine joins the record back
  under each item before the next step reads it, the way run constants are laid under items today
  (`FlowRunConstants::view()` and `settle()`). Existing flows read the same values.
- Preflight warns on an explode step with the default `keepRecord` and no `keep`, and names the
  `keep` option. Nodes can give such advice through a new optional interface,
  `IFlowNodeConfigAdvice`; advice is a warning and never blocks a save.

## Not changed

- `keep` does not become the default: that would change what existing flows read and need a
  migration.

## Impact

- `lib/Service/Flow/Nodes/ExplodeNode.php`, `FlowRunConstants` (or a step-scoped sibling),
  `FlowRunCommit`, `FlowNodeConfigCheck`, `FlowNodePreflight`, new `IFlowNodeConfigAdvice`.
