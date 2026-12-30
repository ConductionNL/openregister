## REMOVED Requirements

### Requirement: Extended Import Format
### Requirement: Workflow Import Processing Order
### Requirement: Workflow Deployment via Engine Adapters
### Requirement: Hash-Based Idempotent Versioning
### Requirement: DeployedWorkflow Entity Tracking
### Requirement: Schema Hook Wiring During Import
### Requirement: Pre-Import Workflow Trigger
### Requirement: Per-Row Workflow Execution During Object Import
### Requirement: Conditional Import Routing by Schema
### Requirement: Import Progress with Workflow Status
### Requirement: Workflow Error Handling During Import
### Requirement: Import Rollback Considerations for Workflows
### Requirement: Post-Import Workflow Trigger
### Requirement: Batch Workflow Execution for Performance
### Requirement: Workflow Context with Import Metadata
### Requirement: Import Pause and Resume with Workflow State
### Requirement: Workflow Result Mapping Back to Imported Data
### Requirement: Export Includes Deployed Workflows
### Requirement: Scheduled Import with Workflow Chain

The external engine layer these describe was removed on 2026-09-03 (#3382).

## ADDED Requirements

### Requirement: An import does not deploy workflows
A `workflows` entry in an import file is accepted and not deployed; the import result keeps `workflows` with four empty buckets.

#### Scenario: A workflow entry in an import file is not deployed
- **GIVEN** an import file whose `components.workflows` holds one entry
- **WHEN** the file is imported
- **THEN** the import completes and `workflows.deployed` and `workflows.failed` are empty

### Requirement: An export carries an empty workflows section
An export writes `components.workflows` as an empty list.

#### Scenario: An export has an empty workflows section
- **GIVEN** a configuration with no registers
- **WHEN** it is exported
- **THEN** `components.workflows` exists and is an empty list

### Requirement: A schema's flows and webhooks are installed by the import, not by a workflow component
Installing a schema's flows and webhooks on import is specified in `event-driven-architecture`.

#### Scenario: An unchanged schema still installs what it declares
- **GIVEN** a re-import whose save of a schema fires no update event
- **WHEN** the import finishes that schema
- **THEN** its flows and webhooks are still installed, once
