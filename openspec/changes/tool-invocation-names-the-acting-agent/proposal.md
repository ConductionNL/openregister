## Why

Every MCP tool invocation is recorded as one hash-chained audit row under the signed-in session's actor. When an AI agent (hermiq) calls a tool on a user's behalf, the row names the user and not the agent: `ToolInvocationRecorderInterface::record(toolId, arguments, result)` has no agent parameter and hermiq passes none. An auditor cannot tell a person's call from an agent's. This blocks shillinq `mcp-action-tool-surface` chat scenario 2 ("audit record under the agent principal") and opencatalogi `hermiq-ai-tooling` 'Test' (attribution).

Decided 6 Dec 2026 20:27Z (coordinator, delegated by Ruben, on live-7's 20:22:57Z proposal): OpenRegister gains a request-scoped acting-agent context set by the MCP caller and read by the tool-invocation audit, stored as a nullable agent id on the row (existing rows and callers unchanged); hermiq's `FacadeToolInvocer` sets it around each governed call.

## What Changes

- New published contract `OCA\OpenRegister\Contract\ActingAgentContextInterface` (`run(agentId, operation)`, `current()`), bound to `OCA\OpenRegister\Mcp\ActingAgentContext` (a static stack, like `OrganisationContext`, so the hand-built audit writers of the derived and attribute providers read the same frame).
- `ToolInvocation` carries an optional `agentId`; `ToolInvocationAudit` fills it from the context, so the built-in derived and attribute providers and the published `ToolInvocationRecorderInterface` all record it.
- `AuditTrailMapper::recordToolInvocation()` stores it as `resultSummary.agentId`, inside the canonical JSON the seal covers, like the purpose, token and organisation-context attributions. No column and no sealed-form change; a call without an agent writes exactly the row it wrote before.

Attribution only: the agent widens no access and changes no outcome.

## Impact

- Code: `lib/Contract/ActingAgentContextInterface.php` (new), `lib/Mcp/ActingAgentContext.php` (new), `lib/Db/AuditTrail/ToolInvocation.php`, `lib/Mcp/BuiltIn/ToolInvocationAudit.php`, `lib/Db/AuditTrailMapper.php`, `lib/Service/Integration/IntegrationWiring.php`.
- API: one additive published contract; no field removed or renamed.
- Consumers: hermiq wraps each governed tool call in `ActingAgentContextInterface::run($agentId, ...)` (hermiq lane, against this).
