---
status: done
retrofit_extensions:
  - REQ-009
  - REQ-010
  - REQ-011
---

# Archival Destruction Workflow

## Purpose


Implement a NEN 15489 compliant destruction workflow for register objects, providing automated destruction scheduling via background jobs, multi-step approval workflows with destruction lists, legal hold management, destruction certificate generation, and archiefactiedatum calculation using configurable afleidingswijzen. This capability builds on the archivering-vernietiging spec and integrates with the immutable audit trail and deletion audit trail for legally required evidence trails.

## Requirements

### REQ-001: DestructionCheckJob and Destruction List Generation

A Nextcloud `TimedJob` MUST scan for objects that have reached their `archiefactiedatum` with `archiefnominatie` set to `vernietigen` and generate destruction lists as register objects for archivist review.

#### Scenario: Daily destruction check generates a destruction list
@e2e exclude a background job (DestructionCheckJob builds a destruction list and notifies archivists) with no screen of its own; asserted by PHPUnit
- **GIVEN** 15 objects have `retention.archiefactiedatum` before today and `retention.archiefnominatie` set to `vernietigen`
- **AND** their `retention.archiefstatus` is `nog_te_archiveren`
- **AND** none of these objects have an active legal hold (`retention.legalHold.active` is not `true`)
- **WHEN** the `DestructionCheckJob` runs on its scheduled interval
- **THEN** the system MUST create a destruction list object in the archival register containing references to all 15 eligible objects
- **AND** each entry MUST include: object UUID, title, schema name, register name, `archiefactiedatum`, selectielijst category
- **AND** the destruction list MUST have status `in_review`
- **AND** an `INotification` MUST be sent to users with the archivist role

#### Scenario: Objects with active legal holds are excluded from destruction lists
@e2e exclude a background job rule (DestructionCheckJob leaves objects under legal hold off the list) with no screen of its own; asserted by PHPUnit
- **GIVEN** 10 objects are eligible for destruction based on `archiefactiedatum`
- **AND** 3 of those objects have `retention.legalHold.active` set to `true`
- **WHEN** the `DestructionCheckJob` generates the destruction list
- **THEN** only the 7 objects without legal holds MUST be included in the destruction list
- **AND** the 3 held objects MUST NOT appear on the list

#### Scenario: Objects already on an existing destruction list are not duplicated
@e2e exclude a background job rule (DestructionCheckJob does not re-list objects already on an open list) with no screen of its own; asserted by PHPUnit
- **GIVEN** 10 objects are eligible for destruction
- **AND** a destruction list containing 8 of these objects already exists with status `in_review`
- **WHEN** the `DestructionCheckJob` runs again
- **THEN** only the 2 objects not already on an existing destruction list MUST be added to a new list
- **AND** the existing list MUST NOT be modified

#### Scenario: Soft-deleted objects are included but flagged
@e2e exclude a background job rule (DestructionCheckJob marks soft-deleted entries alreadySoftDeleted) with no screen of its own; asserted by PHPUnit
- **GIVEN** 3 of the eligible objects have already been soft-deleted (have a `deleted` field set)
- **WHEN** the `DestructionCheckJob` generates the destruction list
- **THEN** the soft-deleted objects MUST be included in the destruction list
- **AND** they MUST be marked with `alreadySoftDeleted: true` in the list entry

### REQ-002: Destruction List Management API

An `ArchivalController` MUST expose REST endpoints under `/api/archival/` for listing, viewing, approving, and rejecting destruction lists.

#### Scenario: List destruction lists with status filter
@e2e exclude an HTTP contract (status filter on GET /api/archival/destruction-lists) with no screen of its own; the Destruction lists tab has no status filter
- **GIVEN** 3 destruction lists exist: 1 with status `in_review`, 1 with `approved`, 1 with `rejected`
- **WHEN** `GET /api/archival/destruction-lists?status=in_review` is called by an authenticated archivist
- **THEN** the response MUST return only the 1 destruction list with status `in_review`
- **AND** each list item MUST include: UUID, status, creation date, object count, creator

#### Scenario: Get destruction list detail
@e2e exclude an HTTP contract (entries on GET /api/archival/destruction-lists/{id}); no screen exists yet for a destruction list's entries
- **GIVEN** a destruction list `dl-001` with 15 objects
- **WHEN** `GET /api/archival/destruction-lists/dl-001` is called
- **THEN** the response MUST include the full list of objects with their archival metadata
- **AND** each object entry MUST include: UUID, title, schema, register, `archiefactiedatum`, selectielijst category, legal hold status

#### Scenario: Unauthorized user cannot access destruction list endpoints
@e2e exclude an HTTP contract (403 on /api/archival/destruction-lists for a non-archivist) with no screen of its own; asserted by PHPUnit
- **GIVEN** a user without the archivist role
- **WHEN** they call any `/api/archival/destruction-lists` endpoint
- **THEN** the system MUST return HTTP 403 Forbidden

### REQ-003: Multi-Step Approval Workflow

Destruction lists MUST support full approval, partial approval (excluding specific objects), and full rejection, each with mandatory audit trail entries.

#### Scenario: Full approval triggers batch destruction
- **GIVEN** a destruction list `dl-001` with 15 objects and status `in_review`
- **WHEN** an archivist calls `POST /api/archival/destruction-lists/dl-001/approve` with `{ "action": "approve_all" }`
- **THEN** the destruction list status MUST change to `approved`
- **AND** a `DestructionExecutionJob` MUST be queued to permanently delete all 15 objects
- **AND** an audit trail entry MUST be created with action `archival.destruction_approved` recording the approving archivist and timestamp
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Archival\DestructionServiceTest::testApproveListQueuesJobWithUuidTheJobCanActuallyRead (status approved, the execution job queued) and OCA\OpenRegister\Tests\Unit\Controller\RetentionControllerApprovalCountTest::testTheAuditTrailNamesTheApprovingArchivist (action `archival.destruction_approved` naming the archivist; the entry's timestamp is the audit trail's own)

