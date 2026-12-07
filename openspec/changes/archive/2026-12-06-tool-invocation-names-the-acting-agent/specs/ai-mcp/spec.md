## ADDED Requirements

### Requirement: REQ-AGENT-001 — An invocation made for an agent names the agent

An MCP caller acting for an agent MUST be able to name that agent through `OCA\OpenRegister\Contract\ActingAgentContextInterface::run(agentId, operation)`. Every audit row inserted while the frame is open MUST carry `resultSummary.agentId`, stamped before the insert so the hash chain seals it. The row's `user` MUST stay the signed-in user. Outside a frame no `agentId` is written. Frames nest (the innermost agent is current), close when the operation returns or throws, and an empty agent id MUST be refused.

#### Scenario: a tool call inside a frame names the agent

- **GIVEN** a caller runs `shillinq.receipt.book` inside `run('agent-7', ...)`
- **WHEN** the invocation is audited
- **THEN** the `mcp.book` row's `resultSummary` holds `agentId: agent-7`
- **AND** its `user` is the signed-in user

#### Scenario: a tool call outside a frame names no agent

- **GIVEN** no acting-agent frame is open
- **WHEN** a tool invocation is audited
- **THEN** its `resultSummary` has no `agentId`

#### Scenario: a failing call still closes the frame

- **GIVEN** the operation inside `run()` throws
- **WHEN** the exception passes through
- **THEN** `current()` returns null afterwards
