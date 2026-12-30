# workflow-integration (delta)

## MODIFIED Requirements

### Requirement: Register events MUST trigger workflow executions

An event on an OpenRegister object MUST be able to start a flow of OpenRegister's
own flow engine. Nextcloud's workflow engine offers `RunFlowOperation` as an
operation on OpenRegister objects (`RegisterObjectEntity`), at admin and user
scope. A rule names the flow to run; when the rule matches the object an event
carries, `RunFlowOperation::onEvent()` queues one run of that flow with the flow's
owner as the acting user. A rule without a flow name is refused when it is saved.
A name that matches no dispatchable flow, or more than one, queues nothing.
External workflow engines are not involved (single-flow-engine REQ-SFE-101).

#### Scenario: A matched object event queues the named flow
- **GIVEN** a Nextcloud workflow rule on OpenRegister objects whose operation is `RunFlowOperation` with the name of one dispatchable flow
- **WHEN** an object event arrives that the rule matches
- **THEN** one run of that flow is queued, acting as the flow's owner
- @e2e exclude a Nextcloud workflow-engine callback with no screen of its own; asserted by phpunit:WorkflowEngine\RunFlowOperationTest::testAUniqueFlowIsQueuedAsItsOwner

#### Scenario: A rule without a flow name is refused
- **GIVEN** a rule being saved with `RunFlowOperation` and an empty flow name
- **WHEN** Nextcloud validates the operation
- **THEN** it is refused with the message to name the flow to run
- @e2e exclude validation inside Nextcloud's workflow settings, asserted in unit tests; asserted by phpunit:WorkflowEngine\RunFlowOperationTest::testAnEmptyFlowNameIsRefused

#### Scenario: An ambiguous or non-dispatchable flow name queues nothing
- **GIVEN** a rule whose flow name matches more than one flow, or a flow that cannot be dispatched
- **WHEN** a matched object event arrives
- **THEN** no run is queued
- @e2e exclude a Nextcloud workflow-engine callback with no screen of its own; asserted by phpunit:WorkflowEngine\RunFlowOperationTest::testAnAmbiguousNameIsRefused and phpunit:WorkflowEngine\RunFlowOperationTest::testANonDispatchableFlowIsRefused

#### Scenario: Events that are not object events do nothing
- **GIVEN** a rule with `RunFlowOperation`
- **WHEN** an event arrives that carries no OpenRegister object
- **THEN** no run is queued
- @e2e exclude a Nextcloud workflow-engine callback with no screen of its own; asserted by phpunit:WorkflowEngine\RunFlowOperationTest::testAnUnrelatedEventDoesNothing

## REMOVED Requirements

### Requirement: n8n SHALL be the primary workflow engine

**Reason**: n8n support was removed in #3382; OpenRegister drives no external engine (single-flow-engine REQ-SFE-101).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Workflows MUST use the Workflow Execution API

**Reason**: The engine execution API went with the adapters in #3382.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.
### Requirement: Schema hooks MUST support configurable workflow triggers

**Reason**: `HookExecutor::loadHooks()` was removed in #3382. Schema hooks are specified in `schema-hooks`; flows on object events in `flow-native-triggers`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Workflow execution status MUST be tracked and logged

**Reason**: `HookExecutor::logHookExecution()` and the engine health check were removed in #3382. Flow runs record their status as specified in `flow-runs`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Workflows MUST support result callbacks that modify object data

**Reason**: `HookExecutor::processWorkflowResult()` and `WorkflowResult` were removed in #3382. A flow writes objects through its object-write node (`flow-object-write-node`).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Workflows MUST support conditional execution based on object data

**Reason**: `HookExecutor::evaluateFilterCondition()` was removed in #3382. Conditions on a flow are specified in `flow-logic` and `flow-rule-parity`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: The system MUST provide pre-built workflow templates for common operations

**Reason**: Templates were deployed through `WorkflowEngineInterface::deployWorkflow()`, removed in #3382. Shared flows are specified in `flow-store`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Workflow error handling MUST support configurable failure modes

**Reason**: `HookExecutor::applyFailureMode()` and `HookRetryJob` were removed in #3382. A failed flow run is recorded as specified in `flow-runs`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Failed workflow executions MUST support automatic retry with backoff

**Reason**: `HookRetryJob` was removed in #3382. Interrupted runs are recovered as specified in `flow-heartbeat-recovery`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Workflow executions MUST create an audit trail

**Reason**: The trail was written by `HookExecutor`, removed in #3382. Flow runs and their steps are the trail (`flow-runs`).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Workflows MUST support multi-step approval chains

**Reason**: The chains were n8n workflows; n8n support was removed in #3382. Approvals are specified in `approval-workflow` and `flow-approval-consolidation`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Workflows MUST support scheduled execution via Nextcloud background jobs

**Reason**: The scheduled workflows ran in n8n, removed in #3382. Scheduled flows are specified in `flow-scheduled-trigger`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Workflows MUST receive register context as variables

**Reason**: `HookExecutor::buildCloudEventPayload()` was removed in #3382. A queued flow receives the object from `RunFlowOperation` (above) and `flow-native-triggers`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Workflows MUST support testing and dry-run execution

**Reason**: Dry runs went through `WorkflowEngineInterface::executeWorkflow()`, removed in #3382. Test runs of a flow are specified in `flow-test-run`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: The system MUST provide a workflow configuration UI

**Reason**: The UI configured external-engine hooks, removed in #3382. Flows are edited as specified in `flow-editor`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

