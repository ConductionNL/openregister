## ADDED Requirements

### Requirement: Apps announce MCP providers with a listener (REQ-MCP-D-001)

An app SHALL contribute MCP tool providers by listening for
`RegisterMcpToolProvidersEvent`, the same pattern used for flow nodes and by
core's workflow engine for operations.

The event SHALL be dispatched once, when the tool catalogue is built.

#### Scenario: An announced provider reaches the catalogue

- **GIVEN** an app listening for the event and registering a provider
- **WHEN** the MCP tool service is built
- **THEN** that provider's tools are in the catalogue

### Requirement: AppHost leaves announce their provider too (REQ-MCP-D-002)

A provider class a leaf app names through AppHost's `Bootstrap::register()`
(`mcpProvider`) SHALL be announced on the same event, by a listener that
Bootstrap registers in that leaf's own container.

A provider whose `appId` is already present SHALL be skipped, so an app is never
collected twice.

OpenRegister SHALL NOT scan installed apps for a container alias
(`IMcpToolProvider::<appId>`): the alias scan and its cache are removed.

#### Scenario: An app is collected once

- **GIVEN** an AppHost leaf that names a provider in Bootstrap and also announces it with its own listener
- **WHEN** discovery runs
- **THEN** exactly one provider for that app is in the catalogue

#### Scenario: An alias alone is not discovered

- **GIVEN** an app that only registers `OCA\OpenRegister\Mcp\IMcpToolProvider::<appId>` in its container
- **WHEN** discovery runs
- **THEN** no provider for that app is in the catalogue

### Requirement: Discovery never takes the container down (REQ-MCP-D-003)

A failure while collecting announced providers SHALL be logged and swallowed.

An app with a broken listener SHALL cost its own tools and nothing else — the
alternative is one bad app removing MCP from the instance.

#### Scenario: A throwing listener does not break discovery

- **GIVEN** a listener that throws
- **WHEN** discovery runs
- **THEN** the built-in providers are still in the catalogue

@e2e exclude discovery is backend-only — covered by PHPUnit
