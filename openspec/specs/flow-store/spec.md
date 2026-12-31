# flow-store Specification

## Purpose
OpenRegister ships the register and schema that flows are stored in, so the default flow resolver finds flows without an administrator building that store by hand.

## Requirements

### Requirement: OpenRegister ships a flow store (REQ-FS-001)

OpenRegister SHALL ship a `flows` register and a `flow` schema, imported
idempotently by a repair step on install and upgrade, so the default flow store
the resolver reads exists without an admin creating it. The `flow` schema SHALL
carry the fields a flow needs: name, enabled, trigger (with optional
triggerRegister/triggerSchema), nodes and edges.

#### Scenario: The flow store exists after install

- **GIVEN** OpenRegister is installed or upgraded
- **WHEN** the repair steps run
- **THEN** a `flows` register and a `flow` schema exist
- @e2e exclude an install-time repair step with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Repair\FlowStoreShippedTest::testTheFlowStoreExistsAfterInstall

#### Scenario: A flow authored in the store runs

- **GIVEN** a flow object in the flow store
- **WHEN** it is run through the flow engine
- **THEN** it executes and returns its result
- @e2e exclude covered by tests/Unit/Service/Flow/FlowStoreFlowRunsTest.php::testAFlowSavedInTheStoreRunsThroughTheEngine (phpunit), seen failing with the stored edges dropped

in the store via the API and runs it through /api/flow-runs/test); the repair
step itself is live-verified on 8080
