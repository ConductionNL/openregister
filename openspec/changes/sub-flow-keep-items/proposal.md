# A waited sub-flow can keep its own items

## Why

The Jira sync package (integriq, `integrations-as-flow-configuration` lane iafc-iq-sync-fixes item 14) runs a per-issue upsert sub-flow and then a relations sub-flow. A waited sub-flow step hands on its child's output, and the upsert child ends with one item per follower. So `jira-issue-relations` received 605 items for 445 issues, and the dry run had 106 relation-write failures. The relations step has to run after the upserts, so it cannot simply take a parallel edge from the step before.

## What changes

- The sub-flow step gets `keepItems` (boolean, default false). With `wait` and `keepItems`, the child still runs (once, or once per item with `fanOut`) and a child that does not complete still fails the step, but the step then carries on with its own input items instead of the child's output.
- Without `keepItems` nothing changes.

## Impact

- `lib/Service/Flow/Nodes/SubFlowNode.php` (config key, result selection).
- The Jira package's `jira-issues-poll` sets `keepItems: true` on its upsert step (integriq, after this merges).
- The node form does not show the option yet: adding it needs its label in every locale (a follow-up).
