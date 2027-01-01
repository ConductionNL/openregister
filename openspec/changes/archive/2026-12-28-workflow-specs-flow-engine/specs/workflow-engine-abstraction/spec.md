# workflow-engine-abstraction (delta)

## MODIFIED Requirements

### Requirement: Lifecycle Transition HTTP Surface

The system MUST provide a sugar HTTP entry point over the lifecycle transition
engine so apps adopting the `x-openregister-lifecycle` annotation do not write a
per-schema action endpoint. `TransitionController::transition()` MUST read the
transition `action` from the request body (HTTP 400 when missing or empty, and
when the transition input is invalid, `InvalidTransitionInputException`, with its `fields`),
delegate to `TransitionEngine::transition()`, and map failures to distinct
statuses: HTTP 403 when the caller lacks `update` permission
(`NotAuthorizedException`), HTTP 422 when a hook rejects the save
(`HookStoppedException`) or the transition is refused/invalid (`RuntimeException`),
HTTP 404 when the lifecycle subject is not found
(`LifecycleSubjectNotFoundException`), HTTP 502 when a provider-mode lifecycle
cannot apply the move (`LifecycleProviderException`), and the serialized object on
success. `availableActions()` MUST return the list of actions allowed from the
object's current state, mapping `NotAuthorizedException` to HTTP 403, a provider
that cannot answer to HTTP 502 and a missing object/schema to HTTP 404. It is
deprecated: its response carries `Deprecation: true` and a `Link` to its
successor, the object's `/actions` endpoint.

#### Scenario: Apply a named transition from the request body
- **GIVEN** an object that supports a `publish` transition and a caller with `update` permission
- **WHEN** a request is sent to the transition endpoint with body `{"action": "publish"}`
- **THEN** `TransitionEngine::transition()` MUST be invoked with that action and object id
- **AND** the response MUST be the transitioned object's `jsonSerialize()` output
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:Controller\TransitionControllerTest::testTransitionReturnsOk and phpunit:Controller\TransitionControllerTest::testTransitionForwardsDataToEngine

#### Scenario: Missing action is rejected
- **GIVEN** a transition request with no `action` field
- **WHEN** `transition()` validates the body
- **THEN** the response MUST be HTTP 400 with `error: 'Missing required field "action".'`
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:Controller\TransitionControllerTest::testTransitionReturns400WhenActionMissing

#### Scenario: Transition error mapping
- **GIVEN** a transition request
- **WHEN** the engine throws
- **THEN** `NotAuthorizedException` MUST map to HTTP 403, `HookStoppedException` and `RuntimeException` MUST map to HTTP 422
- **AND** `InvalidTransitionInputException` MUST map to HTTP 400 with its `fields`, `LifecycleSubjectNotFoundException` to HTTP 404 and `LifecycleProviderException` to HTTP 502
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:Controller\TransitionControllerTest::testTransitionMapsEachEngineFailureToItsAnswer

#### Scenario: List available actions from current state
- **GIVEN** an object in a known lifecycle state
- **WHEN** `availableActions()` runs
- **THEN** the response MUST be `{"actions": [...]}` for the actions allowed from that state
- **AND** a missing object MUST map to HTTP 404, an unauthorized caller to HTTP 403
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:Controller\TransitionControllerTest::testAvailableActionsIsDeprecatedTowardsTheActionsList and phpunit:Controller\TransitionControllerTest::testAvailableActionsReturns404OnMissingObject

### Requirement: Storage Migration HTTP Surface

The system MUST expose a storage-migration HTTP surface for moving object data
between blob storage and magic tables. `MigrationController::migrate()` MUST
require `register` and `schema` parameters (HTTP 400 when missing), validate
`direction` against `to-magic`/`to-blob` (HTTP 400 otherwise), accept optional
`batchSize` (default 100) and `dryRun` (boolean) parameters, resolve the
register/schema via `MigrationService::resolveRegisterAndSchema()`, and run the
matching migration returning the migration report. `status()` MUST return the
storage status for a register/schema pair. Errors MUST return HTTP 500 with an
`error` message.

#### Scenario: Trigger a migration to magic tables
- **GIVEN** a request with `register`, `schema`, and `direction=to-magic`
- **WHEN** `migrate()` runs
- **THEN** `MigrationService::migrateToMagicTable()` MUST be invoked with the resolved register/schema, `batchSize`, and `dryRun`
- **AND** the migration report MUST be returned
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:Controller\MigrationControllerTest::testMigrateToMagicSuccess

#### Scenario: Invalid direction is rejected
- **GIVEN** a migration request with `direction` other than `to-magic` or `to-blob`
- **WHEN** `migrate()` validates the direction
- **THEN** the response MUST be HTTP 400 with `error: 'direction must be "to-magic" or "to-blob"'`
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:Controller\MigrationControllerTest::testMigrateReturnsBadRequestForInvalidDirection