#### Scenario: Partial approval excludes specific objects
@e2e exclude no screen exists yet for excluding objects from a destruction list (approve_partial on POST /api/archival/destruction-lists/{id}/approve)
- **GIVEN** a destruction list `dl-001` with 15 objects
- **WHEN** the archivist calls `POST /api/archival/destruction-lists/dl-001/approve` with `{ "action": "approve_partial", "excluded": ["obj-3", "obj-7", "obj-12"], "exclusionReasons": { "obj-3": "Lopend bezwaar", "obj-7": "Nader onderzoek", "obj-12": "Verkeerde classificatie" } }`
- **THEN** 12 objects MUST be approved for destruction
- **AND** the 3 excluded objects MUST have their `retention.archiefactiedatum` extended by a configurable period (default: 1 year)
- **AND** the exclusion reason MUST be stored per object in `retention.exclusionHistory[]`
- **AND** the destruction list MUST record both approved and excluded objects with their status

#### Scenario: Full rejection with mandatory reason
@e2e exclude no screen exists yet for a rejection reason: the Destruction lists tab's Reject row action sends none, and POST /api/archival/destruction-lists/{id}/reject requires one
- **GIVEN** a destruction list `dl-001` with 15 objects
- **WHEN** the archivist calls `POST /api/archival/destruction-lists/dl-001/reject` with `{ "reason": "Selectielijst niet actueel, herclassificatie nodig" }`
- **THEN** no objects MUST be destroyed
- **AND** the destruction list status MUST change to `rejected`
- **AND** all objects on the list MUST have their `retention.archiefactiedatum` extended by a configurable period
- **AND** the rejection reason MUST be recorded in the destruction list and audit trail

