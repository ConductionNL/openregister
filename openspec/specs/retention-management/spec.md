---
status: done
---

# Retention Management

## Purpose

Implement retention lifecycle management for register objects: MDTO-compliant archival metadata, selectielijsten, archiefactiedatum calculation, destruction scheduling with approval workflows, legal holds, and notifications per Archiefwet 1995.

## Requirements

### Requirement: Objects MUST carry MDTO-compliant archival metadata in the retention field
Each object MUST carry archival metadata fields conforming to the MDTO standard within the existing `ObjectEntity.retention` JSON field. These fields enable retention lifecycle management per the Archiefwet 1995.

#### Scenario: Default archival metadata on object creation with archive-enabled schema
@e2e exclude a server-side rule (default archival metadata written into retention on object create from schema archive defaults) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `archive.enabled` set to `true` and `archive.defaultNominatie` set to `vernietigen` and `archive.defaultBewaartermijn` set to `P5Y`
- **WHEN** a new object is created without explicit archival metadata
- **THEN** the object's `retention` field MUST include:
  - `archiefnominatie`: `vernietigen`
  - `archiefstatus`: `nog_te_archiveren`
  - `bewaartermijn`: `P5Y`
  - `archiefactiedatum`: creation date plus 5 years in ISO 8601 format
  - `classificatie`: `null` (until selectielijst mapping is configured)

#### Scenario: Archival metadata defaults to undetermined when schema has no archive config
@e2e exclude a server-side rule (no archival metadata in retention when the schema has no archive block) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema without `archive` configuration
- **WHEN** a new object is created
- **THEN** the object's `retention` field MUST NOT include archival metadata fields
- **AND** the object MUST behave as before this change (backward compatible)

#### Scenario: Destroyed objects cannot be modified
@e2e exclude an HTTP contract (409 OBJECT_DESTROYED on PUT/PATCH of a destroyed object) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with `retention.archiefstatus` set to `vernietigd`
- **WHEN** a user attempts to update the object's data via PUT or PATCH
- **THEN** the system MUST reject the update with HTTP 409 Conflict
- **AND** the response body MUST include error code `OBJECT_DESTROYED`

#### Scenario: Transferred objects become read-only
@e2e exclude an HTTP contract (409 OBJECT_TRANSFERRED on PUT/PATCH of a transferred object) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with `retention.archiefstatus` set to `overgebracht`
- **WHEN** a user attempts to update the object
- **THEN** the system MUST reject the update with HTTP 409 Conflict
- **AND** the response body MUST include error code `OBJECT_TRANSFERRED`

#### Scenario: Archival metadata exposed in API responses
@e2e exclude an HTTP contract (retention block and archiefnominatie/archiefstatus filters on GET /api/objects/{register}/{schema}/{id}) with no screen of its own; asserted by Newman
- **GIVEN** an object with archival metadata populated in `retention`
- **WHEN** the object is retrieved via `GET /api/objects/{register}/{schema}/{id}`
- **THEN** the response MUST include the full `retention` field containing all archival metadata
- **AND** the `retention.archiefnominatie` and `retention.archiefstatus` fields MUST be filterable in list/search queries

### Requirement: The system MUST support configurable selectielijsten as register objects
Selectielijsten (selection lists) MUST be stored as regular register objects within OpenRegister, mapping object types to retention periods and archival actions per the Selectielijst gemeenten en intergemeentelijke organen (VNG).

#### Scenario: Create a selectielijst entry
@e2e exclude no screen exists yet for designating the selectielijst register and schema; the entry itself is a plain object API create, asserted by Newman
- **GIVEN** a register and schema designated for selectielijst management via app settings
- **WHEN** an admin creates a selectielijst entry object with properties `categorie`, `omschrijving`, `bewaartermijn` (ISO 8601 duration), `archiefnominatie`, `bron`, and `toelichting`
- **THEN** the entry MUST be created as a standard register object
- **AND** the entry MUST be retrievable via the standard object API

#### Scenario: Map schema to selectielijst category
@e2e exclude a server-side rule (selectielijst lookup by archive.classificatie applied on object create) with no screen of its own; asserted by PHPUnit
- **GIVEN** a selectielijst entry with `categorie` `B1` and `bewaartermijn` `P5Y` and `archiefnominatie` `vernietigen`
- **AND** a schema with `archive.classificatie` set to `B1`
- **WHEN** a new object is created in this schema
- **THEN** the system MUST look up the selectielijst entry for `B1`
- **AND** apply `bewaartermijn` `P5Y` and `archiefnominatie` `vernietigen` to the object's `retention` field
- **AND** calculate `archiefactiedatum` based on the configured afleidingswijze

#### Scenario: Schema-level override of selectielijst retention
@e2e exclude a server-side rule (archive.bewaartermijnOverride beats the selectielijst term and is audited) with no screen of its own; asserted by PHPUnit
- **GIVEN** selectielijst category `A1` has `bewaartermijn` `P10Y`
- **AND** schema `vertrouwelijk-dossier` has `archive.bewaartermijnOverride` set to `P20Y`
- **WHEN** a new object is created in `vertrouwelijk-dossier`
- **THEN** the object MUST use `P20Y` as its `bewaartermijn` instead of the selectielijst's `P10Y`
- **AND** the override MUST be recorded in the audit trail with reason from `archive.overrideReason`

#### Scenario: Import selectielijst via bulk object creation
@e2e exclude no screen exists yet for selectielijst import with upsert on categorie and created/updated/skipped counts
- **GIVEN** a CSV file containing VNG selectielijst entries
- **WHEN** an admin imports the file using the existing data import mechanism targeting the selectielijst schema
- **THEN** entries MUST be created or updated (matched on `categorie` code) as standard register objects
- **AND** the import log MUST report created, updated, and skipped counts

### Requirement: The system MUST calculate archiefactiedatum using configurable afleidingswijzen
The `archiefactiedatum` MUST be calculable from multiple derivation methods configured per schema in `Schema.archive.afleidingswijze`.

#### Scenario: Calculate from afgehandeld (closure date)
@e2e exclude a pure computation (archiefactiedatum = closure date + bewaartermijn under afgehandeld) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `archive.afleidingswijze` set to `afgehandeld` and `bewaartermijn` `P5Y`
- **AND** an object is updated with a status indicating closure (configurable status field via `archive.closureField`)
- **WHEN** the system processes the status change
- **THEN** `archiefactiedatum` MUST be set to closure date plus 5 years

#### Scenario: Calculate from eigenschap (property value)
@e2e exclude a pure computation (archiefactiedatum = bronEigenschap value + bewaartermijn under eigenschap) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `archive.afleidingswijze` set to `eigenschap` and `archive.bronEigenschap` set to `vervaldatum` and `bewaartermijn` `P10Y`
- **AND** an object has property `vervaldatum` set to `2028-06-15`
- **WHEN** the system calculates the archiefactiedatum
- **THEN** `archiefactiedatum` MUST be set to `2038-06-15`

#### Scenario: Calculate from termijn (closure plus process term)
@e2e exclude a pure computation (archiefactiedatum = closure + procestermijn + bewaartermijn under termijn) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `archive.afleidingswijze` set to `termijn` and `archive.procestermijn` set to `P2Y` and `bewaartermijn` `P5Y`
- **AND** an object is closed on `2026-01-01`
- **WHEN** the system calculates the archiefactiedatum
- **THEN** the brondatum MUST be `2028-01-01` (closure + procestermijn)
- **AND** `archiefactiedatum` MUST be `2033-01-01` (brondatum + bewaartermijn)