#### Scenario: Missing register or schema is rejected
- **GIVEN** a migration request missing `register` or `schema`
- **WHEN** `migrate()` validates the parameters
- **THEN** the response MUST be HTTP 400 with `error: 'register and schema parameters are required'`
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:Controller\MigrationControllerTest::testMigrateReturnsBadRequestWhenMissingParams

#### Scenario: Report storage status for a pair
- **GIVEN** a request for a register/schema pair
- **WHEN** `status()` runs
- **THEN** the response MUST be the `MigrationService::getStorageStatus()` result for the resolved pair
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:Controller\MigrationControllerTest::testStatusReturnsStorageStatus

### Requirement: Magic-Table Sync HTTP Surface

The system MUST expose a magic-table synchronisation HTTP surface that updates a
schema-backed table structure to match its schema without dropping or recreating
the table. `TablesController::sync()` MUST accept a register and schema reference
(numeric id or slug), resolve both (HTTP 404 when either is not found), invoke
`MagicMapper::syncTableForRegisterSchema()`, and return a result reporting the
columns added, removed, de-required, re-required, and unchanged plus metadata and
property counts. `syncAll()` MUST iterate every register/schema pair, accumulate
per-pair success results and per-pair errors without aborting on a single
failure, and return a summary with `synced`, `errors`, `totalSynced`, and
`totalErrors`. On unexpected failure both endpoints MUST return HTTP 500 with an
`error` message.

#### Scenario: Sync the magic table for one register/schema pair
- **GIVEN** a request for an existing register and schema
- **WHEN** `sync()` runs
- **THEN** `MagicMapper::syncTableForRegisterSchema()` MUST be invoked
- **AND** the response MUST include column add/remove/de-require/re-require/unchanged statistics and the resolved table name
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:Controller\TablesControllerTest::testSyncReturnsSuccessForNumericIds

#### Scenario: Unknown register or schema returns 404
- **GIVEN** a sync request whose register or schema cannot be resolved
- **WHEN** the controller resolves the references
- **THEN** the response MUST be HTTP 404 with the appropriate `error`
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:Controller\TablesControllerTest::testSyncReturns404WhenRegisterNotFound

#### Scenario: Sync all pairs tolerates per-pair failures
- **GIVEN** several register/schema pairs where one sync throws
- **WHEN** `syncAll()` runs
- **THEN** the failing pair MUST be recorded in `errors` while the others succeed
- **AND** the response MUST report `totalSynced` and `totalErrors`
- **AND** `success` MUST be true only when `errors` is empty
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:Controller\TablesControllerTest::testSyncAllHandsIndividualErrors

## REMOVED Requirements

### Requirement: Engine Interface Definition

**Reason**: `WorkflowEngineInterface` was removed with the external engines in #3382.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: n8n Adapter Implementation

**Reason**: The n8n adapter was removed in #3382 (commit 4112b935e).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Windmill Adapter Implementation

**Reason**: The Windmill adapter was removed in #3382 (commit 4112b935e).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Engine Registration and Discovery

**Reason**: There is no engine registry, route or entity any more (single-flow-engine REQ-SFE-101).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Workflow Execution API (Sync and Async)

**Reason**: The engine execution API went with the adapters in #3382.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Execution Status Tracking via WorkflowResult

**Reason**: `WorkflowResult` was removed in #3382; flow runs record their own status (`flow-runs`).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Result Callback Handling by HookExecutor

**Reason**: `HookExecutor` was removed in #3382.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Engine Configuration Entity

**Reason**: The engine tables were dropped (single-flow-engine REQ-SFE-102).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Multi-Engine Support

**Reason**: ADR-065 makes OpenRegister's flow engine the only engine.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Engine Health Monitoring

**Reason**: There is no external engine to probe.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Engine-Specific Credential Management

**Reason**: Engine credentials went with the engines; shared credentials are specified in `credential-broker`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Engine Migration Support

**Reason**: There is no second engine to migrate to.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Deployed Workflow Tracking

**Reason**: The deployed-workflow table went with the engines; flows are stored as specified in `flow-storage`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.
### Requirement: Error Handling and Failure Mode Application

**Reason**: Its scenarios are `HookExecutor::determineFailureMode()` and the `onEngineDown`/`onTimeout` modes, removed in #3382. A failed flow run is recorded as specified in `flow-runs`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Retry and Background Recovery

**Reason**: `HookRetryJob` was removed in #3382. Interrupted flow runs are recovered as specified in `flow-heartbeat-recovery`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Execution Timeout Configuration

**Reason**: Hook and engine timeouts went with `HookExecutor` in #3382. A flow bounds itself through its `limits` (`flow-engine`).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Workflow Variable Injection (Object Context)

**Reason**: The CloudEvent hook payload was built by `HookExecutor`, removed in #3382. A matched flow receives the object from `RunFlowOperation::runMatchedFlows()` (`flow-native-triggers`).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Execution Audit Trail

**Reason**: `HookExecutor::logHookExecution()` was removed in #3382. Flow runs and their steps are the trail (`flow-runs`).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

