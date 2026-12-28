---
status: done
---
# Deletion Audit Trail

# Deletion Audit Trail
## Purpose

Provide a comprehensive audit and lifecycle management system for all deletion operations in OpenRegister, encompassing soft delete (marking objects as deleted without physical removal), configurable retention before permanent purge, restore from soft delete, cascade delete tracking, and full GDPR-compliant audit trail entries. The spec ensures that every deletion -- whether user-initiated, cascade-triggered, or system-scheduled -- is recorded with sufficient context to reconstruct what happened, why, and by whom, satisfying Dutch government compliance requirements (BIO, AVG/GDPR Article 30, Archiefwet 1995, NEN-ISO 16175-1:2020).

This spec builds on the existing soft-delete infrastructure (`ObjectEntity.deleted`, `DeleteObject`, `DeletedController`) and integrates tightly with the immutable audit trail (`audit-trail-immutable` spec), archiving/destruction lifecycle (`archivering-vernietiging` spec), and referential integrity enforcement (`referential-integrity` spec).

## Requirements

### Requirement: Deletions MUST use soft delete by default, marking objects as deleted without physical removal

All delete operations via the API MUST perform a soft delete by setting the `deleted` JSON field on `ObjectEntity` with metadata about the deletion. The object MUST remain in the database and be excluded from normal queries but retrievable through the trash/deleted objects API.

#### Scenario: User-initiated soft delete via API
@e2e exclude an HTTP contract (DELETE /api/objects/{register}/{schema}/{id} writing deletedBy, deletedAt, objectId and organisation into ObjectEntity.deleted) with no screen of its own; asserted by PHPUnit
- **GIVEN** object `melding-1` exists in schema `meldingen` within register `gemeente`
- **AND** user `behandelaar-1` is authenticated
- **WHEN** `DELETE /api/objects/{register}/{schema}/melding-1` is called
- **THEN** `DeleteObject::delete()` MUST set `ObjectEntity.deleted` to a JSON object containing:
  - `deletedBy`: `behandelaar-1`
  - `deletedAt`: ISO 8601 timestamp of the deletion
  - `objectId`: the UUID of `melding-1`
  - `organisation`: the active organisation of the deleting user (resolved via `OrganisationMapper::getActiveOrganisationWithFallback()`)
- **AND** the object MUST remain in the database (soft delete, not physical removal)
- **AND** `MagicMapper::update()` MUST persist the updated entity with register and schema context

#### Scenario: Soft-deleted object excluded from normal queries
@e2e exclude an HTTP contract (GET /api/objects/{register}/{schema} omitting soft-deleted objects from results and facet counts) with no screen of its own; asserted by PHPUnit
- **GIVEN** object `melding-1` has been soft-deleted (its `deleted` field is non-null)
- **WHEN** a user queries `GET /api/objects/{register}/{schema}` without the `_deleted` parameter
- **THEN** `MagicMapper` MUST exclude `melding-1` from results via the `_deleted IS NULL` filter condition
- **AND** the object MUST NOT appear in search results, facet counts, or collection responses

#### Scenario: Soft-deleted object still accessible with includeDeleted flag
@e2e exclude a PHP service call (MagicMapper::find() with includeDeleted returning @self.deleted metadata) with no screen of its own; asserted by PHPUnit
- **GIVEN** object `melding-1` has been soft-deleted
- **WHEN** `MagicMapper::find()` is called with `includeDeleted: true`
- **THEN** the object MUST be returned with its `deleted` metadata intact
- **AND** the `@self.deleted` field in the JSON response MUST contain the deletion metadata

#### Scenario: System user deletion when no user session exists
- **GIVEN** a background job or system process triggers a deletion without an active user session
- **WHEN** `DeleteObject::delete()` resolves the user context
- **THEN** `deletedBy` MUST be set to `system`
- **AND** `organisation` MUST be set to `null` (no active organisation can be resolved)
- @e2e exclude covered by tests/Unit/Service/Object/DeleteObjectTest.php::testDeleteSetsDeletedBySystemWhenNoUser (phpunit)

#### Scenario: Cache invalidation after soft delete
@e2e exclude a PHP service call (CacheHandler::invalidateForObjectChange() on soft_delete, tolerant of a missing Solr) with no screen of its own; asserted by PHPUnit
- **GIVEN** object `melding-1` is soft-deleted
- **WHEN** `CacheHandler::invalidateForObjectChange()` is called with `operation: 'soft_delete'`
- **THEN** collection caches and facet caches for the object's register and schema MUST be invalidated
- **AND** if cache invalidation fails (e.g., Solr not configured), the soft delete MUST still succeed

### Requirement: The system MUST support configurable retention periods before purge

Soft-deleted objects MUST have a configurable retention period after which they become eligible for permanent purge. The `ObjectEntity::delete()` method MUST calculate a `purgeDate` based on the configured retention period, and a background job MUST handle automated purging.

#### Scenario: Purge date calculated from retention period
@e2e exclude a PHP service call (ObjectEntity::delete() storing purgeDate and retentionPeriod in the deletion metadata) with no screen of its own; asserted by PHPUnit
- **GIVEN** the retention settings specify `objectDeleteRetention` of 30 days
- **AND** user `admin` deletes object `zaak-100` on 2026-03-19
- **WHEN** `ObjectEntity::delete()` is called with `retentionPeriod: 30`
- **THEN** the `deleted` field MUST include `purgeDate: "2026-04-18T..."` (creation date + 30 days)
- **AND** `retentionPeriod: 30` MUST be stored in the deletion metadata

#### Scenario: Schema-level retention override
- **GIVEN** the global `objectDeleteRetention` is 30 days
- **AND** schema `vertrouwelijk-dossier` has `archive.deleteRetention: 365` (1 year)
- **WHEN** an object in `vertrouwelijk-dossier` is deleted
- **THEN** the `purgeDate` MUST be calculated as deletion date + 365 days
- **AND** the schema-level setting MUST override the global default
- @e2e exclude covered by tests/Unit/Service/Deletion/DeletionWindowServiceTest.php::testASchemaRetentionOfAYearSetsThePurgeDateAYearOut (phpunit)

#### Scenario: Retention period configurable via settings API
- **GIVEN** an admin updates retention settings via `PUT /api/settings/retention`
- **WHEN** `objectDeleteRetention` is set to `7776000000` (90 days in milliseconds)
- **THEN** all subsequent deletions MUST use the new 90-day retention period for `purgeDate` calculation
- **AND** existing soft-deleted objects MUST retain their original `purgeDate`
- @e2e exclude covered by tests/Unit/Service/Deletion/DeletionWindowServiceTest.php::testANewRetentionAppliesToLaterDeletionsOnly (phpunit)

#### Scenario: Government records enforce minimum retention
- **GIVEN** a register marked as `archive.governmentRecord: true`
- **WHEN** an admin attempts to set `objectDeleteRetention` below 10 years
- **THEN** the system MUST reject the setting with a validation error
- **AND** the minimum retention period for government records MUST be enforced per Archiefwet 1995

### Requirement: Soft-deleted objects MUST be restorable through the trash API

The `DeletedController` MUST provide endpoints for listing, restoring, and permanently deleting soft-deleted objects. Restoration MUST clear the `deleted` metadata and make the object visible in normal queries again.

#### Scenario: Restore a single soft-deleted object
- **GIVEN** object `melding-1` has been soft-deleted with `deleted.deletedBy: "admin"`
- **WHEN** `POST /api/deleted/melding-1/restore` is called
- **THEN** `DeletedController::restore()` MUST clear the `deleted` field by setting it to `null` via direct SQL update
- **AND** the object MUST become visible in normal queries (the `_deleted IS NULL` filter MUST match)
- **AND** the response MUST return `{"success": true, "message": "Object restored successfully"}`
- @e2e exclude covered by tests/Unit/Controller/DeletedControllerTest.php::testRestoreSuccess (phpunit)

#### Scenario: Restore multiple soft-deleted objects in bulk
- **GIVEN** objects `melding-1`, `melding-2`, and `melding-3` are soft-deleted
- **WHEN** `POST /api/deleted/restore` is called with body `{"ids": ["melding-1", "melding-2", "melding-3"]}`
- **THEN** `DeletedController::restoreMultiple()` MUST restore all three objects
- **AND** the response MUST include `{"restored": 3, "failed": 0, "notFound": 0}`
- @e2e exclude covered by tests/Unit/Controller/DeletedControllerTest.php::testRestoreMultipleSuccess (phpunit)

#### Scenario: Restore non-deleted object returns error
@e2e exclude an HTTP contract (400 on POST /api/deleted/{id}/restore of a non-deleted object) with no screen of its own; asserted by PHPUnit
- **GIVEN** object `melding-4` exists but is NOT soft-deleted
- **WHEN** `POST /api/deleted/melding-4/restore` is called
- **THEN** the response MUST return HTTP 400 with `{"error": "Object is not deleted"}`

#### Scenario: Restore object not found returns error
@e2e exclude an HTTP contract (500 on POST /api/deleted/{id}/restore of an unknown id) with no screen of its own; asserted by PHPUnit
- **GIVEN** no object with UUID `nonexistent-uuid` exists
- **WHEN** `POST /api/deleted/nonexistent-uuid/restore` is called
- **THEN** the response MUST return HTTP 500 with an appropriate error message

