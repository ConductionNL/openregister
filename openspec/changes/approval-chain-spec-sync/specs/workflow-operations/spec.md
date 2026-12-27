# workflow-operations Specification (delta)

## REMOVED Requirements

### Requirement: Multi-Step Approval Chains
**Reason**: Superseded by `2026-10-05-flow-approval-consolidation`. The `ApprovalChain` and `ApprovalStep` runtime and the `/api/approval-chains/` and `/api/approval-steps/` routes were removed; an approval is an ordered task sequence with one position enabled at a time.

**Migration**: The behaviour lives in `openspec/specs/flow-approval-consolidation/spec.md`. "Object enters approval chain on creation" is "Provisioning enables only the first position". "Approve a pending step" is "An approving decision enables the next position in the same request". "Reject a pending step" is "Rejection at the first position terminates the later ones". "Unauthorised user cannot approve" is "Group membership is evaluated at decision time". "Final step approval completes the chain" is "The last approving decision completes the sequence". "Create an approval chain", "List objects in approval chain with progress" and "Query pending approvals for current user" are covered by "The retired routes are gone" and the task API.
