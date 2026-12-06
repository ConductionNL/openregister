## ADDED Requirements

### Requirement: REQ-AGENT-ATTR-001 — A tool invocation an agent made names the agent on its audit row

OpenRegister MUST publish `OCA\OpenRegister\Contract\ActingAgentContextInterface`, a request-scoped acting-agent context. `run(string $agentId, callable $operation)` MUST make `$agentId` the acting agent while `$operation` runs and MUST end that run when the operation returns or throws; nested runs MUST stack, the innermost agent winning. An empty agent id MUST be refused before the operation runs. `current()` MUST answer the innermost acting agent, or null outside any run.

Every tool-invocation audit row written while a run is in progress (built-in derived and attribute providers, and the published `ToolInvocationRecorderInterface`) MUST carry the acting agent as `resultSummary.agentId`, inside the canonical JSON the seal covers. A row written outside any run MUST be exactly the row written before this requirement. The context MUST only attribute: it MUST NOT change who may call a tool or what the call does.

#### Scenario: An agent's call names the agent

- GIVEN hermiq runs agent `agent-7` for the signed-in user
- WHEN it invokes `shillinq.receipt.book` inside `ActingAgentContextInterface::run('agent-7', ...)`
- THEN the `mcp.book` audit row names the user as its actor
- AND its `resultSummary.agentId` is `agent-7`

#### Scenario: A call without an agent is unchanged

- GIVEN no acting-agent run is in progress
- WHEN a tool is invoked
- THEN its audit row has no `agentId` in `resultSummary`

#### Scenario: A failed agent call does not leak the agent

- GIVEN an agent's tool call throws inside its run
- WHEN the next tool call is made outside any run
- THEN that call's row has no `agentId`