#### Scenario: Bulk restore with partial failures
@e2e exclude an HTTP contract (partial-failure counts from POST /api/deleted/restore) with no screen of its own; asserted by PHPUnit
- **GIVEN** 5 UUIDs are submitted for restoration, 3 are deleted, 1 is not deleted, 1 does not exist
- **WHEN** `POST /api/deleted/restore` is called with the 5 UUIDs
- **THEN** the response MUST include `{"restored": 3, "failed": 2, "notFound": 1}`

#### Scenario: The trash routes that write ask for the request token
@e2e exclude a security property (requesttoken required on the trash write routes unless OCS-APIRequest is sent) not observable in a page; asserted by PHPUnit
- **GIVEN** a user signed in to the web interface
- **WHEN** `POST /api/deleted/{id}/restore`, `POST /api/deleted/restore`, `DELETE /api/deleted/{id}` or `DELETE /api/deleted` arrives with the session cookie but without a valid `requesttoken`
- **THEN** Nextcloud refuses it before the controller runs
- **AND** the trash page sends the token on each of these calls
- **AND** a client that sends `OCS-APIRequest: true` (a script signing in with basic auth or an app password) is not asked for it; without that header and without the token the call is refused

### Requirement: Permanent deletion (purge) MUST require prior soft delete and authorization

Objects MUST only be permanently deletable (hard delete) after they have been soft-deleted. The `DeletedController::destroy()` endpoint MUST verify the object is in soft-deleted state before allowing permanent removal. Admin-only access SHOULD be enforced for permanent deletion.

#### Scenario: Permanently delete a soft-deleted object
- **GIVEN** object `melding-1` is soft-deleted (has `deleted` metadata)
- **WHEN** `DELETE /api/deleted/melding-1` is called by an authenticated user
- **THEN** `DeletedController::destroy()` MUST verify that `$object->getDeleted()` is non-null
- **AND** `MagicMapper::delete()` MUST physically remove the object from the database
- **AND** the response MUST return `{"success": true, "message": "Object permanently deleted"}`
- @e2e exclude covered by tests/Unit/Controller/DeletedControllerTest.php::testDestroySuccess (phpunit)

#### Scenario: Reject permanent deletion of non-deleted object
@e2e exclude an HTTP contract (400 on DELETE /api/deleted/{id} of a non-deleted object) with no screen of its own; asserted by PHPUnit
- **GIVEN** object `melding-2` exists but is NOT soft-deleted
- **WHEN** `DELETE /api/deleted/melding-2` is called
- **THEN** the response MUST return HTTP 400 with `{"error": "Object is not deleted"}`

#### Scenario: Permanently delete multiple objects in bulk
- **GIVEN** objects `melding-1`, `melding-2`, and `melding-3` are soft-deleted
- **WHEN** `DELETE /api/deleted` is called with body `{"ids": ["melding-1", "melding-2", "melding-3"]}`
- **THEN** `DeletedController::destroyMultiple()` MUST permanently delete all three
- **AND** the response MUST include `{"deleted": 3, "failed": 0, "notFound": 0}`
- @e2e exclude covered by tests/Unit/Controller/DeletedControllerTest.php::testDestroyMultipleSuccess (phpunit)

#### Scenario: Automated purge of expired soft-deleted objects
- **GIVEN** 10 soft-deleted objects have `purgeDate` before today's date
- **WHEN** the scheduled purge background job runs
- **THEN** all 10 objects MUST be permanently deleted from the database
- **AND** an audit trail entry MUST be created for each purged object with action `system.purge`

### Requirement: Full object snapshot MUST be preserved in the audit trail before deletion

When an object is deleted (soft or hard), the audit trail entry MUST capture the complete state of the object at the time of deletion, ensuring the data can be reconstructed for compliance, investigation, or recovery purposes.

#### Scenario: Audit trail entry for user-initiated deletion
- **GIVEN** object `melding-1` with title `Overlast`, status `afgehandeld`, and 5 custom properties
- **AND** audit trails are enabled (`isAuditTrailsEnabled()` returns `true`)
- **WHEN** the object is soft-deleted
- **THEN** `AuditTrailMapper::createAuditTrail(old: $objectEntity, new: null, action: 'delete')` MUST be called
- **AND** the resulting `AuditTrail` entry MUST contain:
  - `action`: `delete`
  - `object`: the internal ID of the deleted object
  - `objectUuid`: the UUID of the deleted object
  - `schema`: the internal ID of the schema
  - `register`: the internal ID of the register
  - `user`: the UID of the deleting user (or `System` for automated deletions)
  - `userName`: the display name of the deleting user
  - `session`: the PHP session ID
  - `request`: the Nextcloud request ID
  - `ipAddress`: the client's remote address
  - `size`: the byte size of the serialized object (via `strlen(serialize($objectEntity->jsonSerialize()))`, minimum 14 bytes)
  - `expires`: 30 days from creation (default)
- **AND** the full object state MUST be recoverable from the audit trail entry's reference to the old object

#### Scenario: The delete entry keeps the values after the row is purged (#4299)
- **GIVEN** object `melding-1` with title `Overlast` and status `afgehandeld`, and a bound folder `4711`
- **WHEN** the object is soft-deleted, as a plain delete, a referential-integrity root delete or a cascade delete
- **THEN** the entry's `changed` MUST hold every property value the object held as `{"old": <value>, "new": null}` (`title`, `status`, ...), within the same payload cap as an update
- **AND** for a soft delete of an object with a bound folder, `changed.keptFolder` MUST name the folder id: the folder stays so a restore brings the files back
- **AND** a destruction whose scope declares `auditContent` MUST tombstone this entry like any other content-bearing row

#### Scenario: Audit trail entry includes cascade context metadata
@e2e exclude a PHP service call (DeleteObject::delete() writing cascadeContext into the audit trail entry) with no screen of its own; asserted by PHPUnit
- **GIVEN** object `order-1` is deleted as part of a CASCADE operation triggered by deletion of `person-1`
- **WHEN** `DeleteObject::delete()` is called with `cascadeContext` metadata
- **THEN** the audit trail entry MUST have `action`: the cascade context's `action_type` (e.g., `referential_integrity.cascade_delete`)
- **AND** the `changed` field MUST include:
  - `triggeredBy`: `referential_integrity`
  - `cascadeContext.triggerObject`: UUID of `person-1`
  - `cascadeContext.triggerSchema`: slug of the person schema
  - `cascadeContext.action_type`: `referential_integrity.cascade_delete`
  - `cascadeContext.property`: the property name that created the reference

#### Scenario: Audit trail for root deletion with referential integrity summary
@e2e exclude a PHP service call (DeleteObject::delete() writing the root_delete action and cascade counts) with no screen of its own; asserted by PHPUnit
- **GIVEN** deleting `person-1` triggers CASCADE on 3 orders, SET_NULL on 2 tasks, and SET_DEFAULT on 1 contract
- **WHEN** `DeleteObject::delete()` is called with cascade context for the root object
- **THEN** the root deletion audit entry MUST have `action_type`: `referential_integrity.root_delete`
- **AND** the cascade context MUST include:
  - `cascadeDeleteCount`: 3
  - `setNullCount`: 2
  - `setDefaultCount`: 1

#### Scenario: No audit trail when audit trails are disabled
- **GIVEN** `auditTrailsEnabled` is set to `false` in retention settings
- **WHEN** an object is deleted
- **THEN** `isAuditTrailsEnabled()` MUST return `false`
- **AND** `createAuditTrail()` MUST NOT be called
- **AND** the deletion MUST still succeed (audit trail is not a prerequisite for deletion)
- @e2e exclude covered by tests/Unit/Service/Object/DeleteObjectTest.php::testDeleteSkipsAuditTrailWhenDisabled (phpunit)

### Requirement: CASCADE deletions MUST create individual AuditTrail entries with trigger context

Each object deleted via CASCADE referential integrity MUST produce its own AuditTrail entry that traces back to the original trigger object, enabling full reconstruction of the cascade chain.

#### Scenario: Single cascade deletion
- **GIVEN** schema `order` with property `assignee` referencing schema `person` with `onDelete: CASCADE`
- **AND** order `order-1` references person `person-1`
- **WHEN** person `person-1` is deleted
- **THEN** an AuditTrail entry MUST be created for `order-1` with:
  - `action`: `referential_integrity.cascade_delete`
  - `objectUuid`: UUID of `order-1`
  - `changed.triggeredBy`: `referential_integrity`
  - `changed.cascadeContext.triggerObject`: UUID of `person-1`
  - `changed.cascadeContext.triggerSchema`: slug of the `person` schema
  - `changed.cascadeContext.property`: `assignee`
  - `user`: the user who initiated the original person deletion
- @e2e exclude audit-row logic with no screen of its own; asserted by phpunit:Db\AuditTrailMapperBulkTest::testASingleCascadeRowNamesTheTriggerThePropertyAndTheDeleter and phpunit:Service\Object\ReferentialIntegrityBatchCascadeTest::testBatchedCascadeResolvesSoftDeletesAndAuditsOnce

#### Scenario: Chain cascade deletion across multiple levels
- **GIVEN** person -> order (CASCADE) -> order-line (CASCADE)
- **WHEN** person `person-1` is deleted
- **THEN** AuditTrail entries MUST be created for both the order deletion AND each order-line deletion
- **AND** each entry's `cascadeContext.triggerObject` MUST trace back to the root trigger: `person-1`
- **AND** `DeleteObject::getLastCascadeCount()` MUST return the total count of cascade-affected objects
- @e2e exclude cascade and audit logic with no screen of its own; asserted by phpunit:Service\Object\ReferentialIntegrityOnDeleteActionsTest::testAChainCascadeAuditsEveryLevelAgainstTheRootTrigger and phpunit:Service\Object\DeleteObjectCascadeCountingTest::testCascadeCountLeavesRetainedRecordsOut