#### Scenario: Two-step approval for sensitive schemas
- **GIVEN** schema `bezwaarschriften` is configured with `archive.requireDualApproval: true`
- **AND** a destruction list contains objects from this schema
- **WHEN** the first archivist approves the list
- **THEN** the status MUST change to `awaiting_second_approval`
- **AND** a second archivist (different user from the first) MUST approve before destruction proceeds
- **AND** if the same archivist attempts the second approval, the system MUST return HTTP 409 Conflict
- @e2e exclude covered by tests/Unit/Service/Archival/DestructionGoldenTest.php::testDualApprovalNeedsTwoDistinctArchivists (phpunit; first approval awaits, the same archivist twice is refused, a second one queues destruction) and tests/Unit/Controller/ArchivalControllerTest.php::testApproveDestructionListDualApprovalConflict (phpunit; the same archivist's second approval answers 409)

### REQ-004: Batch Permanent Deletion via DestructionExecutionJob

A `QueuedJob` MUST process approved destruction lists by permanently deleting objects, their associated files, and creating audit trail entries.

#### Scenario: Batch destruction of approved objects
@e2e exclude a background job (DestructionExecutionJob deletes approved objects in batches) with no screen of its own; asserted by PHPUnit
- **GIVEN** a destruction list `dl-001` is approved with 150 objects
- **WHEN** the `DestructionExecutionJob` runs
- **THEN** objects MUST be deleted in batches of 100 (configurable)
- **AND** for each object, `DeleteObject::delete()` MUST be called with `permanent: true`
- **AND** an audit trail entry MUST be created for each deletion with action `archival.destroyed`
- **AND** the audit trail entry MUST record: destruction list UUID, approving archivist, timestamp, selectielijst category

#### Scenario: File attachments permanently deleted during destruction
@e2e exclude a background job (DestructionExecutionJob permanently deletes attached files) with no screen of its own; asserted by PHPUnit
- **GIVEN** object `zaak-789` on an approved destruction list has 3 files stored in Nextcloud Files
- **WHEN** the `DestructionExecutionJob` processes `zaak-789`
- **THEN** all 3 associated files MUST be permanently deleted from Nextcloud Files storage
- **AND** the files MUST NOT be recoverable from Nextcloud's trash
- **AND** each file deletion MUST be logged in the audit trail with action `archival.file_destroyed`

#### Scenario: Legal hold placed between approval and execution halts object
@e2e exclude a background job rule (DestructionExecutionJob skips an object held after approval) with no screen of its own; asserted by PHPUnit
- **GIVEN** destruction list `dl-001` is approved containing object `zaak-456`
- **AND** a legal hold is placed on `zaak-456` after approval but before `DestructionExecutionJob` runs
- **WHEN** the `DestructionExecutionJob` processes `zaak-456`
- **THEN** `zaak-456` MUST be skipped (not destroyed)
- **AND** the destruction list MUST be updated to note the skipped object with reason `legal_hold_placed_after_approval`
- **AND** all other objects on the list without holds MUST still be destroyed

#### Scenario: Cascade destruction follows referential integrity rules
@e2e exclude a background job rule (DestructionExecutionJob cascades onDelete CASCADE references) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `zaakdossier` has property `documenten` referencing `zaakdocument` with `onDelete: CASCADE`
- **AND** zaakdossier `zaak-789` on an approved destruction list has 5 linked zaakdocumenten
- **WHEN** the `DestructionExecutionJob` destroys `zaak-789`
- **THEN** all 5 zaakdocumenten MUST also be permanently destroyed
- **AND** each cascaded destruction MUST produce an audit trail entry with action `archival.cascade_destroyed`

### REQ-005: Destruction Certificate Generation

After all objects on an approved destruction list are destroyed, the system MUST generate an immutable destruction certificate (verklaring van vernietiging).

#### Scenario: Destruction certificate generated after full destruction
@e2e exclude a background job (DestructionExecutionJob writes the verklaring van vernietiging); no screen exists yet for destruction certificates
- **GIVEN** all 15 objects on destruction list `dl-001` have been permanently destroyed
- **WHEN** the `DestructionExecutionJob` completes
- **THEN** the system MUST create a destruction certificate as an immutable register object containing:
  - Date of destruction
  - Approving archivist(s) (including second approver if dual-approval)
  - Number of objects destroyed, grouped by schema and selectielijst category
  - Reference to the selectielijst version used
  - Total number of associated files destroyed
  - Statement of compliance with Archiefwet 1995
- **AND** the certificate MUST NOT be editable or deletable through any API endpoint
- **AND** the destruction list status MUST change to `completed`

#### Scenario: Destruction certificate for partial completion
@e2e exclude a background job (DestructionExecutionJob records skipped objects on the certificate); no screen exists yet for destruction certificates
- **GIVEN** destruction list `dl-001` had 15 objects approved but 2 were skipped due to legal holds
- **WHEN** the `DestructionExecutionJob` completes
- **THEN** the destruction certificate MUST record 13 objects destroyed and 2 skipped
- **AND** the skipped objects MUST be listed with their skip reason

### REQ-006: Legal Hold Management

Legal holds MUST be placeable on individual objects or all objects in a schema, preventing any destruction regardless of `archiefactiedatum`.

#### Scenario: Place legal hold on a single object
@e2e exclude no screen exists yet for placing a legal hold (POST /api/archival/legal-holds); the Legal holds tab only releases
- **GIVEN** object `zaak-456` with `archiefactiedatum` in the past and `archiefnominatie` `vernietigen`
- **WHEN** an authorized user calls `POST /api/archival/legal-holds` with `{ "objectId": "zaak-456", "reason": "WOO-verzoek 2025-0142" }`
- **THEN** the object's `retention.legalHold` MUST be set to `{ "active": true, "reason": "WOO-verzoek 2025-0142", "placedBy": "<user-id>", "placedDate": "<ISO-8601>" }`
- **AND** the object MUST be excluded from all future destruction lists
- **AND** an audit trail entry MUST be created with action `archival.legal_hold_placed`

#### Scenario: Release legal hold
- **GIVEN** object `zaak-456` has an active legal hold
- **WHEN** an authorized user calls `DELETE /api/archival/legal-holds/{holdId}` with `{ "reason": "WOO-verzoek afgehandeld" }`
- **THEN** `retention.legalHold.active` MUST be set to `false`
- **AND** the hold MUST be preserved in `retention.legalHold.history[]` with release date and reason
- **AND** the object MUST become eligible for destruction again if `archiefactiedatum` has passed
- **AND** an audit trail entry MUST be created with action `archival.legal_hold_released`
- @e2e exclude behaviour with no screen of its own, asserted by the unit tests (release and history, eligibility, the audit action); asserted by phpunit:Service\RetentionServiceTest::testReleaseLegalHold and Service\RetentionServiceRulesGoldenTest::testAReleasedHoldMakesADueRecordEligibleAgain and Controller\RetentionControllerLegalHoldTest::testReleasingAHoldSavesAndAudits

#### Scenario: Bulk legal hold on schema
@e2e exclude no screen exists yet for a bulk legal hold on a schema (POST /api/archival/legal-holds with schemaId, applied by a QueuedJob)
- **GIVEN** schema `subsidie-aanvragen` contains 200 objects
- **WHEN** an authorized user calls `POST /api/archival/legal-holds` with `{ "schemaId": "subsidie-aanvragen", "reason": "Rekenkameronderzoek 2026" }`
- **THEN** all 200 objects MUST receive a legal hold via a `QueuedJob` to avoid timeouts
- **AND** a single summary audit trail entry MUST be created for the bulk operation

#### Scenario: Legal hold prevents destruction even when on active destruction list
@e2e exclude a server-side rule (approval excludes an object held after listing); no screen exists yet for a destruction list's entries
- **GIVEN** a destruction list containing object `zaak-456`
- **AND** a legal hold is placed on `zaak-456` after the list was created but before approval
- **WHEN** the archivist approves the destruction list
- **THEN** `zaak-456` MUST be automatically excluded from destruction
- **AND** the archivist MUST be notified that 1 object was excluded due to legal hold

### REQ-007: Archiefactiedatum Calculation via Afleidingswijzen

The `ArchiefactiedatumCalculator` service MUST support multiple derivation methods for calculating the archive action date.

#### Scenario: Calculate from case closure date (afgehandeld)
@e2e exclude a PHP service call (ArchiefactiedatumCalculator::calculate() with afleidingswijze afgehandeld) with no screen of its own; asserted by PHPUnit
- **GIVEN** a zaakdossier mapped to selectielijst category B1 with `bewaartermijn: P5Y`
- **AND** `afleidingswijze` is set to `afgehandeld`
- **AND** the zaak is closed on 2026-03-01
- **WHEN** `ArchiefactiedatumCalculator::calculate()` is called
- **THEN** `archiefactiedatum` MUST be set to 2031-03-01 (closure date + 5 years)

#### Scenario: Calculate from a property value (eigenschap)
@e2e exclude a PHP service call (ArchiefactiedatumCalculator::calculate() with afleidingswijze eigenschap) with no screen of its own; asserted by PHPUnit
- **GIVEN** a vergunning with `afleidingswijze: eigenschap` pointing to property `vervaldatum`
- **AND** `vervaldatum` is 2028-06-15
- **AND** `bewaartermijn` is `P10Y`
- **WHEN** `ArchiefactiedatumCalculator::calculate()` is called
- **THEN** `archiefactiedatum` MUST be set to 2038-06-15

#### Scenario: Calculate with termijn method
@e2e exclude a PHP service call (ArchiefactiedatumCalculator::calculate() with afleidingswijze termijn) with no screen of its own; asserted by PHPUnit
- **GIVEN** a zaak with `afleidingswijze: termijn` and `procestermijn: P2Y`
- **AND** the zaak is closed on 2026-01-01
- **AND** `bewaartermijn` is `P5Y`
- **WHEN** `ArchiefactiedatumCalculator::calculate()` is called
- **THEN** the brondatum MUST be 2028-01-01 (closure + procestermijn)
- **AND** `archiefactiedatum` MUST be 2033-01-01 (brondatum + bewaartermijn)

#### Scenario: Recalculate when source property changes
@e2e exclude a computation rule (archiefactiedatum re-derived when its source property changes) with no screen of its own; asserted by PHPUnit
- **GIVEN** a vergunning with `afleidingswijze: eigenschap` pointing to `vervaldatum`
- **AND** current `archiefactiedatum` is 2038-06-15
- **WHEN** `vervaldatum` is updated to 2030-12-31
- **THEN** `archiefactiedatum` MUST be recalculated to 2040-12-31
- **AND** the change MUST be logged in the audit trail

### REQ-008: WOO-Published Object Flagging

Objects published under the Wet open overheid (WOO) MUST receive special handling during destruction workflows.

#### Scenario: WOO-published object flagged on destruction list
@e2e exclude no screen exists yet for a destruction list's entries or for confirming destruction of WOO-published records
- **GIVEN** object `besluit-123` has been published via WOO
- **AND** `besluit-123` appears on a destruction list based on its `archiefactiedatum`
- **WHEN** the destruction list is generated
- **THEN** `besluit-123` MUST be flagged with label `woo_gepubliceerd`
- **AND** the archivist MUST explicitly confirm destruction of publicly accessible records before approval proceeds

### REQ-009: Advance Archivist Notifications

The `DestructionCheckJob` MUST scan for objects whose `archiefactiedatum` falls within a configurable advance window (default: 30 days) and send per-object Nextcloud notifications to all users in the `archivaris` group. Notifications MUST be deduplicated — each object is notified at most once per retention lifecycle — using a persisted list stored in app config. Objects with active legal holds MUST be excluded. Objects with `archiefnominatie: bewaren` receive an e-Depot transfer subject rather than a destruction warning.

#### Scenario: Objects within lead window trigger advance notifications
@e2e exclude a background job (DestructionCheckJob sends advance notifications within the lead window) with no screen of its own; asserted by PHPUnit
- **GIVEN** the `notificationLeadDays` setting is 30 (default)
- **AND** 5 objects have `archiefactiedatum` between today and today+30 days
- **AND** `archiefstatus` is `nog_te_archiveren` for all 5
- **AND** none have been notified before (not in the `retention_notified_objects` app config list)
- **AND** none have an active legal hold
- **WHEN** the `DestructionCheckJob` runs
- **THEN** 5 Nextcloud notifications MUST be sent, one per object, to each user in the `archivaris` group
- **AND** each notification MUST include: object title, `archiefactiedatum`, selectielijst category, and a descriptive subject
- **AND** all 5 object UUIDs MUST be appended to `retention_notified_objects` in app config

#### Scenario: Already-notified objects are not re-notified
@e2e exclude a background job rule (retention_notified_objects deduplicates advance notifications) with no screen of its own; asserted by PHPUnit
- **GIVEN** object `zaak-111` is in the `retention_notified_objects` list
- **AND** `zaak-111` still has `archiefactiedatum` within the lead window
- **WHEN** the `DestructionCheckJob` runs
- **THEN** no notification MUST be sent for `zaak-111`
- **AND** `zaak-111` MUST NOT be added to the notified list again

#### Scenario: Objects with active legal hold excluded from advance notifications
@e2e exclude a background job rule (no advance notification for objects under legal hold) with no screen of its own; asserted by PHPUnit
- **GIVEN** object `zaak-222` has `archiefactiedatum` within the lead window
- **AND** `zaak-222` has `retention.legalHold.active` set to `true`
- **WHEN** the `DestructionCheckJob` runs
- **THEN** no advance notification MUST be sent for `zaak-222`

#### Scenario: Objects with archiefnominatie bewaren receive e-Depot transfer subject
@e2e exclude a background job rule (e-Depot transfer subject for archiefnominatie bewaren) with no screen of its own; asserted by PHPUnit
- **GIVEN** object `zaak-333` has `archiefnominatie: bewaren` and `archiefactiedatum` within the lead window
- **WHEN** the `DestructionCheckJob` runs
- **THEN** the notification subject MUST be "Object requires e-Depot transfer" rather than "Object approaching destruction date"

### REQ-011: Rejected/excluded objects have their archiefactiedatum extended

When a destruction-list rejection or partial-approval exclusion requires extending an
object's retention, the system MUST recompute `retention.archiefactiedatum` and persist it,
so an object removed from a destruction list is not immediately re-selected by the next
`DestructionCheckJob` run. Failures MUST be caught and logged rather than propagating, so
one bad object does not abort a batch rejection of N objects.

**Implementation (updated 2026-07-14):** this capability is provided by the live retention
path — `RetentionService::extendArchiefactiedatum()` (invoked by `RetentionController` on
reject and on partial-approval exclusion) and `DestructionService::extendArchiefactiedatum()`
(invoked by `rejectList()` / `handlePartialApproval()`). It was previously attributed to
`ArchivalService::extendRetentionForObject()`, which was dead code in an orphaned class and
was removed in `revive-or-dead-capabilities`; the behaviour itself is unchanged.

#### Scenario: A rejected object's archiefactiedatum is extended
@e2e exclude a server-side rule (rejectList extends retention.archiefactiedatum); no screen exists yet for rejecting with the reason the reject route requires
- **GIVEN** a destruction list containing object `zaak-111`
- **WHEN** an archivist rejects the list
- **THEN** `zaak-111`'s `retention.archiefactiedatum` MUST be extended by the configured extension period
- **AND** the object MUST NOT appear on the next destruction list generated for the same date

#### Scenario: An object excluded during partial approval is extended
@e2e exclude no screen exists yet for excluding objects during partial approval; the extension of retention.archiefactiedatum is asserted by PHPUnit
- **GIVEN** a destruction list containing `zaak-111` and `zaak-222`
- **WHEN** an archivist approves the list but excludes `zaak-222` with a reason
- **THEN** `zaak-222`'s `retention.archiefactiedatum` MUST be extended
- **AND** the recorded exclusion reason MUST be retained on the list

#### Scenario: A failure to extend one object does not abort the batch
@e2e exclude a server-side rule (an exception extending one object is logged and the batch continues) with no screen of its own; asserted by PHPUnit
- **GIVEN** a destruction list of N objects being rejected
- **AND** extending one of them raises an exception
- **THEN** the exception MUST be caught and logged as a warning
- **AND** the remaining N-1 objects MUST still be processed

### Requirement: Archival approve route executes destruction

Approving a destruction list through `POST /api/archival/destruction-lists/{id}/approve`
MUST persist the approval, MUST queue `DestructionExecutionJob` with the argument key that
job actually reads (`destructionListUuid`), and MUST record the approving archivist under
the canonical `userId` key so the resulting *verklaring van vernietiging* names them.

Before `revive-or-dead-capabilities` (openregister#393) the route satisfied none of these:
the approval was returned to the caller but never written back; the job was queued under a
key it does not read, so it returned early on every run and destroyed nothing; and approvals
were recorded as `approvedBy` while the certificate generator projects
`array_column($approvals, 'userId')` — which would have produced a certificate with an empty
approver list even once the job ran.

#### Scenario: Approval queues an execution job the job can act on
@e2e exclude a background job queue rule (DestructionExecutionJob queued with destructionListUuid) with no screen of its own; asserted by PHPUnit
- **GIVEN** a destruction list with uuid `list-uuid-42` in status `in_review`
- **WHEN** an archivist approves it
- **THEN** `DestructionExecutionJob` MUST be queued with `['destructionListUuid' => 'list-uuid-42']`
- **AND** the list MUST be persisted with status `approved`

#### Scenario: The destruction certificate names the approving archivist
@e2e exclude a background job (the certificate's approvedBy, totalDestroyed and groupedBySchema); no screen exists yet for destruction certificates
- **GIVEN** archivist `archivaris-1` approved a list of 3 objects
- **WHEN** the execution job destroys them and generates the certificate
- **THEN** the certificate's `approvedBy` MUST be `['archivaris-1']` — never empty
- **AND** `totalDestroyed` MUST be `3`
- **AND** `groupedBySchema` MUST count the destroyed objects per schema + selectielijst classificatie
- **AND** `selectielijstBron` MUST carry the selectielijst source references
- **AND** `complianceStatement` MUST cite the Archiefwet 1995

### Requirement: Archival and destruction-scheduling configuration API
The system SHALL expose an admin-gated API for reading and writing archival settings —
destruction scheduling, selectielijst configuration, and related dials.
`ConfigurationSettingsController` provides `getArchivalSettings` (delegating to
`SettingsService::getArchivalSettingsOnly()`) and `updateArchivalSettings` (delegating to
`SettingsService::updateArchivalSettingsOnly()`). Both return HTTP 500 with an `error`
field on service failure.

#### Scenario: Read archival settings
@e2e exclude no screen exists yet for the archival settings (GET /api/settings/archival)
- **WHEN** `getArchivalSettings` is called
- **THEN** it MUST return the archival/destruction configuration from `SettingsService::getArchivalSettingsOnly()`

#### Scenario: Update archival settings
@e2e exclude no screen exists yet for the archival settings (PUT /api/settings/archival)
- **GIVEN** an admin posts updated destruction-scheduling values
- **WHEN** `updateArchivalSettings` runs
- **THEN** it MUST persist them via `SettingsService::updateArchivalSettingsOnly()` and return the result

### Requirement: Each matter holds an object with its own legal hold

An object SHALL carry one legal hold per matter in `retention.legalHold.holds`,
each with an `id`, an `ownerKey`, a `reason`, `placedBy` and `placedDate`.
Placing a hold with an owner key that already holds the object SHALL update
that hold's reason and SHALL NOT add a second one. Releasing a hold with an
owner key SHALL lift only that owner's hold and move it to `history`; a release
naming no owner SHALL lift every hold. `retention.legalHold.active` SHALL be
true while any hold is in the list. A stored hold without a `holds` list SHALL
be read as one hold owned by `openregister:manual`.

#### Scenario: releasing one matter keeps the other hold
@e2e exclude a storage rule (releasing one owner key keeps the other holds in retention.legalHold.holds) with no screen of its own; asserted by PHPUnit

- **GIVEN** an object held by a lawsuit and by an audit, each with its own owner key
- **WHEN** the audit's hold is released with its owner key
- **THEN** the object MUST still have an active legal hold with the lawsuit's reason
- **AND** `history` MUST hold exactly the released audit hold with its release reason

#### Scenario: a stored single-slot hold stays valid
@e2e exclude a storage rule (a legacy single-slot legalHold is read as an openregister:manual hold) with no screen of its own; asserted by PHPUnit

- **GIVEN** an object whose stored `legalHold` is a single active slot with no `holds` list
- **WHEN** a matter places and then releases its own hold
- **THEN** the stored hold MUST still be active with its original reason
- **AND** a release naming no owner MUST lift it

### Requirement: Another app can create a destruction list for objects OpenRegister finds eligible

`POST /api/archival/destruction-lists` and `DestructionListCreator::createFor()` SHALL accept a list of object uuids and SHALL create a destruction list holding only the objects that pass the same eligibility rule the daily sweep applies. Every refused uuid SHALL be returned with the rule that refused it. When no uuid is eligible, no list SHALL be created and the route SHALL answer 422.

#### Scenario: an object under legal hold is refused, the rest is listed
@e2e exclude an HTTP contract (201 with refused legal_hold on POST /api/archival/destruction-lists, called by other apps) with no screen of its own

- **GIVEN** two objects nominated for destruction with a past action date, one of them under an active legal hold
- **WHEN** an archivist posts both uuids
- **THEN** the response is 201 and the stored list holds only the object without a hold
- **AND** `refused` names the held object with reason `legal_hold`

#### Scenario: nothing eligible creates nothing
@e2e exclude an HTTP contract (422 with refused not_nominated_for_destruction on POST /api/archival/destruction-lists) with no screen of its own

- **GIVEN** an object nominated to be kept
- **WHEN** its uuid is posted
- **THEN** the response is 422, no list is saved, and `refused` names it with reason `not_nominated_for_destruction`

### Requirement: The certificates route returns the stored destruction certificates

`GET /api/archival/certificates` SHALL return the certificate stored for each executed destruction list, optionally narrowed to one list, and SHALL name under `missing` every executed list whose certificate is not stored.

#### Scenario: an executed list's certificate is returned
@e2e exclude an HTTP contract (GET /api/archival/certificates); no screen exists yet for destruction certificates

- **GIVEN** an executed destruction list whose `certificateUuid` points at a stored `verklaring_van_vernietiging`
- **WHEN** an archivist reads the certificates
- **THEN** the result holds that certificate with its `destructionListUuid` and `totalDestroyed`

### Requirement: An app's register import can ship selectielijst categories

An app's register import SHALL accept `components.selectionLists` entries with `category`, `retentionYears`, `action`, `description` and `organisation`, and SHALL write each as a row of the configured selectielijst register, matched on category and organisation so a second import changes nothing.

#### Scenario: a second import is a no-op
@e2e exclude a data import rule (components.selectionLists matched on category and organisation) with no screen of its own; asserted by PHPUnit

- **GIVEN** an app import carrying category `2.1` with action `vernietigen` and 10 retention years
- **WHEN** the import runs twice
- **THEN** exactly one selectielijst row exists for `2.1`, with `bewaartermijn` `P10Y`, and the second run reports it unchanged

#### Scenario: a category shipped by an app drives retention
@e2e exclude a computation rule (retention resolves an app-shipped selectielijst row) with no screen of its own; asserted by PHPUnit

- **GIVEN** the row written for category `2.1`
- **WHEN** retention resolves a schema whose `archive.classification` is `2.1`
- **THEN** it applies `vernietigen` and `P10Y`

### Requirement: The selectielijst category is declared on the schema and can be overridden per object

A schema SHALL declare its selectielijst category (`archive.classification`, or `category` in `x-openregister-archival`) and MAY name an object property that carries a per-object override (`archive.classificationProperty`, or `categoryProperty`). The effective category of a record SHALL be the override when it is a non-empty string and the schema's category otherwise. Retention derived at creation, the nomination derived at a terminal state, and `retention.classification` (which destruction and transfer routing read) SHALL all follow the effective category. An override naming a category without a selectielijst row SHALL be refused.

#### Scenario: an object without an override takes the schema's category
@e2e exclude a computation rule (retention.classification falls back to the schema category) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema with `archive.classification` `1.1` and `classificationProperty` `selectielijstCategorie`
- **WHEN** an object is created without a value for `selectielijstCategorie`
- **THEN** its `retention.classification` is `1.1` and its retention period is row `1.1`'s

#### Scenario: an object with an override takes its own category
@e2e exclude a computation rule (a per-object category override drives retention and nomination) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same schema and a selectielijst holding rows `1.1` (P5Y, destroy) and `2.3` (P20Y, retain)
- **WHEN** an object is created with `selectielijstCategorie` `2.3`
- **THEN** its `retention.classification` is `2.3`, its nomination and retention period are row `2.3`'s, and the nomination at its terminal state names row `2.3`

#### Scenario: an invalid category is refused

- **GIVEN** the same schema
- **WHEN** an object is saved with `selectielijstCategorie` `9.9`, which no selectielijst row has
- **THEN** the save is refused with a validation error naming `9.9`
- @e2e exclude covered by tests/Unit/Service/RetentionClassificationOverrideTest.php::testAnInvalidCategoryIsRefused (phpunit)

#### Scenario: routing reads the effective category
@e2e exclude a computation rule (retention re-derived on a category change, 409 once nominated) with no screen of its own; asserted by PHPUnit

- **GIVEN** an active object created under the schema's category `1.1`
- **WHEN** it is updated with `selectielijstCategorie` `2.3`
- **THEN** its `retention.classification`, nomination and action date are re-derived from row `2.3`, which is what the destruction sweep and the destruction certificate read
- **AND** the same change on an object already nominated at its terminal state is refused with 409

### Requirement: An archivist sets one record's selectielijst category through the API

`PUT /api/archival/objects/{id}/classification` SHALL let a member of the `archivaris` group, or an admin, give one record its own selectielijst category (openregister#2030), so an app such as a retention engine can set or override it without a schema property. The body SHALL carry `classification` (a category, or null to remove an earlier assignment) and a non-blank `reason`. The category SHALL match a selectielijst row. It SHALL be kept in the record's retention block under `classificationAssignment` with the actor, the reason and the time, and SHALL win over the record's override property and the schema's category for retention, nomination and routing. The nomination SHALL be derived again at once (trigger `reclassify`, with the actor and reason), and the act SHALL be written to the audit trail as `archival.classification_changed`.

#### Scenario: an archivist assigns a category
@e2e exclude no screen exists yet for assigning a record's selectielijst category (PUT /api/archival/objects/{id}/classification)

- **GIVEN** a record of a schema with category `1.1`, and selectielijst rows `1.1` (P5Y, destroy) and `2.3` (P20Y, retain)
- **WHEN** an archivist sends `{"classification": "2.3", "reason": "besluit 12"}`
- **THEN** the answer is 200 with the category and the new nomination, which names row `2.3` and trigger `reclassify`
- **AND** the record's retention holds `classificationAssignment.classification` `2.3`, a later nomination at its terminal state still names row `2.3`, and the audit trail has `archival.classification_changed` with the reason

#### Scenario: what is refused
@e2e exclude an HTTP contract (400/401/403/404/409 on PUT /api/archival/objects/{id}/classification) with no screen of its own; asserted by PHPUnit

- **WHEN** the caller is not an archivist or admin (403), is not signed in (401), sends no reason (400), sends a category that is not text (400), names a record that does not exist (404), or names a category without a selectielijst row (400, naming it)
- **THEN** nothing is written
- **AND** a record whose schema declares no archiving answers 409 and keeps its retention block as it was

#### Scenario: removing the assignment
@e2e exclude no screen exists yet for removing a record's selectielijst category assignment (PUT /api/archival/objects/{id}/classification)

- **WHEN** an archivist sends `{"classification": null, "reason": "teruggedraaid"}`
- **THEN** the assignment is removed and the nomination is derived again from the record's override property or the schema's category

### Requirement: An archivist lists the records under an active legal hold

`GET /api/archival/legal-holds` SHALL list every record whose `retention.legalHold` is active, across the magic tables and the legacy blob table, each with its active holds. A released hold SHALL NOT be listed. When the scan stops at its cap the answer SHALL say `truncated: true`. Only an archivist or an administrator SHALL get the list.

#### Scenario: one held record among three
- **GIVEN** a record with an active hold, one with a released hold and one without a hold
- **WHEN** an archivist asks for the legal holds
- **THEN** the answer SHALL list the first record with its hold and `total` 1
- @e2e exclude no screen of its own: the answer is an API read; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Archival\LegalHoldListTest::testListsTheHeldRecordsWithTheirActiveHolds

### Requirement: The archiving work has one overview read (REQ-AOV-001)

`GET /api/archival/overview` SHALL answer, for an archivist or an admin, `counts` (`destructionLists`, `awaitingApproval`, `legalHolds`, `transfers`, `selectionListVersions`), `destructionLists` (each with `uuid`, `title`, `summary`, `createdBy`, `createdByName`, `status`, `statusLabel`, `entryCount`, `excludedCount`), `legalHolds` (each record with an active hold: `uuid`, `title`, `reason`, `placedBy`, `placedDate`) with `legalHoldsTruncated`, `heldOffLists` (the records left off the open lists), `transfers`, `edepot` (the last completed transfer, its record count and package format, and the last failed attempt) and `selectionList` (the version in force and its category count). It SHALL refuse anybody else with 403 and an anonymous caller with 401. When no destruction list register is configured it SHALL say so with `configured: false` rather than answer an empty list.

#### Scenario: an archivist reads the overview
@e2e exclude an HTTP contract (counts on GET /api/archival/overview, which the Archival page does not draw) with no screen of its own; asserted by PHPUnit

- **GIVEN** two destruction lists, one in review and one completed, and one record with an active legal hold
- **WHEN** an archivist calls `GET /api/archival/overview`
- **THEN** `counts.destructionLists` is 2, `counts.awaitingApproval` is 1, `counts.legalHolds` is 1 and each list carries a title and a translated status

#### Scenario: somebody who is not an archivist is refused
@e2e exclude an HTTP contract (403 on GET /api/archival/overview for a non-archivist) with no screen of its own; asserted by PHPUnit

- **GIVEN** a signed-in user outside the `archivaris` group who is not an admin
- **WHEN** they call `GET /api/archival/overview`
- **THEN** the answer is 403 and nothing is read

### Requirement: The archiving work has a page (REQ-AOV-002)

OpenRegister SHALL declare a page `Archival` at `/archival`, in the Administration menu group, as board `OrArchivering` draws it: a header with the primary action, tabs for destruction lists, legal holds, e-Depot transfers and the selection list, a notice for records held off a list, and fact cards for the e-Depot and the selection list. Every widget SHALL read `GET /api/archival/overview`; approve and reject on a destruction list SHALL call the existing approve and reject endpoints.

#### Scenario: the page is in the menu and reads the overview

- **GIVEN** the merged manifest
- **WHEN** the navigation is built
- **THEN** an `Archival` entry sits in the Administration group and its page's widgets read `/apps/openregister/api/archival/overview`
- @e2e exclude {navigation and widget wiring are manifest config; asserted by vitest:src/tests/archival-overview-page.spec.js "sits in the Administration group with a registered icon" and "reads every list and fact card from the overview endpoint" (the Archival menu entry relocates to AdministrationGroup, and every list and fact card reads the overview endpoint under its /api/v1/ alias)}

### Requirement: A destruction list can be drawn up from the page (REQ-AOV-003)

`POST /api/archival/destruction-lists/draw-up` SHALL draw up a destruction list now from every record the daily destruction sweep would put on one (eligible today and not on an open list), through the same creator as `POST /api/archival/destruction-lists`. It SHALL answer 201 with the list's `uuid`, `status` and `entryCount`, 422 when nothing may be destroyed now, 409 when no destruction list register is configured, and refuse anybody but an archivist or an admin. The page's primary action "Create destruction list" SHALL call it.

#### Scenario: an archivist draws up a list

- **GIVEN** two records past their disposal date, one of them already on an open list
- **WHEN** an archivist presses "Create destruction list"
- **THEN** a list is drawn up holding the other record, and the page reads again

#### Scenario: nothing is eligible

- **GIVEN** no record past its disposal date
- **WHEN** an archivist presses "Create destruction list"
- **THEN** the answer is 422 and no list is written

### Requirement: A destruction list names the linked records its entries clash with

When a destruction list is created, each entry SHALL carry `linkConflicts`: the linked records, not on the same list, that make destroying the entry's record a conflict. A linked record SHALL be a conflict when it is nominated `bewaren`, has a later archive date, has no archive date yet, is under an active legal hold, or derives its own archive date from the entry's record through a relation-based method. Links SHALL be looked up in both directions, at most 50 each way per entry, with `linkConflictsTruncated` set when more exist. Each conflict SHALL name the linked record's uuid, title, schema, nomination, archive date, the kind of conflict and its direction. The list SHALL carry `linkConflictCount`.

#### Scenario: a case with a permanently kept decision is flagged
@e2e exclude an HTTP contract (linkConflicts on GET /api/archival/destruction-lists/{id}); no screen exists yet for a destruction list's entries

- **GIVEN** case `Z-2019-0042` with archive date 2026-09-01 and nomination `vernietigen`, and decision `B-2019-0007`, nominated `bewaren`, that references the case
- **WHEN** the destruction check puts the case on a new list and a records officer calls `GET /api/archival/destruction-lists/{id}`
- **THEN** the case's entry carries one conflict of kind `linked-kept-permanently`, direction `incoming`, naming `B-2019-0007`

#### Scenario: a sub-case that takes its date from the case is flagged
@e2e exclude a computation rule (linked-derives-date-from-this conflict); no screen exists yet for a destruction list's entries

- **GIVEN** a sub-case whose schema derives its brondatum with method `hoofdzaak` from the case on the list, and which is not on the list itself
- **WHEN** a records officer reads the list
- **THEN** the case's entry carries a conflict of kind `linked-derives-date-from-this` naming the sub-case

#### Scenario: records destroyed together do not warn about each other
@e2e exclude a computation rule (no conflict between records on the same list); no screen exists yet for a destruction list's entries

- **GIVEN** a case and its only linked document on the same destruction list, with the same archive date
- **WHEN** a records officer reads the list
- **THEN** neither entry carries a conflict about the other

### Requirement: Conflicts are current when a reviewer reads them

`GET /api/archival/destruction-lists/{id}` and `GET /api/archival/reviews/pending` SHALL recompute the conflicts of the entries they return and SHALL include the moment of that check as `linkConflictsCheckedAt`. The recomputation SHALL NOT change the stored list.

#### Scenario: a date moved on another list shows up

- **GIVEN** a list created on Monday with no conflict for case `Z-2019-0042`, and on Tuesday a reviewer on another list retains a linked document with a new date in 2035
- **WHEN** the case's reviewer opens their worklist with `GET /api/archival/reviews/pending` on Wednesday
- **THEN** the case's entry shows a `linked-kept-longer` conflict naming the document and its 2035 date
- @e2e exclude {not in tests/e2e/ci/destruction-linked-conflict.spec.ts, which covers the kept-permanently path; a date moved on a second list is not run end to end}

### Requirement: Destroying over a conflict needs an explicit acknowledgement

`POST /api/archival/destruction-lists/{id}/entries/{entryId}/decision` with answer `destroy` on an entry that has conflicts SHALL be refused with 422 listing the conflicts unless the request carries `acknowledgeConflicts: true`. The refusal SHALL happen before anything is applied to the record. An acknowledged answer SHALL record `overriddenConflicts` in the list's decision history and their count in the `archival.review_decided` audit row. The approval of the list SHALL record `destroyedOverConflict`, the number of entries destroyed over an acknowledged conflict.

#### Scenario: a reviewer is stopped and shown what they would override
@e2e exclude an HTTP contract (422 on POST /api/archival/destruction-lists/{id}/entries/{entryId}/decision); no screen exists yet for answering an entry

- **GIVEN** case `Z-2019-0042` on a list with a `linked-kept-permanently` conflict, assigned to a records officer
- **WHEN** they post `{"answer": "destroy", "reason": "Termijn verstreken"}` to its decision endpoint
- **THEN** the response is 422 listing the conflict with decision `B-2019-0007`
- **AND** the record is not changed and the list's decision history is unchanged

#### Scenario: an acknowledged destroy is recorded with what it overrode
@e2e exclude an HTTP contract (overriddenConflicts on the entry decision route); no screen exists yet for answering an entry

- **GIVEN** the same entry
- **WHEN** the records officer posts `{"answer": "destroy", "reason": "Besluit bevat de zaakgegevens zelf", "acknowledgeConflicts": true}`
- **THEN** the response is 200 and the decision in the history carries `overriddenConflicts` with the conflict with `B-2019-0007`
- **AND** when the list is approved, the approval records `destroyedOverConflict` 1

#### Scenario: retaining needs no acknowledgement
@e2e exclude an HTTP contract (retain on the entry decision route needs no acknowledgeConflicts); no screen exists yet for answering an entry

- **GIVEN** the same entry
- **WHEN** the records officer answers `retain` with a new date and a reason
- **THEN** the answer is recorded without `acknowledgeConflicts`

### Requirement: An archivist sets one record's category through the archival API

OpenRegister SHALL answer `PUT /api/archival/objects/{id}/classification` with a `classification`
and a `reason` for a member of the `archivaris` group or an administrator. It SHALL write the
category into the override property the record's schema declares and apply it exactly as a save
applies that property: a category without a selectielijst row SHALL be refused with 422 and a
record already nominated at its terminal state SHALL keep its category (409). A schema that
declares no override property SHALL answer 409. Every accepted write SHALL be recorded on the
record as `archival.classification_set` with the previous category, the new one and the reason.

#### Scenario: A records manager corrects a record's category
- **GIVEN** a schema with `archive.classification` `1.1` and `classificationProperty` `selectielijstCategorie`
- **AND** a live record on it
- **WHEN** an archivist sends `classification` `1.2` and a reason
- **THEN** the record's `selectielijstCategorie` is `1.2` and its retention follows category `1.2`
- **AND** an `archival.classification_set` audit row names `1.1`, `1.2` and the reason
- @e2e exclude covered by tests/Unit/Controller/ArchivalClassificationControllerTest.php::testAnArchivistSetsTheCategoryThroughTheOverrideProperty (phpunit; the override property moves 1.1 -> 1.2, retention is re-derived, and the archival.classification_set row carries from, to and reason)

#### Scenario: Someone who is not an archivist
- **WHEN** a user outside `archivaris` who is not an administrator sends the request
- **THEN** it is refused with 403 before the record is read
- @e2e exclude covered by tests/Unit/Controller/ArchivalClassificationControllerTest.php::testAnyoneElseIsRefused (phpunit; 403 and the reader is never asked for the record)

#### Scenario: A category nobody can resolve
- **WHEN** an archivist sends a category no selectielijst row answers
- **THEN** it is refused with 422 and the record is not stored
- @e2e exclude covered by tests/Unit/Controller/ArchivalClassificationControllerTest.php::testAnUnknownCategoryIs422AndNothingIsStored (phpunit)
