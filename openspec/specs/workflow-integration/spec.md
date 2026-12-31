---
status: done
---
# Workflow Integration

## Purpose

Register events start automation. Since 2026-09-03 (#3382) that automation is
OpenRegister's own flow engine, not an external engine: a Nextcloud workflow rule
on OpenRegister objects runs a named flow through `RunFlowOperation`. Everything
else this spec used to describe (approval chains, scheduled runs, retries, audit,
templates, dry runs, the editor) is specified once, in the `flow-*` specs named in
the change `workflow-specs-flow-engine`.

## Requirements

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

## Retired requirements

The requirements for the n8n and Windmill adapters, the engine registry, `HookExecutor`, `WorkflowResult` and `HookRetryJob` were removed with that code on 2026-09-03 (#3382) and from this spec by the change `workflow-specs-flow-engine` (#20137). OpenRegister drives no external workflow engine (`openspec/specs/single-flow-engine/spec.md`); its own flow engine is specified in the `flow-*` specs.