#### Scenario: Cascade deletion within database transaction
- **GIVEN** person `person-1` has 5 related orders with CASCADE
- **WHEN** person `person-1` is deleted
- **THEN** `DeleteObject::executeIntegrityTransaction()` MUST wrap all operations in `IDBConnection::beginTransaction()` / `commit()`
- **AND** if any cascade operation fails, `IDBConnection::rollBack()` MUST be called
- **AND** ALL objects (including the root) MUST remain unchanged on failure
- @e2e exclude covered by tests/Unit/Service/Object/DeleteObjectCascadeChildChecksTest.php::testAFailingCascadeRollsBackAndLeavesTheRootUnwritten (phpunit)

#### Scenario: Skip already soft-deleted objects during cascade
- **GIVEN** order `order-2` is already soft-deleted (has non-null `deleted` field)
- **AND** person `person-1` has CASCADE referencing `order-2`
- **WHEN** person `person-1` is deleted
- **THEN** `ReferentialIntegrityService` MUST skip `order-2` during cascade processing
- **AND** no duplicate audit trail entry MUST be created for `order-2`
- @e2e exclude covered by tests/Unit/Service/Object/ReferentialIntegrityOnDeleteActionsTest.php::testACascadeSkipsAnAlreadySoftDeletedDependent (phpunit)

### Requirement: SET_NULL and SET_DEFAULT actions MUST create AuditTrail entries

Each property modification via SET_NULL or SET_DEFAULT referential integrity MUST produce an AuditTrail entry recording the previous value, new value, trigger context, and affected property.

#### Scenario: SET_NULL on single property
- **GIVEN** schema `order` with property `assignee` referencing schema `person` with `onDelete: SET_NULL`
- **AND** order `order-1` has `assignee` = `person-1`
- **WHEN** person `person-1` is deleted
- **THEN** an AuditTrail entry MUST be created with:
  - `action`: `referential_integrity.set_null`
  - `objectUuid`: UUID of `order-1`
  - `changed`: containing `property: "assignee"`, `previousValue: "person-1"`, `newValue: null`, `triggerObject: "person-1"`, `triggerSchema: "person"`
- @e2e exclude covered by tests/Unit/Service/Object/ReferentialIntegrityServiceTest.php::testApplyDeletionActionsLogsSetNullAuditTrail (phpunit)

#### Scenario: SET_DEFAULT on single property
- **GIVEN** schema `order` with property `assignee` referencing schema `person` with `onDelete: SET_DEFAULT`
- **AND** the property has `default: "system-user-uuid"`
- **AND** order `order-1` has `assignee` = `person-1`
- **WHEN** person `person-1` is deleted
- **THEN** an AuditTrail entry MUST be created with:
  - `action`: `referential_integrity.set_default`
  - `objectUuid`: UUID of `order-1`
  - `changed`: containing `property: "assignee"`, `previousValue: "person-1"`, `defaultValue: "system-user-uuid"`, `triggerObject: "person-1"`, `triggerSchema: "person"`
- @e2e exclude {an audit row with no screen of its own; asserted by phpunit:Service\Object\ReferentialIntegrityOnDeleteActionsTest::testSetNullAndSetDefaultEachWriteTheirAuditEntry (the set_default row on contract-1 carries property, previousValue, defaultValue, triggerObject and triggerSchema)}

#### Scenario: SET_NULL on array property removes specific UUID
- **GIVEN** schema `team` with property `members` (array type, `items.$ref: "person"`, `onDelete: SET_NULL`)
- **AND** team `team-1` has `members: ["person-1", "person-2", "person-3"]`
- **WHEN** person `person-2` is deleted
- **THEN** `members` MUST be updated to `["person-1", "person-3"]` (UUID removed from array, not entire property nullified)
- **AND** the audit entry MUST record the removed reference: `previousValue: "person-2"` and `newValue: null`
- @e2e exclude {a reference rewrite and its audit row with no screen of their own; asserted by phpunit:Service\Object\ReferentialIntegrityOnDeleteActionsTest::testSetNullOnAnArrayPropertyRemovesOnlyTheDeletedUuid}

### Requirement: RESTRICT blocks MUST create AuditTrail entries and return structured errors

When a deletion is blocked by RESTRICT, an AuditTrail entry MUST record the blocked attempt, and the API MUST return HTTP 409 Conflict with a structured error body listing the blocking references.

#### Scenario: Deletion blocked by RESTRICT
- **GIVEN** schema `order` with property `assignee` referencing schema `person` with `onDelete: RESTRICT`
- **AND** 3 orders reference person `person-1`
- **WHEN** deletion of person `person-1` is attempted
- **THEN** `ReferentialIntegrityService::logRestrictBlock()` MUST create an AuditTrail entry with:
  - `action`: `referential_integrity.restrict_blocked`
  - `objectUuid`: UUID of `person-1` (the object that was NOT deleted)
  - `changed`: containing `blockerCount: 3`, `blockerSchema: "order"`, `blockerProperty: "assignee"`, `reason: "RESTRICT constraint prevents deletion"`
- **AND** `DeleteObject::deleteObject()` MUST throw `ReferentialIntegrityException`
- **AND** the API response MUST be HTTP 409 with `ReferentialIntegrityException::toResponseBody()` listing each blocker's UUID, schema, and property
- @e2e exclude a PHP service call (canDelete analysis, its audit row and the thrown exception) with no screen of its own; asserted by tests/Unit/Service/Object/ReferentialIntegrityOnDeleteActionsTest.php::testARestrictBlockIsAuditedOnTheObjectThatWasNotDeleted (audit entry), tests/Unit/Service/Object/ReferentialIntegrityOnDeleteActionsTest.php::testThreeRestrictingOrdersGiveThreeNamedBlockers (blockers and the 409 body), tests/Unit/Service/Object/DeleteObjectTest.php::testDeleteObjectThrowsWhenDeletionIsBlocked (deleteObject logs the block and throws ReferentialIntegrityException) and tests/Unit/Controller/ObjectsControllerCanDeleteScopeTest.php::testABlockedDeleteAnswersANonAdminOnlyWhatTheyRead (HTTP 409) (phpunit)

#### Scenario: RESTRICT block with multiple blocking schemas
- **GIVEN** person `person-1` is referenced by 2 orders (RESTRICT) and 1 task (RESTRICT)
- **WHEN** deletion of person `person-1` is attempted
- **THEN** the `DeletionAnalysis.blockers` MUST contain entries from both schemas
- **AND** the RESTRICT audit entry MUST record all blocking schemas and their counts
- @e2e exclude a PHP service call (canDelete analysis and its audit row) with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\ReferentialIntegrityServiceTest::testARestrictBlockFromTwoSchemasIsAnalysedAndAuditedPerSchema

#### Scenario: Pre-flight deletion analysis
@e2e exclude a PHP service call (DeleteObject::canDelete() returning a DeletionAnalysis DTO without mutations) with no screen of its own; asserted by PHPUnit
- **GIVEN** person `person-1` has complex referential integrity dependencies
- **WHEN** `DeleteObject::canDelete($object)` is called (without actually deleting)
- **THEN** `ReferentialIntegrityService::canDelete()` MUST return a `DeletionAnalysis` DTO with:
  - `deletable`: `true` or `false`
  - `cascadeTargets`: array of objects that would be cascade-deleted
  - `nullifyTargets`: array of objects that would have properties nullified
  - `defaultTargets`: array of objects that would have properties set to default
  - `blockers`: array of RESTRICT blockers (if any)
  - `chainPaths`: the full graph traversal paths
- **AND** no mutations MUST occur during the pre-flight analysis

### Requirement: Bulk delete operations MUST produce per-object audit trail entries

When multiple objects are deleted in a single bulk operation, each object MUST receive its own audit trail entry, and the response MUST include aggregate counts of all affected objects (including cascades).

