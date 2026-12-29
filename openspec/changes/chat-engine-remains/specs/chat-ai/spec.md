## ADDED Requirements

### Requirement: The retired chat engine leaves nothing behind

OpenRegister MUST NOT ship controllers, routes, middleware or tables of its retired chat engine once nothing reads them, and MUST keep the parts that MCP streaming and the LLM settings test still use.

#### Scenario: Nothing still depends on the chat tables
- **GIVEN** hermiq's agent-data migration
- **WHEN** it is checked on main
- **THEN** it no longer reads `openregister_agents`, `openregister_conversations`, `openregister_messages` or `openregister_feedback`, or its migration window is recorded as closed

#### Scenario: The leftovers are gone
- **GIVEN** that check passes
- **WHEN** the removal lands
- **THEN** `AgentsController`, `ChatController`, `ChatHealthController`, `ChatStreamController` and `ConversationController`, their routes, the chat compatibility middleware and proxy chain, and every entity and mapper nothing else reads are removed, and a migration drops their tables

#### Scenario: What is still used stays
- **GIVEN** MCP streaming and the LLM settings test
- **WHEN** the removal lands
- **THEN** they work as before

## REMOVED Requirements

### Requirement: SSE streaming endpoint POST /api/chat/stream
**Reason**: The chat stream controller is removed with the retired chat engine; hermiq serves chat.
**Migration**: Clients use hermiq's chat API.

### Requirement: Health probe endpoint GET /api/chat/health
**Reason**: The chat health controller is removed with the retired chat engine.
**Migration**: The chat widget probes hermiq.

### Requirement: Periodic heartbeat during the in-flight call
**Reason**: It described responses of `/api/chat/stream`, which is removed.
**Migration**: None.

### Requirement: REQ-007 — OR's chat/agents API carries a deprecation posture and an optional proxy-to-hermiq compat mode
**Reason**: The deprecated routes and the middleware that forwarded them to hermiq are removed.
**Migration**: Clients call hermiq directly.

### Requirement: Usage statistics are organisation-scoped, never instance-wide
**Reason**: `GET /api/chat/stats` is removed with the chat controller, and the settings page no longer shows the counts.
**Migration**: None.
