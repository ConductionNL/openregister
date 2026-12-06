# Tasks: tool-invocation-names-the-acting-agent

## 1. Build

- [x] 1.1 Add the published contract `ActingAgentContextInterface` and its static-stack implementation `ActingAgentContext`, bound in `IntegrationWiring`. Verify: PHPUnit `ActingAgentContextTest` (inside/outside, nesting, throw ends the run, empty id refused), `ContractIsALeafTest`.
- [x] 1.2 `ToolInvocationAudit` records the acting agent on every tool invocation it writes. Verify: PHPUnit `ActingAgentContextTest::testTheRowNamesTheAgentOnlyInsideItsRun`, `ToolInvocationRecorderTest`.
- [x] 1.3 `AuditTrailMapper::recordToolInvocation()` stores it as `resultSummary.agentId`; a call without an agent writes the row unchanged. Verify: PHPUnit `AuditTrailToolInvocationInsertTest::testAnAgentsCallNamesTheAgentInTheSealedSummary`, `AuditTrailMapperWritePathGoldenTest`.

## 2. Close out

- [ ] 2.1 hermiq's `FacadeToolInvocer` wraps each governed call in `ActingAgentContextInterface::run()` (hermiq repo).
- [ ] 2.2 Live: a hermiq agent's tool call writes an `mcp.<verb>` row whose `resultSummary.agentId` is the agent (shillinq `mcp-action-tool-surface` chat scenario 2).
- [ ] 2.3 Archive this change with its spec synced into `openspec/specs/ai-mcp`.