#### Scenario: Recalculate when source property changes
@e2e exclude a server-side rule (archiefactiedatum recalculated and audited when the source property changes on save) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with `archive.afleidingswijze` `eigenschap` pointing to `vervaldatum`
- **AND** current `archiefactiedatum` is `2038-06-15`
- **WHEN** the `vervaldatum` property is updated to `2030-12-31`
- **THEN** `archiefactiedatum` MUST be recalculated to `2040-12-31`
- **AND** an audit trail entry MUST be created recording the change

### Requirement: The system MUST generate destruction lists via a background job
Objects past their `archiefactiedatum` with `archiefnominatie` `vernietigen` MUST be automatically identified and grouped into destruction lists.

#### Scenario: DestructionCheckJob generates a destruction list
@e2e exclude a background job (DestructionCheckJob builds a destruction list and notifies archivaris) with no screen of its own; asserted by PHPUnit
- **GIVEN** 15 objects have `archiefactiedatum` before today and `archiefnominatie` set to `vernietigen` and `archiefstatus` `nog_te_archiveren`
- **WHEN** the `DestructionCheckJob` (TimedJob) runs on its configured schedule
- **THEN** a destruction list MUST be created as a register object containing:
  - References (UUIDs) to all 15 eligible objects
  - Status `in_review`
  - For each object: title, schema, register, UUID, archiefactiedatum, classificatie
- **AND** an INotification MUST be sent to users in the `archivaris` Nextcloud group

#### Scenario: Objects already on a pending destruction list are excluded
@e2e exclude a background job (DestructionCheckJob skips objects already on an in_review list) with no screen of its own; asserted by PHPUnit
- **GIVEN** 10 objects are eligible for destruction
- **AND** 8 of them already appear on an existing destruction list with status `in_review`
- **WHEN** the `DestructionCheckJob` runs
- **THEN** only the 2 new objects MUST be added to a new destruction list

#### Scenario: Configurable destruction check interval
@e2e exclude a background job registration (DestructionCheckJob interval from retention.destructionCheckInterval) with no screen of its own; asserted by PHPUnit
- **GIVEN** the admin sets `retention.destructionCheckInterval` to `604800` (weekly in seconds)
- **WHEN** the `DestructionCheckJob` is registered
- **THEN** it MUST run at the configured interval instead of the default daily interval

#### Scenario: Soft-deleted objects included in destruction lists
@e2e exclude a background job (DestructionCheckJob includes soft-deleted objects marked softDeleted) with no screen of its own; asserted by PHPUnit
- **GIVEN** 3 eligible objects have been soft-deleted (have `deleted` field set)
- **WHEN** the `DestructionCheckJob` generates a destruction list
- **THEN** soft-deleted objects MUST be included and marked as `softDeleted: true` in the list

### Requirement: Destruction MUST follow a multi-step approval workflow
Destruction lists MUST be reviewed and approved by authorized users before objects are permanently deleted, per Archiefbesluit 1995 Articles 6-8.

#### Scenario: Approve entire destruction list
- **GIVEN** a destruction list with 15 objects and status `in_review`
- **WHEN** a user in the `archivaris` group approves the list via `POST /api/retention/destruction-lists/{id}/approve`
- **THEN** the status MUST change to `approved`
- **AND** a `DestructionExecutionJob` (QueuedJob) MUST be queued to process the destruction
- **AND** an audit trail entry MUST be created with action `archival.destruction_approved`
- @e2e exclude covered by tests/Unit/Controller/RetentionControllerDestructionListGoldenTest.php::testDestructionListActionMatchesTheRecording (phpunit; case 'approve: plain in review': status approved, DestructionExecutionJob queued with the list uuid, archival.destruction_approved audit naming the approver)

#### Scenario: Partially reject destruction list
@e2e exclude no screen exists yet for excluding single entries from a destruction list; the Archival page approves or rejects whole lists only, partial approval is asserted by PHPUnit
- **GIVEN** a destruction list with 15 objects
- **WHEN** the archivist excludes 3 objects (with reasons) and approves the remaining 12
- **THEN** only the 12 approved objects MUST be queued for destruction
- **AND** the 3 excluded objects MUST have `archiefactiedatum` extended by the configured extension period (default: `P1Y`)
- **AND** each exclusion reason MUST be recorded in the destruction list object

