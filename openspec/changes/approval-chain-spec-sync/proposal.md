# The approval-chain requirement leaves workflow-operations

## Why

`openspec/specs/workflow-operations/spec.md` still holds "Multi-Step Approval Chains": `ApprovalChain` and `ApprovalStep` entities, `/api/approval-chains/` and `/api/approval-steps/{stepId}/approve` routes, and step statuses `pending` and `waiting`. The archived change `2026-10-05-flow-approval-consolidation` replaced all of that: an approval is now an ordered task sequence with one position enabled at a time, and its requirement "The chain and step runtime is removed" retired those routes and entities. `lib/` has no `ApprovalStep` class. The old requirement now contradicts the code and the newer spec, and the coverage report lists two of its scenarios as uncovered that can never get a test.

## What changes

- "Multi-Step Approval Chains" is removed from workflow-operations, with the reason and the requirements that replace it in `openspec/specs/flow-approval-consolidation/spec.md`.
- No code changes.

## Out of scope

- The other workflow-operations requirements (execution history, scheduled triggers, test hooks, configuration UI, retention) stay as they are.

Tracking: ConductionNL/openregister#17742
