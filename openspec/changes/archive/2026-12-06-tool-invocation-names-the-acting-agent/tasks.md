# Tasks: tool-invocation-names-the-acting-agent

## 1. OpenRegister

- [x] 1.1 `ActingAgentContextInterface` published and bound to `ActingAgentContext` (request-scoped static stack: nesting, close on throw, empty id refused). Verify: `tests/Unit/Service/Audit/ActingAgentContextTest.php`.
- [x] 1.2 `AuditTrailMapper::applyAttributions()` stamps `resultSummary.agentId` before the insert, merged with the other attributions. Verify: `tests/Unit/Db/AuditTrailToolInvocationInsertTest.php` (row inside a frame names the agent and keeps the user; row outside names none).

## 2. Hermiq

- [x] 2.1 hermiq's FacadeToolInvocer wraps each governed tool call in `ActingAgentContextInterface::run(<agent id>, ...)` when OpenRegister offers the contract. Verify: a hermiq unit test, then a live chat tool call whose `mcp.*` row carries the agent id.
  - Built in hermiq#2238 (`FacadeToolInvokerActingAgentTest` 3/3). Live 6 Dec 2026 (live-7, NC 34.0.6 + PostgreSQL 16, OR main 48f7973d, hermiq f0202251): an agent call of opencatalogi.createDraftPublication wrote the draft's create row and both mcp.createDraftPublication rows with resultSummary.agentId = the agent, user admin; the same call without an agent wrote none.
