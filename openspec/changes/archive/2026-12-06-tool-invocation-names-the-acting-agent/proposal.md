## Why

Every `mcp.<tool>` audit row names the signed-in user. When an agent (Hermiq) calls a tool on that user's behalf, the row cannot say which agent acted, because `ToolInvocationRecorderInterface::record()` takes no agent and OpenRegister has no other way to learn it. Two live checks wait on this: opencatalogi `hermiq-ai-tooling` "Test" (attribution) and shillinq `mcp-action-tool-surface` chat scenario 2 ("audit record under the agent principal"). Coordinator decision 2026-12-06T20:27:19Z adopted this design.

## What Changes

- New published contract `OCA\OpenRegister\Contract\ActingAgentContextInterface`: `run(agentId, operation)` opens a request-scoped acting-agent frame for the governed call, `current()` reads it. Frames nest; the frame closes when the call returns or throws; an empty agent id is refused.
- Every audit row inserted inside a frame carries `resultSummary.agentId`, stamped before the insert so it is inside the canonical JSON the hash chain seals. That covers the `mcp.*` row and the object writes the tool causes. The row's `user` stays the signed-in user.
- Outside a frame nothing changes: existing rows and callers are untouched.

`agentId` lives in `resultSummary` beside `organisationContext`, the token and the purpose attribution rather than in a new column: no migration, no change to the sealed row format, and it is read back the same way as those.

## Impact

- Code: `lib/Contract/ActingAgentContextInterface.php`, `lib/Service/Audit/ActingAgentContext.php`, `lib/Service/Audit/ActingAgentAttribution.php` (new); `AuditTrailMapper::applyAttributions()`, `AuditTrailCollaborators`, `IntegrationWiring` (binding).
- Consumers: hermiq's FacadeToolInvocer wraps each governed call in `run()` (hermiq lane, against this).