#### Scenario: Reject entire destruction list
- **GIVEN** a destruction list with 15 objects
- **WHEN** the archivist rejects the list with a reason via `POST /api/retention/destruction-lists/{id}/reject`
- **THEN** no objects MUST be destroyed
- **AND** the status MUST change to `rejected`
- **AND** all objects MUST have `archiefactiedatum` extended by the configured extension period
- @e2e exclude covered by tests/Unit/Controller/RetentionControllerDestructionListGoldenTest.php::testDestructionListActionMatchesTheRecording (phpunit; case 'reject: objects extended': status rejected with reason, every object's archiefactiedatum extended, no job queued) and tests/Unit/Service/Archival/DestructionServiceTest.php::testRejectList (phpunit)

#### Scenario: Two-step approval for sensitive schemas
- **GIVEN** a schema with `archive.requireDualApproval` set to `true`
- **AND** a destruction list contains objects from this schema
- **WHEN** the first archivist approves
- **THEN** the status MUST change to `awaiting_second_approval`
- **AND** a different archivist MUST provide second approval before destruction proceeds
- @e2e exclude covered by tests/Unit/Controller/RetentionControllerDestructionListGoldenTest.php::testDestructionListActionMatchesTheRecording (phpunit; cases 'approve: dual approval first step' -> awaiting_second_approval, 'approve: second approval by first approver' refused, 'approve: second approval by another archivist' -> approved)

#### Scenario: Destruction execution processes objects in batches
@e2e exclude a background job (DestructionExecutionJob destroys in batches and audits archival.destroyed) with no screen of its own; asserted by PHPUnit
- **GIVEN** an approved destruction list with 200 objects
- **WHEN** the `DestructionExecutionJob` runs
- **THEN** objects MUST be destroyed in batches of the configured size (default: 50)
- **AND** each destroyed object MUST have an audit trail entry with action `archival.destroyed` referencing the destruction list UUID
- **AND** the destruction list status MUST change to `executed` when all objects are processed

### Requirement: The system MUST generate destruction certificates
After a destruction list is fully executed, the system MUST produce a destruction certificate (verklaring van vernietiging) as an immutable register object.

#### Scenario: Generate destruction certificate after execution
@e2e exclude a background job (DestructionExecutionJob writes an immutable destruction certificate) with no screen of its own; asserted by PHPUnit
- **GIVEN** a destruction list has been fully executed (all objects destroyed)
- **WHEN** the `DestructionExecutionJob` completes
- **THEN** a destruction certificate MUST be created as a register object containing:
  - Date of destruction
  - Approving archivist(s) user IDs
  - Count of destroyed objects grouped by schema and classificatie
  - Reference to the selectielijst used
  - Reference to the destruction list object
- **AND** the certificate object MUST be stored in the archival register
- **AND** the certificate MUST NOT be deletable (protected by `immutable: true` flag)

### Requirement: The system MUST support legal holds (bevriezing)
Objects under legal hold MUST be exempt from all destruction processes regardless of their archiefactiedatum or archiefnominatie.

#### Scenario: Place legal hold on an object
@e2e exclude an HTTP contract (POST /api/retention/legal-holds sets retention.legalHold); no screen exists yet for placing a legal hold, the Archival page only lists and releases them
- **GIVEN** an object eligible for destruction
- **WHEN** an authorized user places a legal hold via `POST /api/retention/legal-holds` with `objectId`, `reason`
- **THEN** the object's `retention.legalHold` MUST be set to `{ active: true, reason: "<reason>", placedBy: "<userId>", placedDate: "<timestamp>" }`
- **AND** the object MUST be excluded from all destruction lists
- **AND** an audit trail entry MUST be created with action `archival.legal_hold_placed`

#### Scenario: Legal hold prevents destruction at execution time
@e2e exclude a background job (DestructionExecutionJob skips an object placed under legal hold after approval) with no screen of its own; asserted by PHPUnit
- **GIVEN** a destruction list containing object X
- **AND** a legal hold is placed on object X after the list was approved but before execution
- **WHEN** the `DestructionExecutionJob` processes object X
- **THEN** object X MUST be skipped (not destroyed)
- **AND** the archivist MUST be notified that 1 object was excluded due to legal hold

#### Scenario: Release legal hold
- **GIVEN** an object with an active legal hold
- **WHEN** an authorized user releases the hold via `DELETE /api/retention/legal-holds/{id}` with `reason`
- **THEN** `retention.legalHold.active` MUST be set to `false`
- **AND** the hold MUST be moved to `retention.legalHold.history[]` with release metadata
- **AND** the object MUST become eligible for destruction again if archiefactiedatum has passed
- **AND** an audit trail entry MUST be created with action `archival.legal_hold_released`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\RetentionServiceTest::testReleaseLegalHold

#### Scenario: Bulk legal hold on schema
@e2e exclude an HTTP contract (POST /api/retention/legal-holds/bulk queued per schema); no screen exists yet for a bulk legal hold on a schema
- **GIVEN** a schema containing 200 objects
- **WHEN** an authorized user places a legal hold on all objects in the schema via `POST /api/retention/legal-holds/bulk` with `schemaId`, `reason`
- **THEN** all 200 objects MUST receive a legal hold
- **AND** the operation MUST be executed via QueuedJob to avoid timeouts
- **AND** a summary audit trail entry MUST be created

### Requirement: The system MUST send pre-destruction notifications
Objects approaching their archiefactiedatum MUST trigger notifications to give stakeholders time to review, extend retention, or apply legal holds.

#### Scenario: Send notification 30 days before archiefactiedatum
@e2e exclude a background job (DestructionCheckJob sends a deduplicated INotification notificationLeadDays ahead) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with `archiefactiedatum` 30 days from today and `archiefnominatie` `vernietigen`
- **AND** the notification lead time is configured to 30 days via `retention.notificationLeadDays`
- **WHEN** the `DestructionCheckJob` runs its notification check
- **THEN** an INotification MUST be sent to users in the `archivaris` group
- **AND** the notification MUST include: object title, schema name, archiefactiedatum, classificatie
- **AND** the notification MUST NOT be sent again for the same object (deduplicated)

#### Scenario: Notification for bewaren objects approaching transfer date
@e2e exclude a background job (DestructionCheckJob notification flags bewaren objects for e-Depot transfer) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with `archiefnominatie` `bewaren` and `archiefactiedatum` within the notification lead period
- **WHEN** the notification check runs
- **THEN** the notification MUST indicate the object requires e-Depot transfer (not destruction)

### Requirement: Retention settings MUST be configurable via API
Administrators MUST be able to configure retention-related settings through the existing settings API.

#### Scenario: Get retention archival settings
@e2e exclude an HTTP contract (archival fields of GET /api/settings/retention); no screen exists yet for destruction interval, batch size or archival registers
- **WHEN** an admin calls `GET /api/settings/retention`
- **THEN** the response MUST include:
  - `destructionCheckInterval`: interval in seconds (default: 86400)
  - `notificationLeadDays`: days before archiefactiedatum to notify (default: 30)
  - `defaultExtensionPeriod`: ISO 8601 duration for rejected objects (default: P1Y)
  - `destructionBatchSize`: objects per batch in execution job (default: 50)
  - `selectielijstRegister`: UUID of the register used for selectielijst objects
  - `selectielijstSchema`: UUID of the schema used for selectielijst objects
  - `destructionListRegister`: UUID of the register for destruction lists
  - `destructionListSchema`: UUID of the schema for destruction lists
  - `archivalRegister`: UUID of the register for certificates

#### Scenario: Update retention archival settings
@e2e exclude an HTTP contract (PUT /api/settings/retention persists archival fields and reschedules DestructionCheckJob); no screen exists yet for those fields
- **GIVEN** an admin with appropriate permissions
- **WHEN** they call `PUT /api/settings/retention` with updated values
- **THEN** the settings MUST be persisted in app configuration
- **AND** the DestructionCheckJob interval MUST be updated if `destructionCheckInterval` changed

### Requirement: The hourly log cleanup job MUST enforce the configured search trail retention

`LogCleanUpTask` runs hourly and MUST enforce `searchTrailRetention` (milliseconds, default `2592000000`, 30 days) on the search trail table, alongside the audit trail sweep it already performs. Search trail rows are inserted without an expiry, so the job MUST first stamp `expires` = `created` + retention on rows that have none, and then delete the rows whose `expires` has passed. The two sweeps MUST be independent: a failure in one MUST be logged and MUST NOT prevent the other from running, and each MUST log its own outcome. Before this requirement the setting was echoed to the admin UI and enforced by nothing; the only caller of the sweep was a manual admin endpoint.

#### Scenario: Search trails past retention are deleted by the hourly job @e2e exclude hourly background job with no UI, covered by tests/Unit/BackgroundJob/LogCleanUpTaskTest.php
@e2e exclude a background job (LogCleanUpTask stamps and deletes expired search trails) with no screen of its own; asserted by LogCleanUpTaskTest
- **GIVEN** `searchTrailRetention` is configured, or left at its default
- **AND** search trail rows exist whose `created` plus the retention lies in the past
- **WHEN** `LogCleanUpTask` runs
- **THEN** rows without an `expires` are stamped `created` + retention
- **AND** rows whose `expires` has passed are deleted
- **AND** the job logs the outcome of the search trail sweep separately from the audit trail sweep

#### Scenario: A failing audit sweep does not skip the search trail sweep @e2e exclude hourly background job with no UI, covered by tests/Unit/BackgroundJob/LogCleanUpTaskTest.php
@e2e exclude a background job (LogCleanUpTask runs both sweeps independently) with no screen of its own; asserted by LogCleanUpTaskTest
- **GIVEN** the audit trail sweep throws
- **WHEN** `LogCleanUpTask` runs
- **THEN** the error is logged
- **AND** the search trail sweep still runs, and a throwing search trail sweep likewise leaves the audit sweep's outcome intact

#### Scenario: A non-positive retention keeps search trails @e2e exclude hourly background job with no UI, covered by tests/Unit/BackgroundJob/LogCleanUpTaskTest.php
@e2e exclude a background job (LogCleanUpTask leaves search trails alone at non-positive retention) with no screen of its own; asserted by LogCleanUpTaskTest
- **GIVEN** `searchTrailRetention` is `0` or negative
- **WHEN** `LogCleanUpTask` runs
- **THEN** no expiry is stamped and nothing is deleted from the search trail table

### Requirement: Cascading destruction MUST respect referential integrity
When an object is destroyed via an approved destruction list, the system MUST evaluate related objects according to the existing referential integrity cascade rules.

#### Scenario: CASCADE destruction to child objects
@e2e exclude a background job (DestructionExecutionJob cascades destruction to onDelete CASCADE children) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema property referencing another schema with `onDelete: CASCADE`
- **AND** a parent object is on an approved destruction list
- **WHEN** the parent is destroyed
- **THEN** all child objects MUST also be destroyed
- **AND** each cascaded destruction MUST produce an audit trail entry with action `archival.cascade_destroyed`

#### Scenario: RESTRICT prevents destruction
@e2e exclude no screen exists yet for the entries of a destruction list, where the RESTRICT warning would show; the Archival page lists whole lists only
- **GIVEN** an object references another object with `onDelete: RESTRICT`
- **WHEN** the referenced object appears on a destruction list
- **THEN** the destruction list MUST flag the object with a warning about RESTRICT references
- **AND** the archivist MUST resolve the reference before approving

#### Scenario: Legal hold on child blocks parent destruction
@e2e exclude a background job (DestructionExecutionJob halts a parent whose CASCADE child is on legal hold) with no screen of its own; asserted by PHPUnit
- **GIVEN** a parent object approved for destruction
- **AND** a child object (via CASCADE relationship) has an active legal hold
- **WHEN** the DestructionExecutionJob processes the parent
- **THEN** destruction of the parent MUST be halted
- **AND** the archivist MUST be notified about the blocked destruction

### Requirement: Retention configuration and rebase administration API
The system SHALL expose an admin-gated API for reading and writing retention settings and
for recalculating deletion times across the corpus. `ConfigurationSettingsController`
provides `getRetentionSettings` (delegating to `SettingsService::getRetentionSettingsOnly()`)
and `updateRetentionSettings` (delegating to `updateRetentionSettingsOnly()`).
`SettingsController::rebase` recalculates deletion times for all objects and logs from the
current retention settings and assigns default owners/organisations to objects that lack
them.

#### Scenario: Read retention settings
- **WHEN** `getRetentionSettings` is called
- **THEN** it MUST return the retention settings from `SettingsService::getRetentionSettingsOnly()`
- @e2e exclude an HTTP route with no screen of its own; asserted by phpunit:Controller\Settings\ConfigurationSettingsControllerTest::testGetSettingsSuccess with data set "retention" (200 with exactly what SettingsService::getRetentionSettingsOnly() returned)

#### Scenario: Update retention settings
- **GIVEN** an admin posts updated retention values
- **WHEN** `updateRetentionSettings` runs
- **THEN** it MUST persist them via `SettingsService::updateRetentionSettingsOnly()` and return the result
- @e2e exclude covered by tests/Unit/Service/SettingsServiceTest.php::testUpdateRetentionSettingsOnly (phpunit)

#### Scenario: Rebase recalculates deletion times
@e2e exclude a PHP controller call (SettingsController::rebase delegates to SettingsService::rebase and maps failure to HTTP 500) with no screen of its own; asserted by PHPUnit
- **GIVEN** retention settings have changed
- **WHEN** `SettingsController::rebase` runs
- **THEN** it MUST delegate to `SettingsService::rebase()` to recompute object/log deletion times
- **AND** a service failure MUST surface as HTTP 500 with an `error` field

### Requirement: The system MUST run a daily AVG / GDPR retention pass driven by per-activity bewaartermijn

A `TimedJob` (`AvgRetentionJob`, 24-hour interval) MUST invoke `AvgRetentionService::runRetentionPass()` which walks every published `Verwerkingsactiviteit` catalog row, computes a bewaartermijn cut-off per activity, finds audit-trail objects whose **latest** `created` timestamp predates the cut-off, and soft-deletes them. This is distinct from the Archiefwet destruction-list workflow: it operates on the audit-trail's `processing_activity_id` column, not on `archiefactiedatum`, and serves GDPR Article 5(1)(e) (storage limitation).

#### Scenario: Daily job runs the retention pass unless disabled
@e2e exclude a background job (AvgRetentionJob runs the pass with avg_retention_dry_run and logs the summary) with no screen of its own; asserted by PHPUnit

- **GIVEN** the app-config key `avg_retention_enabled` is unset or `true`
- **WHEN** the `AvgRetentionJob` (24-hour `TimedJob`) fires
- **THEN** it MUST call `AvgRetentionService::runRetentionPass()` with the `dryRun` flag read from app-config key `avg_retention_dry_run` (default `false`)
- **AND** it MUST log an info entry with `evaluatedActivities`, `skippedActivities`, `objectsErased`, and the resolved `dryRun` flag
- **AND** any `\Throwable` raised by the service MUST be caught and logged at `error` level without re-throwing

#### Scenario: Disable toggle short-circuits the job
@e2e exclude a background job (AvgRetentionJob returns early when avg_retention_enabled is false) with no screen of its own; asserted by PHPUnit

- **GIVEN** the app-config key `avg_retention_enabled` is the string `"false"` (or any value parsed as boolean `false` by `FILTER_VALIDATE_BOOLEAN`)
- **WHEN** the `AvgRetentionJob` fires
- **THEN** the job MUST log an info entry indicating retention is disabled
- **AND** it MUST return without invoking the service

#### Scenario: Pass evaluates only published activities
@e2e exclude a PHP service call (runRetentionPass iterates only published Verwerkingsactiviteit rows) with no screen of its own; asserted by PHPUnit

- **GIVEN** the catalog contains two `Verwerkingsactiviteit` rows with `status='published'` and one with `status='draft'`
- **WHEN** `runRetentionPass(dryRun: false)` is invoked
- **THEN** the service MUST iterate exactly the two published activities (via `VerwerkingsactiviteitMapper::findAll(status: 'published')`)
- **AND** the summary's `evaluatedActivities` MUST equal the number of activities that produced a per-activity result, and `skippedActivities` MUST equal the number that returned `null`

#### Scenario: Activity without bewaartermijn is skipped
@e2e exclude a PHP service call (processActivity skips an activity without bewaartermijn) with no screen of its own; asserted by PHPUnit

- **GIVEN** a published activity whose `bewaartermijn` is null or the empty string
- **WHEN** `processActivity()` is invoked for that activity
- **THEN** the method MUST return `null` and the activity MUST NOT contribute to `perActivity`
- **AND** the summary's `skippedActivities` counter MUST be incremented by 1

#### Scenario: Activity with unparseable bewaartermijn is skipped with a warning
@e2e exclude a PHP service call (computeCutoff returns null and logs on an unparseable bewaartermijn) with no screen of its own; asserted by PHPUnit

- **GIVEN** a published activity whose `bewaartermijn` is a string that is not a valid ISO-8601 duration (e.g. `"10 years"` instead of `"P10Y"`)
- **WHEN** `computeCutoff()` attempts `new DateInterval($duration)` and catches the resulting `\Exception`
- **THEN** `computeCutoff()` MUST return `null`
- **AND** `processActivity()` MUST log a warning `[AVG retention] Unparseable bewaartermijn — skipping activity` carrying the activity uuid and the offending value
- **AND** the activity MUST be reported under `skippedActivities`

#### Scenario: Cut-off is computed as now-minus-bewaartermijn

- **GIVEN** the current reference time is `2026-05-24T00:00:00Z` and bewaartermijn is `"P10Y"`
- **WHEN** `computeCutoff()` runs
- **THEN** the returned cut-off `DateTime` MUST equal `2016-05-24T00:00:00Z`
- **AND** it MUST be returned in ISO-8601 form (`format('c')`) within the per-activity summary's `cutoff` field
- @e2e exclude covered by tests/Unit/Service/AvgRetentionCutoffTest.php::testTenYearsBackFromTheReferenceTime and tests/Unit/Service/AvgRetentionCutoffTest.php::testTheSummaryCarriesTheCutoffInIsoForm (phpunit)

#### Scenario: Overdue candidates are those whose newest audit row predates the cut-off
@e2e exclude a PHP service call (findOverdueObjectsForActivity HAVING MAX(created) < cutoff) with no screen of its own; asserted by PHPUnit

- **GIVEN** an activity uuid `act-1` with cut-off `2016-05-24`
- **AND** the `openregister_audit_trails` table contains rows for object A (latest `created` = `2015-12-01`) and object B (latest `created` = `2020-03-15`), both tagged `processing_activity_id='act-1'`
- **WHEN** `findOverdueObjectsForActivity('act-1', cutoff)` runs
- **THEN** the SQL MUST `GROUP BY object, object_uuid, register, schema` and apply `HAVING MAX(created) < :cutoff`
- **AND** object A MUST be returned and object B MUST NOT
- **AND** each returned row MUST carry `object` (int), `object_uuid` (string|null), `register` (int|null), `schema` (int|null)

#### Scenario: SQL failure during enumeration is contained per activity
@e2e exclude a PHP service call (findOverdueObjectsForActivity returns [] and logs on a SQL failure) with no screen of its own; asserted by PHPUnit

- **GIVEN** the query builder for an activity uuid throws a `\Throwable`
- **WHEN** `findOverdueObjectsForActivity()` catches it
- **THEN** the method MUST log a warning `[AVG retention] Failed to enumerate overdue objects for activity` with the activity uuid and the error message
- **AND** the method MUST return `[]` so the retention pass continues with the next activity

#### Scenario: Erasure is a soft-delete carrying the activity attribution
@e2e exclude a PHP service call (erasePastRetention soft-deletes with avg-bewaartermijn attribution) with no screen of its own; asserted by PHPUnit

- **GIVEN** `processActivity()` resolves three candidate rows and `dryRun=false`
- **WHEN** `erasePastRetention()` runs
- **THEN** for each candidate the loader MUST call `MagicMapper::find($uuidOrIntId, _rbac: false, _multitenancy: false)`
- **AND** each loaded `ObjectEntity` MUST have its `deleted` field set to an array `{ deletedBy: 'system', deletedAt: <ISO 8601 ATOM>, reason: 'avg-bewaartermijn', activityUuid: <activity uuid>, bewaartermijn: <activity bewaartermijn> }`
- **AND** the same `ObjectEntity` MUST have its `processingActivityId` set to the owning activity's uuid before being passed to `objectMapper->update()`
- **AND** the per-activity `erased` count MUST equal the number of successful `update()` calls; failures MUST be logged at warning level and MUST NOT abort the loop

#### Scenario: Dry run reports candidates without writing
@e2e exclude a PHP service call (runRetentionPass dryRun reports matches without erasing) with no screen of its own; asserted by PHPUnit

- **GIVEN** `runRetentionPass(dryRun: true)` is invoked with two overdue candidates for an activity
- **WHEN** `processActivity()` runs
- **THEN** `erasePastRetention()` MUST NOT be called
- **AND** the per-activity entry MUST report `matchedObjects=2`, `erased=0`
- **AND** the summary's `dryRun` field MUST be `true`

#### Scenario: Candidate loader prefers UUID over int id
@e2e exclude a PHP service call (loadCandidate finds by object_uuid before int id) with no screen of its own; asserted by PHPUnit

- **GIVEN** a candidate row with both `object_uuid='abc-123'` and `object=42`
- **WHEN** `loadCandidate()` runs
- **THEN** it MUST call `objectMapper->find('abc-123', ...)` (uuid wins)

#### Scenario: Candidate loader falls back to int id when uuid is empty
@e2e exclude a PHP service call (loadCandidate falls back to the int id) with no screen of its own; asserted by PHPUnit

- **GIVEN** a candidate row with `object_uuid=null` and `object=42`
- **WHEN** `loadCandidate()` runs
- **THEN** it MUST call `objectMapper->find(42, ...)`

#### Scenario: Candidate that no longer exists is skipped silently
@e2e exclude a PHP service call (loadCandidate returns null on DoesNotExistException) with no screen of its own; asserted by PHPUnit

- **GIVEN** `objectMapper->find()` raises `DoesNotExistException` for a candidate (e.g. already hard-deleted)
- **WHEN** `loadCandidate()` catches it
- **THEN** the method MUST return `null` without logging
- **AND** the candidate MUST NOT count toward `erased`

### Requirement: The retention settings handler MUST expose app metadata and normalise mixed-type toggle values

`ObjectRetentionHandler` is the back-end handler for the Retention/Object/Archival settings sections. Beyond the read/write methods already covered by the settings retrofit, it MUST provide a version-info endpoint backing the settings UI's "About" panel and MUST coerce mixed-type boolean inputs from stored JSON (strings, ints, native booleans) to PHP `bool`.

#### Scenario: Version info reports app name and version
@e2e exclude a PHP service call (ObjectRetentionHandler::getVersionInfoOnly return shape and RuntimeException wrap) with no screen of its own; asserted by PHPUnit

- **WHEN** `ObjectRetentionHandler::getVersionInfoOnly()` is called
- **THEN** the method MUST return an array containing exactly `appName` = `"Open Register"` and `appVersion` = `"0.2.3"`
- **AND** any thrown `Exception` MUST be re-thrown as `\RuntimeException` with the prefix `Failed to retrieve version information:`

#### Scenario: Native booleans pass through unchanged
@e2e exclude a PHP service call (convertToBoolean passes native booleans through) with no screen of its own; asserted by PHPUnit

- **GIVEN** the input value is the PHP boolean `true` (resp. `false`)
- **WHEN** `convertToBoolean()` is called
- **THEN** it MUST return `true` (resp. `false`) without further processing

#### Scenario: Truthy strings normalise to true
@e2e exclude a PHP service call (convertToBoolean maps true/1/yes/on strings) with no screen of its own; asserted by PHPUnit

- **GIVEN** the input value is the string `"true"`, `"1"`, `"yes"`, or `"on"` (case-insensitive)
- **WHEN** `convertToBoolean()` is called
- **THEN** it MUST return `true`
- **AND** any other string (e.g. `"false"`, `"no"`, `"random"`) MUST return `false`

#### Scenario: Numeric values use C-style zero/non-zero semantics
@e2e exclude a PHP service call (convertToBoolean int-cast zero/non-zero semantics) with no screen of its own; asserted by PHPUnit

- **GIVEN** the input value is the int `0`, `1`, `42`, or the float `0.0`
- **WHEN** `convertToBoolean()` is called
- **THEN** the method MUST return `false` for `0` / `0.0` and `true` for any non-zero numeric value
- **AND** the comparison MUST use `(int) $value !== 0` (so the float `0.5` casts to int `0` and returns `false`)

#### Scenario: convertToBoolean drives audit/search-trail toggle parsing
@e2e exclude a PHP service call (getRetentionSettingsOnly coerces stored toggle values to bool) with no screen of its own; asserted by PHPUnit

- **GIVEN** the stored `retention` JSON blob contains `auditTrailsEnabled: "true"` and `searchTrailsEnabled: 1`
- **WHEN** `getRetentionSettingsOnly()` decodes the blob
- **THEN** both flags MUST be returned as PHP boolean `true` (via `convertToBoolean()`), not as the raw string/int — so downstream callers can rely on strict `=== true` checks

### Requirement: A selectielijst URL resolves to its code and name

`GET /api/archival/selectielijst/resolve?url=` SHALL answer the code (`volledigNummer`) and name (`naam`) of a VNG Selectielijst result or process type URL, read once and then from the cache. It SHALL fetch only https URLs on an allowed selectielijst host and SHALL answer 400 for any other URL without a request. When the row cannot be read it SHALL answer 404, so the caller can fall back.

#### Scenario: a Woo result type's class
- **GIVEN** the URL of selectielijst result 6.1 "Ingewilligd"
- **WHEN** a page asks to resolve it twice
- **THEN** both answers SHALL be `{code: "6.1", name: "Ingewilligd"}` and the list SHALL be read once
- @e2e exclude a lookup with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Archival\SelectielijstReferenceResolverTest::testAFetchedRowIsReducedAndCached and ::testACachedRowIsReturnedWithoutAFetch (the first answer is fetched, reduced to code and name and cached, the second is served from the cache; seen red with the cache write removed), the answer by SelectielijstReferenceControllerTest::testAnswersRefusesAndNotFound

#### Scenario: another host
- **GIVEN** a URL on another host
- **WHEN** a page asks to resolve it
- **THEN** the answer SHALL be 400 and nothing SHALL be fetched
- @e2e exclude a lookup with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Archival\SelectielijstReferenceResolverTest::testAnUnresolvableUrlIsNotFetched (seen red with every URL treated as resolvable) and SelectielijstReferenceControllerTest::testAnswersRefusesAndNotFound (400)

### Requirement: OpenRegister ships a register for destruction lists

OpenRegister SHALL ship a `destruction-lists` register with a `destructionList` schema whose status covers every state a destruction list passes (`in_review`, `awaiting_second_approval`, `approved`, `rejected`, `completed`) and whose entries carry the reviewer, assignment moment, disposal date, classification and decision the review reads. A repair step SHALL import it under its own configuration id, version-gated, so an administrator (or an example set) can name it in the `archival` setting.

#### Scenario: The register is there after an upgrade
@e2e exclude a migration rule (repair step imports the destruction-lists register and destructionList schema) with no screen of its own; asserted by PHPUnit
- **WHEN** OpenRegister's repair steps run
- **THEN** the `destruction-lists` register with the `destructionList` schema SHALL exist

### Requirement: Anonymising is an archival action a result type can choose (REQ-AAO-001)

`anonymiseren` SHALL be an archival action beside keeping, keeping
permanently and destroying. A nomination SHALL be able to derive it, a
destruction list SHALL be able to carry an entry nominated for it, and a
reviewer SHALL be able to answer an entry with it, recorded in the same
decision history as destroy, retain and transfer. A declared outcome, such
as a result type, SHALL be able to name it, so the choice is made in
configuration once rather than by a person per record.

#### Scenario: a result type says anonymise, and the pass does it
@e2e exclude a background job (retention pass nominates anonymiseren from a result type) with no screen of its own; asserted by PHPUnit

- **GIVEN** a result type naming `anonymiseren` and records reaching their archiefactiedatum under it
- **WHEN** the retention pass runs
- **THEN** those records are nominated for anonymising, not for destruction

#### Scenario: a reviewer may answer with it
@e2e exclude no screen exists yet for per-entry review decisions, the Archival page approves or rejects whole lists only; the anonymise decision is POST /api/archival/destruction-lists/{id}/entries/{entryId}/decision

- **GIVEN** a destruction list entry
- **WHEN** the reviewer answers anonymise with a reason
- **THEN** the decision history records the answer, the reviewer and the reason

#### Scenario: an unknown action is still refused
@e2e exclude a server-side validation (a declaration naming an unknown archival action is refused at save) with no screen of its own; asserted by PHPUnit

- **GIVEN** a declaration naming an action outside the vocabulary
- **WHEN** it is saved
- **THEN** the save fails naming the action

### Requirement: A schema declares how it is anonymised (REQ-AAO-002)

A schema MAY declare an anonymisation profile naming, per property, one
treatment: remove the value, replace it with a fixed value, replace it with
a stable pseudonym, or generalise it to a declared coarser form. A stable
pseudonym SHALL be reproducible for the same source value within the
instance, so anonymised rows stay joinable without identifying anybody. A
profile naming a property the schema does not declare SHALL be refused at
schema save, and anonymising a record whose schema declares no profile SHALL
be refused naming the schema.

#### Scenario: a schema that archives through the archive block declares its profile there
@e2e exclude a server-side rule (archive.anonymisation profile applied, and a profile declared in both places refused at schema save) with no screen of its own; asserted by PHPUnit

- **GIVEN** pipelinq's schema `client`, which archives through its `archive` block and declares `archive.anonymisation` removing the name and the emails
- **WHEN** a client whose destruction list entry is answered with anonymise is processed
- **THEN** the name and the emails are removed and the client record remains
- **AND** a schema declaring a profile in both `archive` and `x-openregister-archival` is refused at save naming both

#### Scenario: the statistics survive the person leaving
@e2e exclude a pure data rule (anonymisation profile generalises birthDate and postcode and removes the name) with no screen of its own; asserted by PHPUnit

- **GIVEN** a profile generalising `birthDate` to a year and `postcode` to its district, and removing the name
- **WHEN** a record is anonymised
- **THEN** the year and the district remain
- **AND** the name is gone

#### Scenario: two records of one person stay joinable
@e2e exclude a pure data rule (stable pseudonym reproducible per instance) with no screen of its own; asserted by PHPUnit

- **GIVEN** a profile replacing an identifier with a stable pseudonym, and two records holding the same identifier
- **WHEN** both are anonymised
- **THEN** both hold the same pseudonym
- **AND** the original identifier is absent from both

#### Scenario: a schema without a profile is not guessed at
@e2e exclude a server-side rule (anonymising a record whose schema has no profile is refused naming the schema) with no screen of its own; asserted by PHPUnit

- **GIVEN** a record whose schema declares no anonymisation profile
- **WHEN** anonymising is attempted
- **THEN** it is refused naming the schema

### Requirement: Anonymising reaches every derived copy, or does nothing (REQ-AAO-003)

Anonymising SHALL update the record, the search index, the history
projection and every derived copy of the affected values in one act. If any
of them cannot be reached, the act SHALL fail as a whole and the record
SHALL be left unchanged. A record under a legal hold SHALL NOT be
anonymised, and the refusal SHALL name the hold.

#### Scenario: the name is not findable afterwards
@e2e exclude a server-side rule (anonymised values removed from the search index) with no screen of its own; asserted by PHPUnit

- **GIVEN** an anonymised record whose name property was removed
- **WHEN** the search index is queried for that name
- **THEN** the record is not returned

#### Scenario: the history does not keep what the record dropped
@e2e exclude a server-side rule (anonymised values removed from the history projection) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same record, which formerly held the name in a projected property
- **WHEN** the history projection is read
- **THEN** the former value is absent

#### Scenario: a legal hold stops it
@e2e exclude a background job (retention pass skips a record under legal hold, naming the hold) with no screen of its own; asserted by PHPUnit

- **GIVEN** a record nominated for anonymising and under a legal hold
- **WHEN** the pass runs
- **THEN** the record is skipped and the reason names the hold

#### Scenario: nothing is half done
@e2e exclude a server-side rule (anonymising is all-or-nothing across record and derived copies) with no screen of its own; asserted by PHPUnit

- **GIVEN** a derived copy that cannot be reached
- **WHEN** anonymising is attempted
- **THEN** the act fails and the record is unchanged

### Requirement: An anonymisation reports what it removed and what it kept (REQ-AAO-004)

Every anonymisation SHALL produce a record naming the properties it changed,
the treatment applied to each, and the properties it deliberately kept, with
the actor or the pass that ran it and the decision that authorised it. The
record SHALL be readable from the object and from the run afterwards.

#### Scenario: an auditor can see what is still in there
@e2e exclude an HTTP contract (the anonymisation record read from the object); no screen exists yet for anonymisation records

- **GIVEN** an anonymised record
- **WHEN** its anonymisation record is read
- **THEN** it lists the changed properties with their treatments and the properties that were kept

#### Scenario: the run collects its records
@e2e exclude an HTTP contract (a retention run lists its anonymisation records); no screen exists yet for retention runs

- **GIVEN** a retention pass that anonymised forty records
- **WHEN** the run is read
- **THEN** each record's anonymisation is reachable from it

### Requirement: A frozen record cannot be deleted

OpenRegister SHALL refuse to delete an object that carries the `@self.frozen`
marker, on every delete path that dispatches the object deleting event,
including bulk and cascade deletes, with a message naming who froze it and
when. Unfreezing it SHALL make it deletable again.

#### Scenario: an account manager's locked client stays

- **GIVEN** an account manager who froze client "Bakkerij Jansen" through `POST /api/objects/pipelinq/client/{id}/freeze`
- **WHEN** a colleague calls `DELETE /api/objects/pipelinq/client/{id}`
- **THEN** the delete is refused with a message naming the account manager and the date
- **AND** after `DELETE .../{id}/freeze`, the same delete succeeds
- @e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

### Requirement: A schema teardown refuses kept rows unless forced on the command line

`SchemaDeletionService::cascadeDeleteSchema()`, reached by
`DELETE /api/schemas/{id}?deleteObjects=true` and
`occ openregister:schemas:prune-retired`, SHALL read every row of the schema's
magic tables first and SHALL refuse before any row is touched when a row is
frozen, archived or locked, whoever holds the lock. A magic table that outlives
its register and still holds rows SHALL refuse too, because nothing can say its
rows are not frozen. The HTTP route SHALL answer 409 for a frozen or archived
row and for such a table, and 423 for a locked row, and SHALL offer no override.

An admin SHALL lift the refusal only with
`occ openregister:schemas:prune-retired --force-kept-rows`, which also needs
`--force` and `--apply`. `--force` and `--force-archival` SHALL NOT lift it. The
command SHALL report kept rows before it unlinks the schema from a register.

A forced teardown that removes kept rows, or the objects of an archival schema,
SHALL write one `schema.teardown_forced` audit entry inside the teardown's
transaction, naming the schema, the number of kept rows and whether the schema
is archival, with `occ` as the actor. The per-object `schema.cascade_delete`
entries SHALL stay as they are.

#### Scenario: a frozen row stops the HTTP teardown
@e2e exclude an HTTP contract (409 on DELETE /api/schemas/{id}?deleteObjects=true with a frozen row) with no screen of its own; asserted by PHPUnit

- **GIVEN** schema `client` with three rows, one of them frozen by an account manager
- **WHEN** an admin calls `DELETE /api/schemas/{id}?deleteObjects=true`
- **THEN** the response is 409 naming the account manager and the date
- **AND** no row, table or audit entry changes, and the schema stays

#### Scenario: the prune command skips a schema holding kept rows

- **GIVEN** retired schema `document` of app `filinq` with a locked row
- **WHEN** an admin runs `occ openregister:schemas:prune-retired --app filinq --slug document --apply --force`
- **THEN** the command skips it and names `--force-kept-rows`
- **AND** every register still lists the schema
- @e2e exclude {occ command; covered by PruneRetiredSchemasArchivalTest}

#### Scenario: a forced prune leaves an audit entry

- **WHEN** the admin runs the same command with `--force-kept-rows`
- **THEN** the schema and its rows are removed
- **AND** the audit trail holds one `schema.teardown_forced` entry with `keptRows: 1` and actor `occ`
- @e2e exclude {occ command; covered by SchemaTeardownKeptRowsTest}

### Requirement: The destruction date follows its source date under every method

On every save, OpenRegister SHALL recalculate the destruction date of an
object whose schema archives it when the source of the date changed: the
`sourceDateProperty` under `ander_datumkenmerk`, the related record under the
relation methods, and the existing sources under the other methods. A date
that appears after creation SHALL set the destruction date, and a date that is
cleared SHALL clear it. When a record's date that other records read through a
relation changes, those records SHALL be recalculated.

#### Scenario: a client becomes inactive after it was created
@e2e exclude a server-side rule (ander_datumkenmerk sets and clears the destruction date on save) with no screen of its own; asserted by PHPUnit

- **GIVEN** schema `client` with an `archive` block using `afleidingswijze: ander_datumkenmerk`, `sourceDateProperty: relationshipEndedAt` and `defaultBewaartermijn: P2Y`, and a client created without `relationshipEndedAt`
- **WHEN** an account manager sets `relationshipEndedAt` to 2026-10-01
- **THEN** the client's destruction date is 2028-10-01
- **AND** when the date is cleared again, the destruction date is removed and the audit trail says so

#### Scenario: a contact person follows its client
@e2e exclude a background job (dependant records recalculated through sourceRelation) with no screen of its own; asserted by PHPUnit

- **GIVEN** schema `contact` using a relation method with `sourceRelation: client` and `sourceRelationProperty: relationshipEndedAt`, and two contacts of the client above
- **WHEN** the account manager sets the client's `relationshipEndedAt`
- **THEN** both contacts get the same destruction date after the background job runs

#### Scenario: finding the records that follow a relation reads only the schemas that name one

- **GIVEN** an instance with hundreds of schemas, of which only `contact` names a `sourceRelation` in its `archive` block
- **WHEN** any object is saved and OpenRegister looks up which records follow its schema through a relation
- **THEN** it reads only the schemas whose `archive` block mentions `sourceRelation`, not every schema of the instance
- **AND** the records it finds are the same as when it read every schema
- @e2e exclude {performance; covered by DependantRetentionIndexTest and SchemaMapperConfigurationKeyTest}

### Requirement: The hourly log cleanup job deletes audit trail entries past the configured retention

The log cleanup background job SHALL delete audit trail entries whose expiry has
passed, where the expiry is the entry's creation time plus the retention an
administrator set for that kind of action. It SHALL never delete an entry younger than
the register's configured minimum audit retention, and SHALL record how many entries a
run removed.

#### Scenario: old change history is removed

- **WHEN** an administrator sets the update log retention to one year and the cleanup job runs
- **THEN** update entries older than one year are deleted, newer ones remain, and the run records how many it removed
- @e2e exclude {background job, covered by unit tests in task 1.1}

#### Scenario: the register minimum wins over a shorter setting

- **WHEN** a register requires ten years of audit retention and the update log retention is set to one year
- **THEN** the cleanup job leaves that register's update entries younger than ten years in place
- @e2e exclude {background job, covered by unit tests in task 1.2}

### Requirement: An object is nominated for archiving when its business use ends (REQ-APS-001)

When an object reaches a terminal lifecycle state the system SHALL derive
its archival nomination and its archiefactiedatum from the applicable
selectielijst and SHALL write both onto the object together with the
selectielijst row and the rule that produced each value. An object for
which no rule applies SHALL be reported with the reason and SHALL NOT be
left silently unnominated. Recomputing a written nomination SHALL be an
explicit act, recorded with its actor and its reason.

#### Scenario: closing an object writes its archival future
@e2e exclude a server-side rule (terminal state writes nomination and archiefactiedatum from the selectielijst row) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema whose selectielijst row gives `vernietigen` after seven years
- **WHEN** an object reaches its terminal state on 1 March 2026
- **THEN** the object carries the nomination `vernietigen`, an archiefactiedatum of 1 March 2033
- **AND** both name the selectielijst row they came from

#### Scenario: an object nobody can nominate is reported
@e2e exclude a server-side rule (an object matching no selectielijst row is reported unnominatable) with no screen of its own; asserted by PHPUnit

- **GIVEN** an object whose resultaat matches no selectielijst row
- **WHEN** it reaches its terminal state
- **THEN** it is reported as unnominatable with the reason

### Requirement: Every item on a destruction list has an accountable reviewer (REQ-APS-002)

An entry on a destruction list SHALL carry the person accountable for
deciding it. A list containing entries with no reviewer SHALL name those
entries. A reviewer SHALL be able to read their own pending entries across
lists. While entries wait, the system SHALL remind their reviewer on a
declared frequency.

#### Scenario: a reviewer sees what is waiting on them
@e2e exclude an HTTP contract (GET /api/archival/reviews/pending); no screen exists yet for a reviewer's pending destruction entries

- **GIVEN** two destruction lists with entries assigned to one reviewer
- **WHEN** that reviewer reads their pending items
- **THEN** the entries from both lists are returned

#### Scenario: an unassigned entry is named
@e2e exclude an HTTP contract (GET /api/archival/destruction-lists/{id} names unassigned entries); no screen exists yet for the entries of a destruction list

- **GIVEN** a destruction list of 15 entries, 3 of them with no reviewer
- **WHEN** the list is read
- **THEN** the response names those 3 entries as unassigned

#### Scenario: waiting items produce a reminder
@e2e exclude a background job (reminder pass sends one notification per reviewer with the pending count) with no screen of its own; asserted by PHPUnit

- **GIVEN** entries pending beyond the declared reminder frequency
- **WHEN** the reminder pass runs
- **THEN** each reviewer receives one notification naming their pending count

### Requirement: A review answer is destroy, retain or transfer (REQ-APS-003)

A reviewer SHALL be able to answer an entry with destroy, retain with a
new archiefactiedatum and a reason, or transfer to an e-depot. All three
SHALL be recorded in the same decision history, naming the reviewer, the
moment and the reason. A transfer answer SHALL hand the item to the
e-depot transfer path while the record of the decision stays with the
object.

#### Scenario: transfer is a decision, not a separate errand
@e2e exclude no screen exists yet for per-entry review decisions, the Archival page approves or rejects whole lists only; the transfer decision is POST /api/archival/destruction-lists/{id}/entries/{entryId}/decision

- **GIVEN** a destruction list entry for a permanently preserved dossier
- **WHEN** the reviewer answers transfer
- **THEN** the decision history records transfer with the reviewer and the reason
- **AND** the item is handed to the transfer path

#### Scenario: retaining moves the date and says why
@e2e exclude no screen exists yet for per-entry review decisions, the Archival page approves or rejects whole lists only; the retain decision is POST /api/archival/destruction-lists/{id}/entries/{entryId}/decision

- **GIVEN** an entry a reviewer wants to keep for two more years
- **WHEN** the reviewer answers retain with a new date and a reason
- **THEN** the object's archiefactiedatum moves and the reason is recorded

### Requirement: The archival facts are readable on the object (REQ-APS-004)

An object read SHALL carry its archival nomination, its archiefactiedatum,
the selectielijst row and statutory basis behind them, any legal hold in
force, and the destruction or transfer record once one exists.

#### Scenario: a handler answering a Woo request sees the basis
@e2e exclude an HTTP contract (object read carries nomination, date, selectielijst row, statutory basis and legal hold) with no screen of its own; asserted by Newman

- **GIVEN** a nominated object with a legal hold in force
- **WHEN** it is read
- **THEN** the response carries the nomination, the date, the selectielijst row, the statutory basis and the hold

### Requirement: The element mapping and the classification plan are administered (REQ-APS-005)

Which object property fills which MDTO or TMLO element SHALL be
configuration with a validator rather than a shipped default. A transfer
of objects whose mandatory elements are unmapped SHALL be refused, naming
the element. A selectielijst or classification plan SHALL be importable
from a file, versioned, and a new version SHALL be diffable against the
version in use.

#### Scenario: an unmapped mandatory element stops the transfer here
@e2e exclude an HTTP contract (e-depot transfer refused naming an unmapped mandatory MDTO element) with no screen of its own; asserted by PHPUnit

- **GIVEN** a mapping with no source for a mandatory MDTO element
- **WHEN** a transfer of objects of that schema is requested
- **THEN** the transfer is refused naming the element
- **AND** nothing was sent to the e-depot

#### Scenario: a new selectielijst is compared before it is used
@e2e exclude no screen exists yet for comparing selectielijst versions; the Archival page Selection list tab only lists them

- **GIVEN** a selectielijst in use and a newer version imported from a file
- **WHEN** the two versions are compared
- **THEN** the changed rows are listed with what they would change

### Requirement: Archiving is read from both places a schema can declare it (REQ-APS-008)

Nomination SHALL read the schema's `archive` block and, when that block
is absent or not enabled, the `x-openregister-archival` annotation in the
schema's configuration. The annotation's `retention` block SHALL decide
the retention period for the record being nominated, matched rules
included, and the nomination SHALL name `archival_annotation` as the rule
that produced it. A filled-in `archive` block SHALL still win, because it
is the more specific statement.

The appraisal SHALL be destruction unless the annotation names another
one, because a retention block says rows leave when their term runs out
and the retention sweep is what removes them. A record that ought to be
transferred instead is not lost by that: the nomination is a proposal,
and transfer is one of the three answers a reviewer may give it.

A record that cannot be nominated SHALL name both places a declaration
could have lived. A schema that declares neither SHALL answer
`not_applicable` with that reason written out, because "not applicable"
and "we looked in one of the two places" read identically from the
outside, and the second is the bug.

#### Scenario: a schema declaring retention the vocabulary way is nominated
@e2e exclude a server-side rule (nomination read from x-openregister-archival.retention.default) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema with no `archive` block that declares `x-openregister-archival.retention.default`
- **WHEN** an object of that schema reaches a terminal state
- **THEN** the object is nominated, with the annotation's retention as its period
- **AND** the nomination names `archival_annotation` as its rule

#### Scenario: a matched retention rule gives this record its own period
@e2e exclude a server-side rule (a matched x-openregister-archival retention rule sets the period) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same schema, declaring a rule whose condition this record matches
- **WHEN** the record is nominated
- **THEN** the rule's retention is the period, not the default

#### Scenario: a filled-in archive block still wins
@e2e exclude a server-side rule (an enabled archive block wins over x-openregister-archival) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema declaring both an enabled `archive` block and `x-openregister-archival`
- **WHEN** an object of that schema is nominated
- **THEN** the `archive` block decides the appraisal and the period

#### Scenario: a schema that asks for no archiving says so in full
@e2e exclude a server-side rule (not_applicable naming both declaration places) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema with neither declaration
- **WHEN** an object of that schema reaches a terminal state
- **THEN** the answer is `not_applicable` with a reason naming both places