#### Scenario: Bulk delete with CASCADE
- **GIVEN** 10 persons are selected for bulk deletion via `DELETE /api/objects/{register}/{schema}`
- **AND** each person has 2 related orders with `onDelete: CASCADE`
- **WHEN** the bulk delete is executed
- **THEN** `ObjectService::deleteObjects()` MUST call `DeleteObject::deleteObject()` for each person individually
- **AND** 30 audit trail entries MUST be created (10 root deletions + 20 cascade deletions)
- **AND** the response MUST include `cascade_count: 20` and the 10 persons in `deleted_uuids`
- @e2e exclude {a bulk API call with no screen of its own; asserted by phpunit:Service\ObjectServiceDeleteObjectsGoldenTest::testDeleteObjectsMatchesGolden case 'several deleted with cascades' (one DeleteObject::deleteObject per uuid, cascade_count the sum of each delete's cascades, every uuid in deleted_uuids) and Service\Object\ReferentialIntegrityOnDeleteActionsTest::testACascadedOrderIsAuditedWithItsCascadeContext (each cascaded object gets its cascade_delete row)}

#### Scenario: Bulk delete with RESTRICT-blocked items
- **GIVEN** 5 persons are selected for bulk deletion
- **AND** 2 persons have RESTRICT-constrained references
- **WHEN** the bulk delete is executed
- **THEN** the 3 unrestricted persons MUST be deleted with their cascades
- **AND** the 2 restricted persons MUST be skipped
- **AND** the response MUST include `skipped_uuids: ["uuid-4", "uuid-5"]` with the restriction reason
- **AND** RESTRICT audit entries MUST be created for the 2 blocked attempts
- @e2e exclude {a bulk API call with no screen of its own; asserted by phpunit:Service\ObjectServiceDeleteObjectsGoldenTest::testDeleteObjectsMatchesGolden case 'restrict' (the blocked uuid lands in skipped_uuids with REFERENTIAL_INTEGRITY_RESTRICT and its blocker count, the rest is still deleted) and Service\Object\ReferentialIntegrityOnDeleteActionsTest::testARestrictBlockIsAuditedOnTheObjectThatWasNotDeleted (the blocked attempt is audited)}

#### Scenario: Bulk delete transaction isolation
- **GIVEN** 100 objects are selected for bulk deletion
- **WHEN** the bulk delete is executed
- **THEN** each object's integrity check and cascade MUST run within its own transaction scope (via `executeIntegrityTransaction()`)
- **AND** a failure on object #50 MUST NOT roll back deletions of objects #1-#49
- **AND** the response MUST report partial success: the deleted objects in `deleted_uuids`, the failed ones in `skipped_uuids` with their reason in `skipped_reasons`
- @e2e exclude {a bulk API call with no screen of its own; asserted by phpunit:Service\Object\DeletionIntegrityAtomicallyTest (each DeleteObject::deleteObject runs its integrity actions and root delete in its own DeletionIntegrity::atomically transaction: false rolls back, true commits) and Service\ObjectServiceDeleteObjectsGoldenTest::testDeleteObjectsMatchesGolden case 'handler fails' (b's failed delete is reported in skipped_uuids with DELETE_FAILED while a stays in deleted_uuids)}

### Requirement: The delete API response MUST include audit trail reference information

The API response for successful deletion operations MUST provide sufficient information for the caller to reference the audit trail entry, enabling downstream systems to correlate the deletion with its audit record.

#### Scenario: Delete response with audit reference
- **GIVEN** object `melding-1` is deleted successfully with audit trails enabled
- **WHEN** the delete API returns
- **THEN** the response SHOULD include the cascade count via `DeleteObject::getLastCascadeCount()`
- **AND** the last audit log entry MUST be attached to the object via `$savedEntity->setLastLog($log->jsonSerialize())`
- @e2e exclude covered by tests/Unit/Service/Object/DeleteObjectTest.php::testSoftDeleteAttachesTheAuditRowToTheEntity (phpunit)

#### Scenario: Delete response without audit (disabled)
- **GIVEN** audit trails are disabled
- **WHEN** an object is deleted
- **THEN** the response MUST still confirm successful deletion
- **AND** no audit reference MUST be included
- @e2e exclude covered by tests/Unit/Service/Object/DeleteObjectTest.php::testDeleteSkipsAuditTrailWhenDisabled (phpunit)

#### Scenario: Cascade delete response includes affected count
- **GIVEN** deleting `person-1` triggers CASCADE on 5 orders
- **WHEN** the delete operation completes
- **THEN** `DeleteObject::getLastCascadeCount()` MUST return 5
- **AND** the API response SHOULD include the cascade count for client-side display
- @e2e exclude covered by tests/Unit/Service/Object/DeleteObjectTest.php::testFiveCascadedDependentsAreCountedAsFive (phpunit)

### Requirement: The trash/recycle bin API MUST support listing, filtering, and statistics for deleted objects

The `DeletedController` MUST provide a full API for managing soft-deleted objects including paginated listing, filtering by schema/register, deletion statistics, and top deleter analytics.

#### Scenario: List all soft-deleted objects with pagination
@e2e exclude an HTTP contract (pagination envelope and updated DESC order of GET /api/deleted) with no screen of its own; asserted by PHPUnit
- **GIVEN** 50 soft-deleted objects exist across multiple schemas
- **WHEN** `GET /api/deleted?_limit=20&_page=1` is called
- **THEN** the response MUST include:
  - `results`: array of 20 soft-deleted objects (serialized with `@self.deleted` metadata)
  - `total`: 50
  - `page`: 1
  - `pages`: 3
  - `limit`: 20
  - `offset`: 0
- **AND** results MUST be sorted by `updated DESC` by default (most recently deleted first)

#### Scenario: Filter deleted objects by schema
@e2e exclude an HTTP contract (schema filter on GET /api/deleted?schema={id}) with no screen of its own; asserted by PHPUnit
- **GIVEN** 30 deleted objects in schema `meldingen` and 20 in schema `taken`
- **WHEN** `GET /api/deleted?schema={schemaId}` is called with the `meldingen` schema ID
- **THEN** only the 30 deleted `meldingen` objects MUST be returned

#### Scenario: Admin sees all deleted objects across organisations
@e2e exclude an HTTP contract (GET /api/deleted lifting multitenancy for admins across organisations) with no screen of its own; asserted by PHPUnit
- **GIVEN** the current user is an admin (verified via `isCurrentUserAdmin()`)
- **WHEN** `GET /api/deleted` is called
- **THEN** multitenancy filtering MUST be disabled for admins
- **AND** deleted objects from all organisations MUST be returned

#### Scenario: Deletion statistics
@e2e exclude an HTTP contract (totalDeleted, deletedToday, deletedThisWeek and oldestDays from GET /api/deleted/statistics) with no screen of its own; asserted by PHPUnit
- **GIVEN** various objects have been deleted over time
- **WHEN** `GET /api/deleted/statistics` is called
- **THEN** the response MUST include:
  - `totalDeleted`: total count of soft-deleted objects
  - `deletedToday`: count of objects deleted today
  - `deletedThisWeek`: count of objects deleted in the last 7 days
  - `oldestDays`: age in days of the oldest soft-deleted object

### Requirement: Search and listing MUST exclude soft-deleted objects by default

All normal object queries (list, search, faceted search) MUST exclude soft-deleted objects unless the caller explicitly requests their inclusion. This ensures deleted objects do not appear in user-facing search results.

#### Scenario: Standard object listing excludes deleted objects
@e2e exclude an HTTP contract (_deleted IS NULL filter and total on GET /api/objects/{register}/{schema}) with no screen of its own; asserted by PHPUnit
- **GIVEN** register `gemeente` contains 100 active objects and 10 soft-deleted objects
- **WHEN** `GET /api/objects/{register}/{schema}` is called
- **THEN** `MagicMapper` MUST apply the `_deleted IS NULL` filter (or `_deleted IS NULL OR _deleted = 'null'::jsonb` for PostgreSQL)
- **AND** only the 100 active objects MUST be returned
- **AND** the `total` count MUST be 100 (excluding deleted)

#### Scenario: Search excludes deleted objects
@e2e exclude an HTTP contract (soft-deleted objects absent from GET /api/objects/{register}/{schema}?_search=...) with no screen of its own; asserted by PHPUnit
- **GIVEN** a soft-deleted object `melding-1` with title `Geluidsoverlast`
- **WHEN** `GET /api/objects/{register}/{schema}?_search=Geluidsoverlast` is called
- **THEN** `melding-1` MUST NOT appear in search results

#### Scenario: Facet counts exclude deleted objects
- **GIVEN** 5 objects with status `afgehandeld`, 2 of which are soft-deleted
- **WHEN** faceted search returns aggregation counts
- **THEN** the count for `afgehandeld` MUST be 3 (not 5)
- @e2e exclude covered by tests/Unit/Db/MagicFacetHandlerTableTermsTest.php::testAnObjectFieldFacetBuildsItsOwnFilteredQuery (phpunit)

#### Scenario: Count queries exclude deleted objects
@e2e exclude a PHP service call (MagicMapper::countAll() excluding soft-deleted objects) with no screen of its own; asserted by PHPUnit
- **GIVEN** 100 total objects, 10 of which are soft-deleted
- **WHEN** `MagicMapper::countAll()` is called without explicit deleted inclusion
- **THEN** the count MUST return 90

### Requirement: AuditTrail entries for all referential integrity actions MUST include the initiating user context

All referential integrity AuditTrail entries (CASCADE, SET_NULL, SET_DEFAULT, RESTRICT) MUST carry the identity of the user who initiated the original deletion that triggered the cascade chain, ensuring accountability even for system-triggered mutations.

#### Scenario: User context propagation through cascade chain
- **GIVEN** user `admin` deletes person `person-1`
- **WHEN** CASCADE actions create AuditTrail entries for affected orders and order-lines
- **THEN** each AuditTrail entry MUST have `user: "admin"` and `userName` set to admin's display name
- **AND** the user context MUST be consistent across all entries in the cascade chain
- @e2e exclude audit rows with no screen of their own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\AuditTrailMapperIntegrityActionTest::testEveryRowOfTheChainCarriesTheDeletersNameAndRequest

#### Scenario: API consumer context via JWT
- @e2e exclude server-side attribution with no screen of its own (a JWT consumer reaches the delete as the Nextcloud user its token maps to in IUserSession); asserted by phpunit:Service\Object\DeletionAttributionTest::testTheActingUser and phpunit:Db\AuditTrailMapperIntegrityActionTest::testEveryRowOfTheChainCarriesTheDeletersNameAndRequest
- **GIVEN** a JWT-authenticated external consumer deletes an object
- **WHEN** cascade actions create AuditTrail entries
- **THEN** each entry MUST have `user` set to the consumer's mapped Nextcloud user ID (resolved via `IUserSession`)

#### Scenario: Session and request context propagation
- **GIVEN** a delete request with session ID `abc123` and Nextcloud request ID `req-456`
- **WHEN** cascade AuditTrail entries are created
- **THEN** each entry MUST carry `session: "abc123"` and `request: "req-456"`
- **AND** the `ipAddress` MUST be the IP of the original requesting client
- @e2e exclude audit rows with no screen of their own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\AuditTrailMapperIntegrityActionTest::testEveryRowOfTheChainCarriesTheDeletersNameAndRequest (session, request and address of the deleting request)

### Requirement: GDPR right to erasure MUST be reconciled with audit trail retention for deletion records

When a data subject exercises their right to erasure (AVG Article 17), deletion audit trail entries MUST balance the obligation to erase personal data with the legal obligation to retain audit records. Audit records are exempt from erasure under AVG Article 17(3)(b) (legal claims) and Article 17(3)(e) (archival in public interest).

#### Scenario: Erasure request for personal data referenced in deletion audit trail
- **GIVEN** a data subject requests erasure of all their personal data
- **AND** deletion audit trail entries exist that reference this person's data in the `changed` field
- **WHEN** the erasure is processed
- **THEN** personal data within the `changed` field of relevant audit entries MUST be pseudonymized (replaced with hashed identifiers)
- **AND** the `user` field MUST NOT be pseudonymized if it refers to the acting official (not the data subject)
- **AND** the audit entry MUST remain in the chain to preserve integrity
- **AND** a new audit entry with action `gdpr.pseudonymized` MUST record the pseudonymization operation

#### Scenario: Distinguish data subject from deleting actor
- **GIVEN** user `medewerker-1` deletes an object containing personal data of citizen `burger-123`
- **WHEN** `burger-123` requests erasure
- **THEN** `medewerker-1` in the `user` field MUST NOT be erased (they are the actor)
- **AND** personal data of `burger-123` in the `changed` field MUST be pseudonymized

#### Scenario: Deletion audit retained during legal hold
- **GIVEN** deletion audit trail entries are subject to a legal hold (per `archivering-vernietiging` spec)
- **WHEN** an erasure request conflicts with the legal hold
- **THEN** pseudonymization MUST still proceed (data minimization)
- **BUT** the audit entry itself MUST NOT be deleted until the legal hold is lifted

### Requirement: NO_ACTION deletions MUST NOT create referential integrity audit entries

The NO_ACTION `onDelete` behavior means no referential integrity action is taken, so no integrity-specific audit entry is needed. The standard `delete` audit entry for the root object MUST still be created.

#### Scenario: No action produces no integrity audit
- **GIVEN** schema `order` with property `assignee` referencing schema `person` with `onDelete: NO_ACTION`
- **WHEN** person `person-1` is deleted
- **THEN** NO AuditTrail entry with action prefix `referential_integrity.*` MUST be created for any order
- **AND** the standard `delete` audit entry for `person-1` MUST still be created
- @e2e exclude a deletion audit with no screen of its own; asserted by phpunit:Service\Object\ReferentialIntegrityOnDeleteActionsTest::testANoActionDependentIsNeitherTouchedNorAudited and Service\Object\DeleteObjectTest::testDeleteCreatesAuditTrailWhenEnabled

#### Scenario: Mixed actions include NO_ACTION properties
- **GIVEN** person `person-1` is referenced by orders (CASCADE) and by tasks (NO_ACTION)
- **WHEN** person `person-1` is deleted
- **THEN** CASCADE audit entries MUST be created for the orders
- **AND** NO integrity audit entries MUST be created for the tasks
- **AND** the tasks MUST retain their now-broken references (eventual consistency)
- @e2e exclude covered by tests/Unit/Service/Object/ReferentialIntegrityOnDeleteActionsTest.php::testANoActionDependentIsNeitherTouchedNorAudited (phpunit)

### Requirement: Batched integrity-cascade deletions MUST be audited with one multi-row INSERT

`ReferentialIntegrityService::applyDeletionActions()` SHALL persist the audit
rows of CASCADE targets soft-deleted through its batched path with ONE
multi-row INSERT (`AuditTrailMapper::insertAuditTrails()`), each row pre-built
through the shared `buildAuditTrail()` row builder with action
`referential_integrity.cascade_delete` and a cascade context folded into the
`changed` column in the exact shape `createAuditTrail()` uses:
`changed.triggeredBy` = `referential_integrity` and `changed.cascadeContext`
with keys `triggerObject` (root object UUID), `triggerSchema` (root schema
slug), `action_type` (`referential_integrity.cascade_delete`) and `property`
(the referencing property from the analysis target).

Audit persistence SHALL remain fail-soft: a failed row build or a failed
multi-row INSERT logs a warning and never aborts the cascade. Targets handled
by the per-object fallback pipeline keep their existing single-row audit
insert and legacy `changed` shape unchanged.

#### Scenario: One multi-row INSERT for N batch-handled cascade targets
- **GIVEN** N CASCADE targets soft-deleted through the batched integrity path
- **WHEN** the audit rows are written
- **THEN** exactly one multi-row INSERT persists N rows
- **AND** each row has action `referential_integrity.cascade_delete` and a
  `changed.cascadeContext` with `triggerObject`, `triggerSchema`,
  `action_type` and `property`
- @e2e exclude covered by tests/Unit/Service/Object/ReferentialIntegrityBatchCascadeTest.php::testBatchedCascadeResolvesSoftDeletesAndAuditsOnce (phpunit)

#### Scenario: Audit failure never aborts the cascade
- **GIVEN** the multi-row audit INSERT throws
- **WHEN** the batched integrity cascade continues
- **THEN** a warning is logged and the soft-deleted targets stay deleted
- **AND** no exception escapes `applyDeletionActions()`
- @e2e exclude covered by tests/Unit/Service/Object/ReferentialIntegrityBatchCascadeTest.php::testAFailingAuditInsertNeverAbortsTheCascade (phpunit)

### Requirement: Cascade trigger context MUST be written in the initial audit INSERT

Audit entries for referential-integrity-triggered deletions SHALL carry their
trigger context (`changed.triggeredBy`, `changed.cascadeContext` with
triggerObject, triggerSchema, action_type and property) in the row as initially
inserted. A post-insert UPDATE to attach context SHALL NOT be used: the ADR-003
hash-chain seal is computed over the inserted row, and any later mutation of
`changed` (or the size recomputation it entailed) breaks chain verification for
that row.

#### Scenario: Cascade-tagged delete writes exactly one audit statement
- **GIVEN** a delete carrying referential-integrity cascade context
- **WHEN** its audit entry is created
- **THEN** one INSERT persists the row including `changed.triggeredBy:
  referential_integrity` and the full `cascadeContext` key set
- **AND** no subsequent UPDATE mutates the row
- **AND** hash-chain verification over the row succeeds
- @e2e exclude a PHP service call (the audit row of a cascade delete) with no screen of its own; asserted by phpunit:Db\AuditTrailMapperCascadeDeleteRowTest::testACascadeTaggedDeleteIsOneRowWrittenOnce (one row, unsealed so the sweep's later seal is the only write after it)

### Requirement: Bulk deletion paths MAY persist per-object audit rows with one multi-row INSERT

Bulk deletion paths (batched legacy cascade, bulk operations) SHALL still produce
one audit entry per deleted object, but MAY persist those entries with a single
multi-row INSERT. Rows persisted this way MUST have the same column shape as
individually-inserted rows and MUST be sealed into the ADR-003 hash chain in
ascending id order so every row's `previousHash` references an already-sealed
predecessor. Sealing remains fail-soft: a hashing failure leaves the row
persisted but unhashed.

#### Scenario: Batched cascade audit rows are hash-chained
- **GIVEN** a legacy cascade that soft-deletes M children in one batch
- **WHEN** their audit entries are persisted
- **THEN** M rows land via one INSERT statement, each with action `delete` and the
  full pre-removal object snapshot semantics of the per-object path
- **AND** the rows are sealed in ascending id order and verify against the chain
- @e2e exclude {a server-side audit contract with no screen; asserted by phpunit:tests/Unit/Db/AuditTrailMapperBulkInsertTest.php 'testInsertAuditTrailsSingleChunk' (M rows land via one multi-row INSERT, left unsealed) and tests/Unit/Service/AuditHashSweepGoldenTest.php 'testSweepRechainsForwardAcrossWindows' (the sweep seals them in ascending id order, each onto its predecessor)}

### Requirement: The recovery window is published, not only computed (REQ-DWD-001)

A soft-deleted object SHALL publish the date from which it may be
destroyed and the number of days remaining. The value SHALL appear on the
object's deletion metadata, in the trash listing and in the refusal a
caller receives when reading the object through the normal path. A restore
before that date SHALL remain a single act and SHALL be recorded with its
actor.

#### Scenario: a caseworker sees how long they have

- **GIVEN** an object soft-deleted today under a 30-day retention
- **WHEN** the trash is listed
- **THEN** the entry names the destroyable-from date and 30 days remaining
- @e2e exclude covered by tests/Unit/Controller/DeletedControllerWindowTest.php::testTheTrashListingNamesTheDateAndTheDaysRemaining (phpunit)

#### Scenario: the refusal says where the object went

- **GIVEN** the same object
- **WHEN** a user reads it through the normal object path
- **THEN** the refusal states that it is deleted and names the destroyable-from date
- @e2e exclude covered by tests/Unit/Service/Deletion/DeletionWindowServiceTest.php::testTheRefusalSaysWhereTheObjectWent and tests/Unit/Controller/ObjectsControllerDeletedRefusalScopeTest.php::testATrashedObjectInScopeGetsTheWindowRefusal (phpunit)

### Requirement: Destruction is a named right and a recorded act (REQ-DWD-002)

Permanently destroying an object SHALL require a right declared in the
permission catalogue rather than an administrator check, and a refusal
SHALL name the rule that refused it. The act SHALL record the actor, the
time, the scope destroyed and the rule it ran under, and that record SHALL
survive the object it describes.

#### Scenario: a caseworker cannot destroy

- **GIVEN** a soft-deleted document and a user without the destroy right
- **WHEN** the user tries to destroy it
- **THEN** the refusal names the missing right and the object is unchanged
- @e2e exclude covered by tests/Unit/Controller/DeletedControllerDestroyRefusalsTest.php::testTheDestroyRightRefusesAnAdministrator (phpunit)

#### Scenario: the record outlives the object

- **GIVEN** a record manager who destroys a soft-deleted object
- **WHEN** the destruction record is read afterwards
- **THEN** it names the actor, the time and what was destroyed
- **AND** the object itself is gone

### Requirement: Destruction has a declared scope (REQ-DWD-003)

A schema SHALL be able to declare what is destroyed with an object: its
versions, its notes, its files, its tasks, its timeline entries and the
audit rows that carry its content. The act SHALL preview that scope with
counts before it runs and SHALL report what was destroyed afterwards. The
evidence that the destruction happened SHALL NOT be inside the scope.

#### Scenario: what hangs off the object goes with it

- **GIVEN** an object with four notes, two files and eleven timeline entries, all inside the declared scope
- **WHEN** it is destroyed
- **THEN** the preview names 4, 2 and 11
- **AND** afterwards none of them resolves

#### Scenario: the proof of destruction remains

- **GIVEN** the same destruction
- **WHEN** the audit trail is read
- **THEN** the destruction entry is present and readable
- @e2e exclude covered by tests/Unit/Controller/DeletedControllerWindowTest.php::testTheDestructionRecordIsReadableAfterTheObjectIsGone (phpunit)

### Requirement: The AVG clock and the Archiefwet clock stay apart (REQ-DWD-004)

An object SHALL carry the date its personal data loses its lawful purpose
and the date its archive retention expires, each with the rule that
produced it. Where the two disagree the object SHALL NOT be destroyed and
the conflict SHALL be reported for a person to decide. An object under a
legal hold SHALL be exempt from both clocks.

#### Scenario: the two dates are readable and separate

- **GIVEN** an object whose processing activity gives an AVG date of 2027 and whose selectielijst gives an archive date of 2032
- **WHEN** the object is read
- **THEN** both dates are returned, each naming its rule
- @e2e exclude covered by tests/Unit/Service/Deletion/RetentionClockServiceTest.php::testTheTwoDatesAreReadableAndSeparate (phpunit)

#### Scenario: a disagreement is reported, not resolved silently

- **GIVEN** the same object when the AVG date has passed and the archive date has not
- **WHEN** the retention pass runs
- **THEN** the object is not destroyed and the conflict is reported naming both rules
- @e2e exclude covered by tests/Unit/Service/Deletion/RetentionClockServiceTest.php::testADisagreementIsReportedNotResolvedSilently (phpunit)

#### Scenario: a hold outranks both clocks

- **GIVEN** an object under a legal hold with both dates in the past
- **WHEN** the retention pass runs
- **THEN** the object is untouched and the hold is named as the reason
- @e2e exclude covered by tests/Unit/Service/Deletion/RetentionClockServiceTest.php::testAHoldOutranksBothClocks (phpunit)

### Requirement: A restore brings back what the delete cascaded, as one act

Restoring a soft-deleted object through `POST /api/deleted/{id}/restore` SHALL,
unless the caller sends `cascade: false`, also restore every object that the
same delete soft-deleted by cascade and that is still soft-deleted from that
delete, and SHALL put back references the delete cleared or defaulted on
surviving objects where the field still holds what the delete wrote. It SHALL
run as one transaction and SHALL record one restore entry for the root and one
per restored dependant naming the root.

#### Scenario: a lead comes back with its activities
@e2e exclude an HTTP contract (POST /api/deleted/{id}/restore returning restored 3 and relinked 1 for a cascaded lead) with no screen of its own; asserted by PHPUnit

- **GIVEN** a sales manager who deleted lead "Acme renewal", which cascaded to two activity objects and cleared the `lead` reference on one quote
- **WHEN** the manager calls `POST /api/deleted/{leadUuid}/restore` inside the recovery window
- **THEN** the response is 200 with `restored` 3 and `relinked` 1
- **AND** the lead, both activities and the quote's `lead` reference are visible again through the normal object API

#### Scenario: a later edit is not overwritten

- **GIVEN** the same delete, after which a colleague set the second quote's `lead` to another lead
- **WHEN** the manager restores "Acme renewal"
- **THEN** the second quote keeps the colleague's value and the response lists it under `skipped.changed`
- @e2e exclude covered by tests/Unit/Service/Deletion/CascadeRestoreServiceTest.php::testAReferenceSetToAnotherValueSinceIsChangedAndLeftAlone and tests/Unit/Controller/DeletedControllerCascadeRestoreTest.php::testARestoreReportsTheCascadeCountsAndRecordsEveryDependant (phpunit)

#### Scenario: one object the caller may not restore stops the act

- **GIVEN** a cascade that took an activity in a schema where the manager has no `update`
- **WHEN** the manager restores the lead
- **THEN** the response is 403 naming one object in that schema, and nothing is restored
- @e2e exclude covered by tests/Unit/Controller/DeletedControllerCascadeRestoreTest.php::testAForbiddenDependantAnswers403AndRecordsNothing and tests/Unit/Service/Deletion/CascadeRestoreServiceTest.php::testAnObjectTheCallerMayNotUpdateIsForbiddenAndNeverNamed (phpunit)

### Requirement: The restore can be previewed

`GET /api/deleted/{id}/restore-preview` SHALL return, without writing, the
objects that would be restored, the references that would be put back, and the
items that would not, each with its reason: changed since, destroyed or out of
window, already restored, or not permitted.

#### Scenario: the manager sees what will come back

- **GIVEN** the deleted lead from above
- **WHEN** the manager opens "Restore with related records" on the Deleted page
- **THEN** the dialog lists two activities to restore, one quote to re-link and one quote changed since, before anything is written

### Requirement: The cascade evidence is findable and lasts as long as the recovery window

Every audit entry written for a cascade delete, a cleared reference or a
defaulted reference SHALL carry the triggering object's uuid in an indexed
field, and entries for cleared or defaulted references SHALL NOT expire before
the triggering object's recovery window ends.

#### Scenario: a reference cleared on day one can be restored on day 60

- **GIVEN** a schema with a 90-day recovery window and a delete that cleared a reference 60 days ago
- **WHEN** the object is restored
- **THEN** the reference is put back, because its `set_null` audit entry has not expired
- @e2e exclude covered by tests/Unit/Db/AuditTrailKeepUntilTest.php::testAClearedReferenceEntryDueToExpireInsideTheWindowIsKeptUntilTheWindowEnds (phpunit)

### Requirement: Schema-teardown cascade MUST audit every object before hard-deleting it

Each object of a schema deleted with the cascade disposition (`DELETE /api/schemas/{id}?deleteObjects=true`) SHALL produce its **own** AuditTrail entry, capturing the object's complete state, written **before** the row is removed.
A single summary entry for the whole cascade SHALL NOT be sufficient.

Audit entries MUST be written through `AuditTrailMapper`, like every other audit row, so that
the seal sweep chains them into ADR-003's SHA-256 hash chain (audit-hash-chain, "Audit rows are
hash-chained by the seal sweep": the insert does not seal, `AuditSealJob` does). Entries MUST be written **inside** the same transaction
that deletes the rows and the schema, so that a rollback discards the entries and a committed
entry always implies a genuinely deleted object.

Audit entries survive the teardown: they live in `openregister_audit_trail`, which is a
separate table and is **not** dropped with the magic table. The deleted objects therefore
remain reconstructible from the audit trail after the schema is gone.

#### Scenario: Each cascaded object produces its own audit entry
- **GIVEN** schema `Cow` has 3 objects
- **WHEN** the schema is deleted with `?deleteObjects=true`
- **THEN** 3 AuditTrail entries are created, one per object, each containing the full
  pre-deletion snapshot of that object
- **AND** each entry carries `action: schema.cascade_delete`, the object's `objectUuid`,
  `changed.triggeredBy: schema_deletion`, `changed.cascadeContext.triggerSchema` set to the
  deleted schema's slug, and `user` set to the actor who initiated the schema deletion
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\SchemaDeletionServiceTest::testEachCascadedObjectProducesItsOwnAuditEntryWithSnapshot

#### Scenario: Audit entries are hash-chained
- **WHEN** cascade audit entries are written
- **THEN** each entry is written through `AuditTrailMapper::writeObjectEvent()`, unsealed, as
  every audit row is
- **AND** the next seal sweep sets its `previousHash` and `hash`, so `verifyChain()` reports it
  as verified once sealed (audit-hash-chain, "A sealed audit row carries a hash")
- @e2e exclude behaviour with no screen of its own; the write through the mapper is asserted by phpunit:Service\SchemaDeletionServiceTest::testEachCascadedObjectProducesItsOwnAuditEntryWithSnapshot and the sweep that seals the rows by phpunit:Service\AuditHashSweepGoldenTest::testSealRowsWritesOneCaseStatement

#### Scenario: Rollback discards the audit entries with the objects
- **GIVEN** a cascade delete is in progress and audit entries have been written
- **WHEN** the row deletion or the schema deletion subsequently fails
- **THEN** the transaction rolls back and no audit entry for the cascade remains
- **AND** the objects and the schema are unchanged
- @e2e exclude behaviour with no screen of its own, asserted by phpunit:Service\SchemaDeletionServiceTest::testPhaseOneFailureRollsEverythingBack (the audit entry is written between beginTransaction and rollBack, never committed, and the table is not dropped)

#### Scenario: Objects remain reconstructible after the table is dropped
- **GIVEN** schema `Cow` was cascade-deleted and its magic table dropped
- **WHEN** the audit trail is queried for the cascade
- **THEN** the full pre-deletion snapshot of every deleted object is still retrievable
- @e2e exclude covered by tests/Unit/Service/SchemaDeletionServiceTest.php::testEachCascadedObjectProducesItsOwnAuditEntryWithSnapshot (phpunit)

### Requirement: Schema teardown is exempt from the prior-soft-delete rule

Requirement 4 ("Permanent deletion (purge) MUST require prior soft delete and authorization")
governs the **per-object trash lifecycle** — `DeletedController::destroy()` purging an object
that is already in the bin. It SHALL NOT apply to schema teardown.

Schema teardown hard-deletes objects directly, without a preceding soft delete. This is
permitted because the schema's magic table is itself dropped as part of the same operation: a
soft-delete tombstone would be written into a table that is destroyed moments later, offering
zero recoverability while producing two audit events per object instead of one. The guarantee
Requirement 4 protects — that nothing disappears without a reconstructible record — is
preserved instead by the per-object audit snapshot, which is written to a table that survives.

Schema teardown MUST still be authorized: it SHALL be gated on `checkSchemaManagePermission()`
for the target schema.

#### Scenario: Cascade hard-deletes without a prior soft delete
- **GIVEN** schema `Cow` has 1 object that has never been soft-deleted
- **WHEN** the schema is deleted with `?deleteObjects=true`
- **THEN** the object is hard-deleted directly, without first being soft-deleted
- **AND** the request is NOT rejected with "Object is not deleted"
- **AND** exactly one audit entry is produced for that object
- @e2e exclude covered by tests/Unit/Service/SchemaDeletionServiceTest.php::testCascadeDeletesObjectsDropsTableAndDeletesSchema and tests/Unit/Service/SchemaDeletionServiceTest.php::testEachCascadedObjectProducesItsOwnAuditEntryWithSnapshot (phpunit)

#### Scenario: Already soft-deleted objects are also removed by the cascade
- **GIVEN** schema `Cow` has 1 live object and 1 already-soft-deleted object
- **WHEN** the schema is deleted with `?deleteObjects=true`
- **THEN** both rows are hard-deleted and the magic table is dropped
- **AND** no row survives the teardown in any state
- @e2e exclude covered by tests/Unit/Service/SchemaDeletionServiceTest.php::testCascadeReadsEveryRowIncludingSoftDeletedOnes and tests/Unit/Service/SchemaDeletionServiceTest.php::testCascadeDeletesObjectsDropsTableAndDeletesSchema (phpunit)

#### Scenario: Cascade without manage permission is refused
- **WHEN** a caller who fails `checkSchemaManagePermission()` requests a cascade delete
- **THEN** the response is HTTP 403 and no object is deleted and no audit entry is written
- @e2e exclude covered by tests/Unit/Controller/SchemasDestroySafetyTest.php::testCascadeWithoutManagePermissionIsRefusedWith403 (phpunit)

### Requirement: Bulk schema-wide object deletion MUST produce per-object audit entries

`ObjectService::deleteObjectsBySchema()` SHALL produce one AuditTrail entry per deleted object, per Requirement 9 — both when reached via `POST /api/bulk/{register}/{schema}/delete-objects` and when used by the schema-teardown cascade.
Because `MagicMapper::deleteObjectsBySchema()` returns only a count, the service MUST collect the
object UUIDs and snapshots **before** issuing the delete.

Snapshot collection and audit writes SHALL be chunked, and schema-derived values SHALL be
resolved once for the whole operation rather than once per object, per ADR-009.

#### Scenario: Bulk delete audits each object
- **GIVEN** a register/schema pair with 5 objects
- **WHEN** `/api/bulk/{register}/{schema}/delete-objects` is called
- **THEN** 5 AuditTrail entries are created, each with the deleted object's full snapshot
- **AND** the response's `deleted_uuids` lists all 5 UUIDs
- @e2e exclude covered by tests/Unit/Service/SchemaDeletionServiceTest.php::testBulkDeleteObjectsBySchemaReturnsCountAndUuids (phpunit)

#### Scenario: Snapshots are collected before deletion
- **WHEN** a schema-wide object delete runs
- **THEN** the objects are read via `findAllInRegisterSchemaTable()` before any row is removed
- **AND** the resulting audit entries contain the objects' pre-deletion state, not empty snapshots
- @e2e exclude covered by tests/Unit/Service/SchemaDeletionServiceTest.php::testEachCascadedObjectProducesItsOwnAuditEntryWithSnapshot (phpunit)

### Requirement: Trash scans pass by tables without rows

The cross-table deleted count and the cross-table deleted listing SHALL NOT
query a magic table that holds no row at all, as decided by one exact count
probe over the tables the scan would read. When the probe fails, every table
SHALL be read as before. The count and the listing SHALL answer exactly what
they answered without the probe.

#### Scenario: A table without rows

- **GIVEN** a register with a lesson table that holds no row and a room table with three deleted rows
- **WHEN** the deleted count is asked
- **THEN** it answers 3 and only the room table is queried for deleted rows
- @e2e exclude covered by tests/Unit/Db/MagicMapper/MagicMapperDeletedRestoreTest.php::testTheDeletedCountPassesByATableWithoutRows (phpunit)

#### Scenario: The probe fails

- **GIVEN** the row probe cannot run
- **WHEN** the deleted listing is asked
- **THEN** every table is read as before
- @e2e exclude covered by tests/Unit/Db/MagicMapper/EmptyTablesTest.php::testAFailedProbeNamesNoTableWithoutRows (phpunit)

### Requirement: The trash list reads its page and its total in one walk

`GET /api/deleted` SHALL take its page and its total from one walk over the
magic tables: the total SHALL be the number of soft-deleted objects that walk
found within the caller's read scope and the filter, before the page is taken,
so it never counts a row the listing would not return. The listing SHALL NOT
run a second, separate count walk.

#### Scenario: A page of a larger bin

- **GIVEN** a bin of three deleted objects the caller may read
- **WHEN** the caller asks for one object at offset one
- **THEN** the answer holds the second-newest object and a total of 3, and every magic table was read once
- @e2e exclude covered by tests/Unit/Db/MagicMapper/MagicMapperDeletedRestoreTest.php::testThePageAndItsTotalComeFromOneWalk (phpunit)

### Requirement: Trash statistics count a window only when the wider one holds rows

`GET /api/deleted/statistics` SHALL count the last seven days only when the
total is above 0, and today only when the last seven days are above 0;
otherwise that number SHALL be 0 without a cross-table walk.

#### Scenario: An empty trash

- **GIVEN** the caller's trash holds no row
- **WHEN** the statistics are asked
- **THEN** all three numbers are 0 and the tables are walked once
- @e2e exclude covered by tests/Unit/Controller/DeletedControllerTest.php::testAnEmptyTrashIsCountedOnce (phpunit)

### Requirement: Trash statistics count every window in one walk

`GET /api/deleted/statistics` SHALL take the total, the last seven days and
today from one walk over the magic tables, reading each table's deleted
markers once within the caller's read scope: the total SHALL count every
marker, and each window the markers its deletion window admits, so every
number equals what a separate count with that window would answer.

#### Scenario: A trash with rows of this week and of today

- **GIVEN** a trash with an object deleted today, one deleted three days ago and one deleted a month ago
- **WHEN** the statistics are asked
- **THEN** they answer 3 in all, 2 this week and 1 today, and every magic table was read once
- @e2e exclude covered by tests/Unit/Db/MagicMapper/MagicMapperDeletedRestoreTest.php::testEveryWindowIsCountedFromOneWalk and tests/Unit/Controller/DeletedControllerTest.php::testStatisticsSuccess (phpunit)

### Requirement: Trash statistics name the top deleters and the oldest deletion from the same walk

The walk that counts the trash SHALL also count its deleted markers per
deleting user (`deletedBy`) and keep the earliest deletion moment
(`deletedAt`). `GET /api/deleted/top-deleters` SHALL answer, to an admin only,
the users who deleted the most objects across the whole trash, most first,
at most ten, users with the same count ordered by name, each as
`{user, count}`; it SHALL never answer users who deleted nothing. A marker
that names no deleting user SHALL count in the totals but under no user.
`GET /api/deleted/statistics` SHALL answer `oldestDays` as the whole days
since the earliest deletion the caller may read, and 0 for an empty trash.

#### Scenario: Two users emptied part of a register

- **GIVEN** a trash where `pieter` deleted three objects, `anna` deleted one and one older row names no deleter
- **WHEN** an admin asks for the top deleters
- **THEN** they answer `pieter` with 3 first and `anna` with 1 second, and nobody else
- @e2e exclude covered by tests/Unit/Db/MagicMapper/DeletedMarkerTallyTest.php::testMarkersAreCountedPerDeleterAndTheOldestIsKept and tests/Unit/Controller/DeletedControllerTest.php::testTopDeleters (phpunit)

#### Scenario: The oldest deletion is a month old

- **GIVEN** a trash whose earliest deletion was 30 days ago
- **WHEN** the statistics are asked
- **THEN** `oldestDays` is 30
- @e2e exclude covered by tests/Unit/Controller/DeletedControllerTest.php::testOldestDaysCountsWholeDaysSinceTheEarliestDeletion (phpunit)

## Current Implementation Status
- **Fully implemented:**
  - `DeleteObject` (`lib/Service/Object/DeleteObject.php`) implements soft delete with:
    - `delete()`: Sets `ObjectEntity.deleted` with `deletedBy`, `deletedAt`, `objectId`, `organisation` metadata; creates audit trail with cascade context tagging; invalidates collection and facet caches via `CacheHandler::invalidateForObjectChange(operation: 'soft_delete')`
    - `deleteObject()`: Orchestrates referential integrity checks via `handleIntegrityDeletion()`, manages cascade count tracking, wraps integrity operations in database transactions via `executeIntegrityTransaction()`
    - `canDelete()`: Pre-flight deletion analysis via `ReferentialIntegrityService::canDelete()` returning `DeletionAnalysis` DTO
    - `getLastCascadeCount()`: Returns count of cascade-affected objects from last deletion
  - `ObjectEntity` (`lib/Db/ObjectEntity.php`) with `deleted` JSON field storing deletion metadata (`deletedBy`, `deletedAt`, `purgeDate`, `retentionPeriod`, `deletedReason`); `delete()` method calculates purge date (currently hardcoded to 31 days, `@todo` at line 927 to use actual `retentionPeriod` parameter)
  - `DeletedController` (`lib/Controller/DeletedController.php`) with complete trash/recycle bin API:
    - `GET /api/deleted` -- list soft-deleted objects with pagination, sorting, filtering
    - `GET /api/deleted/statistics` -- deletion statistics (total, today, this week, oldest deletion in days)
    - `GET /api/deleted/top-deleters` -- top deleters analytics (admin only, from the statistics walk)
    - `POST /api/deleted/{id}/restore` -- restore single object (clears `deleted` via direct SQL)
    - `POST /api/deleted/restore` -- restore multiple objects
    - `DELETE /api/deleted/{id}` -- permanently delete single object
    - `DELETE /api/deleted` -- permanently delete multiple objects
  - `ReferentialIntegrityService` (`lib/Service/Object/ReferentialIntegrityService.php`) creates AuditTrail entries for all integrity actions:
    - `referential_integrity.cascade_delete` -- logged when objects are cascade-deleted
    - `referential_integrity.set_null` -- logged when properties are nullified
    - `referential_integrity.set_default` -- logged when properties are reset to default
    - `referential_integrity.restrict_blocked` -- logged when deletion is blocked by RESTRICT
    - `referential_integrity.root_delete` -- logged for root object with cascade summary counts
  - `AuditTrailMapper::createAuditTrail()` (`lib/Db/AuditTrailMapper.php`) records full deletion context: user, userName, session, request ID, IP address, object size, schema/register IDs, default 30-day expiry
  - `AuditHandler` (`lib/Service/Object/AuditHandler.php`) orchestrates audit trail creation
  - `MagicMapper` (`lib/Db/MagicMapper.php`) excludes soft-deleted objects from normal queries via `_deleted IS NULL` filter; supports `includeDeleted` flag for trash access; PostgreSQL-compatible with `_deleted = 'null'::jsonb` handling
  - Chain cascade deletions tracked with trigger object context via `cascadeContext` parameter
  - User context propagated through cascade chains via `resolveUserContext()`
  - Transaction atomicity via `IDBConnection::beginTransaction()` / `commit()` / `rollBack()` in `executeIntegrityTransaction()`
  - Circular reference detection via visited-set and `MAX_DEPTH = 10` in `ReferentialIntegrityService`

- **NOT fully implemented:**
  - `ObjectEntity::delete()` purge date calculation is hardcoded to 31 days (the `$retentionPeriod` parameter is accepted but not used; see `@todo` at line 927)
  - Automated purge background job for expired soft-deleted objects (no `PurgeExpiredJob` exists)
  - Schema-level delete retention override (retention is global only via `ObjectRetentionHandler`)
  - Restore audit trail entries (restoring an object does not currently create an audit entry)
  - `DeletedController::restoreMultiple()` and `destroyMultiple()` lack register/schema filtering (noted as TODO: "unsafe")
  - GDPR pseudonymization of deletion audit trail entries
  - Delete notification/webhook integration (no `INotifier` notification on deletion)
  - Permanent delete audit trail entry (hard delete via `DeletedController::destroy()` does not create an audit entry)

## Standards & References
- **SQL Standard** -- Referential integrity actions (CASCADE, SET NULL, SET DEFAULT, RESTRICT, NO ACTION) per ISO/IEC 9075
- **AVG / GDPR** -- Article 17 right to erasure with exceptions under Article 17(3)(b) and (e); Article 30 processing records requirement
- **BIO (Baseline Informatiebeveiliging Overheid)** -- Dutch government information security baseline; controls A.12.4.1 (event logging), A.12.4.2 (protection of log information)
- **BIO2** -- Updated BIO framework with enhanced logging requirements
- **Archiefwet 1995** -- Dutch archival law; minimum retention periods for government records
- **NEN-ISO 16175-1:2020** -- Records management standard; audit trail requirements for record-keeping systems
- **NEN 2082** -- Records management audit trail requirements (predecessor to NEN-ISO 16175-1:2020)
- **HTTP 409 Conflict** (RFC 9110) -- For RESTRICT violations preventing deletion
- **HTTP 204 No Content** (RFC 9110) -- Standard response for successful deletion

## Cross-Referenced Specs
- **audit-trail-immutable** -- Defines the immutable audit trail system that deletion audit entries are part of; hash chaining, retention, immutability enforcement, and export all apply to deletion audit entries
- **archivering-vernietiging** -- Archival destruction workflows use the deletion infrastructure; `archiefactiedatum`-based destruction interacts with soft delete and purge; legal holds block deletion
- **referential-integrity** -- Defines CASCADE, SET_NULL, SET_DEFAULT, RESTRICT, NO_ACTION behaviors; `ReferentialIntegrityService` drives the cascade deletion logic; `DeletionAnalysis` DTO captures the full dependency graph
- **content-versioning** -- Version history built on audit trail entries; deletion creates a terminal version entry; reversion from audit trail can restore deleted objects

## Specificity Assessment
- The spec is comprehensive and largely implemented. Soft delete, audit trail creation, cascade tracking, trash API, and referential integrity auditing are all production-ready.
- Key gaps: (1) the `ObjectEntity::delete()` purge date hardcoding needs fixing, (2) no automated purge background job, (3) restore operations do not create audit entries, (4) permanent delete does not create audit entries, (5) GDPR pseudonymization is not implemented.
- Open questions:
  - Should the automated purge job run as a `TimedJob` (hourly/daily) or as a `QueuedJob` triggered by the existing `LogCleanUpTask`?
  - Should restore operations be restricted by RBAC (only the original deleter or an admin can restore)?
  - How should permanent delete of objects with active legal holds be handled (block entirely, or require explicit override)?
  - Should the trash API support filtering by `purgeDate` range to identify objects approaching permanent deletion?

## Nextcloud Integration Analysis

- **Status**: Substantially implemented in OpenRegister. Soft delete, cascade audit trail, trash API, and referential integrity auditing are production-ready. Purge automation and GDPR pseudonymization are documented enhancements.
- **Existing Implementation**: `DeleteObject` handles soft delete with full audit trail creation including cascade context tagging. `DeletedController` provides a complete trash management API (list, restore, permanent delete, statistics). `ReferentialIntegrityService` logs all integrity actions with dedicated action types. `MagicMapper` excludes soft-deleted objects from normal queries. `AuditTrailMapper::createAuditTrail()` captures full object context on deletion.
- **Nextcloud Core Integration**: Uses NC's `Entity`/`QBMapper` patterns for object persistence. `IDBConnection` for transaction management (`beginTransaction`/`commit`/`rollBack`). `IUserSession` for user context resolution. `IRequest` for session and IP context. `ObjectDeletedEvent` fired via `IEventDispatcher` for other NC apps to listen to. `INotifier` integration pending for deletion notifications. Background purge job should use `TimedJob` (`OCP\BackgroundJob\TimedJob`).
- **Recommendation**: Priority enhancements: (1) Fix `ObjectEntity::delete()` to use actual `retentionPeriod` parameter instead of hardcoded 31 days, (2) Create `PurgeExpiredObjectsJob` background job to automatically hard-delete objects past their `purgeDate`, (3) Add audit trail entries for restore and permanent delete operations in `DeletedController`, (4) Add register/schema filtering to `restoreMultiple()` and `destroyMultiple()` (security fix), (5) Implement `INotifier` notifications when objects are deleted or approaching purge date.
