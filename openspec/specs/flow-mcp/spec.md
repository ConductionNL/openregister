# flow-mcp Specification

## Purpose
Letting an AI agent find, run and follow a flow through OpenRegister's built-in MCP tools.

## Requirements

### Requirement: Flows are runnable by an agent over MCP (REQ-FMCP-001)

OpenRegister SHALL offer built-in MCP tools that let an agent run a flow and
read a run's status. `openregister.runFlow` SHALL QUEUE a run (not execute it
inline) and return the run uuid; `openregister.flowRunStatus` SHALL return a
run's status, log and items by uuid, or a not-found marker rather than throwing.
`openregister.runFlow` SHALL accept optional command `parameters` and carry them
as the run's `inputs`, the channel an object action's inputs use.

Every tool id SHALL be namespaced with the app id.

#### Scenario: runFlow queues and returns a uuid

- **GIVEN** a flow id
- **WHEN** `openregister.runFlow` is invoked
- **THEN** a run is queued and its uuid is returned
- @e2e exclude no screen of its own; asserted by phpunit:Mcp\BuiltIn\FlowMcpToolProviderTest::testRunFlowQueuesARunAndReturnsItsUuid

#### Scenario: A missing flow id is refused

- **WHEN** `openregister.runFlow` is invoked with no flowId
- **THEN** it throws
- @e2e exclude covered by tests/Unit/Mcp/BuiltIn/FlowMcpToolProviderTest.php::testRunFlowNeedsAFlowId (phpunit)

#### Scenario: runFlow carries command parameters as the run's inputs

- **GIVEN** a flow whose graph has an `openregister.action-inputs` step
- **WHEN** `openregister.runFlow` is invoked with `parameters: {"label": "urgent"}`
- **THEN** the queued run's context carries `inputs: {"label": "urgent"}`
- **AND** a later step reads it as `{{inputs.label}}`
- **AND** `parameters` that is not an object of plain-identifier names is refused before a run is queued
- @e2e exclude covered by tests/Unit/Mcp/BuiltIn/FlowMcpToolProviderTest.php::testRunFlowPassesItsParametersAsTheRunsInputs, tests/Unit/Service/Flow/FlowRunServiceTest.php::testRunParametersReachALaterStepAsInputs, tests/Unit/Mcp/BuiltIn/FlowMcpToolProviderTest.php::testRunFlowRefusesParametersThatAreAList and tests/Unit/Mcp/BuiltIn/FlowMcpToolProviderTest.php::testRunFlowRefusesAParameterNameThatIsNotAnIdentifier (phpunit)

#### Scenario: Status of an unknown run is not-found, not an error

- **WHEN** `openregister.flowRunStatus` is invoked with an unknown uuid
- **THEN** it returns `found: false`, not an exception
- @e2e exclude {an MCP tool contract with no screen of its own; asserted by phpunit:Mcp\BuiltIn\FlowMcpToolProviderTest::testFlowRunStatusReturnsNotFoundRatherThanThrowing (an unknown run uuid returns found false, no exception)}

### Requirement: A flow step calls a tool on an external MCP server (REQ-FMCP-002)

OpenRegister SHALL offer a built-in flow step `openregister.mcp-client` that
calls one tool on an external MCP server over the Streamable HTTP transport
(`initialize`, `notifications/initialized`, `tools/call` on one session) for
every item, so any MCP server is reachable as a flow action without a
connector of its own (Ruben's 8 Dec 2026 decision on #2071; this replaces the
earlier "not built" requirement).

The step's `toolName` and `arguments` SHALL be templates over the item. The
answer SHALL land on the item under `resultKey` (default `mcp`) as `content`,
`structuredContent`, `isError` and `text` (the text parts joined). A tool that
reports an error SHALL fail the item unless `continueOnToolError` is set; a
server that cannot be reached, answers with an HTTP error or a JSON-RPC error
SHALL fail the item with that reason, so the step's onError policy decides.

A credential SHALL be named by its credential broker id and resolve as the
run's credential identity (`credentialIdentity`, else `runAs`), never as a
value in the flow: an inject-only credential is sent as a bearer token to the
configured server; a host-locked credential is called through the broker's
constrained proxy with only the server URL's path. The step lives in
Processes and reaches the client through the Kernel contract
`McpToolCallerInterface`, implemented in Integrations.

#### Scenario: Each item calls the tool with its own arguments

- **GIVEN** a step with `toolName: lookup` and `arguments: {"query": "{{ name }}"}`
- **WHEN** two items with names Ada and Bob arrive
- **THEN** the tool is called twice, with `query` Ada and Bob
- **AND** each item carries the tool's answer under `mcp`
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/McpClientNodeTest.php::testEachItemCallsTheToolWithItsOwnArgumentsAndCarriesTheAnswer (phpunit)

#### Scenario: A tool error fails the item unless the step keeps going

- **WHEN** the tool answers with `isError: true`
- **THEN** the item fails with the tool's text
- **AND** with `continueOnToolError` on, the item continues with `isError: true` under the result key
- @e2e exclude {a flow node with no screen of its own; asserted by phpunit:Service\Flow\Nodes\McpClientNodeTest::testAToolErrorFailsTheItem (isError fails the item with the tool's text) and phpunit:Service\Flow\Nodes\McpClientNodeTest::testAToolErrorIsKeptWhenTheStepKeepsGoing (with continueOnToolError the item carries isError true and the text under the result key)}

#### Scenario: The credential never appears in the flow

- **GIVEN** a step naming credential `cred-1`
- **WHEN** a run whose credential identity is the flow owner calls the tool
- **THEN** the broker resolves `cred-1` for the owner and the flow document holds only the id
- @e2e exclude {a flow node with no screen of its own; asserted by phpunit:Service\Flow\Nodes\McpClientNodeTest::testTheCredentialResolvesAsTheRunsCredentialIdentity (the call carries `cred-1` and the owner as acting user, not the run-as user) and phpunit:Service\Flow\Nodes\McpStepConfigTest::testInvalidConfigIsRefused "credential not text" (the step accepts only a credential id)}

catalogue + invoke check
