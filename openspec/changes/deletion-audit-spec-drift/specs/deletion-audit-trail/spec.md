## MODIFIED Requirements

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
- **GIVEN** a schema that declares `x-openregister-archival` (a government record)
- **WHEN** an admin attempts to set `objectDeleteRetention` below 10 years through `PUT /api/settings/retention`
- **THEN** the system MUST reject the setting with 400 and a message naming the ten-year minimum
- **AND** the stored retention MUST stay as it was, so the minimum retention for government records is enforced per Archiefwet 1995
- @e2e exclude covered by tests/Unit/Service/Settings/GovernmentRetentionFloorTest.php and tests/Unit/Controller/Settings/ConfigurationSettingsControllerUpdatesTest.php::testARetentionUnderTheGovernmentFloorAnswers400 (phpunit)

### Requirement: Schema-teardown cascade MUST audit every object before hard-deleting it

Each object of a schema deleted with the cascade disposition (`DELETE /api/schemas/{id}?deleteObjects=true`) SHALL produce its **own** AuditTrail entry, capturing the object's complete state, written **before** the row is removed.
A single summary entry for the whole cascade SHALL NOT be sufficient.

Audit entries MUST be written through `AuditTrailMapper`, unsealed; ADR-003 Rule 1 makes the
seal sweep (`AuditSealJob` through `AuditHashService::sealUnsealed()`) the only thing that sets
their SHA-256 hash chain. Entries MUST be written **inside** the same transaction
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
- **THEN** each entry is inserted once, without a `hash`, per ADR-003 Rule 1
- **AND** the next seal sweep chains it from the chain head and sets its `hash`, after which `verifyChain()` reports it as verified, not skipped
- @e2e exclude covered by tests/Unit/Db/AuditTrailMapperCascadeDeleteRowTest.php::testACascadeTaggedDeleteIsOneRowWrittenOnce (written unsealed) and tests/Unit/Service/AuditHashSealRowsTest.php::testSealRowsChainsFromGenesisAndUpdatesOnce (the sweep chains it) (phpunit)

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
- **AND** an audit trail entry MUST be created for each purged object with action `system.purge`, after its destruction record and before the row is deleted
- **AND** a row the legal hold or the retention clocks hold, or whose register or schema no longer resolves, MUST stay with no purge record, and the run MUST report it
- **AND** the job MUST run as the system, without a session, and a row whose delete fails MUST be reported without stopping the sweep
- @e2e exclude a daily background job with no screen; covered by tests/Unit/Service/Deletion/ExpiredDeletionPurgeTest.php and tests/Unit/BackgroundJob/ExpiredDeletionPurgeJobTest.php (phpunit)

### Requirement: GDPR right to erasure MUST be reconciled with audit trail retention for deletion records

When a data subject exercises their right to erasure (AVG Article 17), deletion audit trail entries MUST balance the obligation to erase personal data with the legal obligation to retain audit records. Audit records are exempt from erasure under AVG Article 17(3)(b) (legal claims) and Article 17(3)(e) (archival in public interest).

#### Scenario: Erasure request for personal data referenced in deletion audit trail
- **GIVEN** a data subject requests erasure of all their personal data
- **AND** deletion audit trail entries exist that reference this person's data in the `changed` field
- **WHEN** the erasure is processed
- **THEN** personal data within the `changed` field of relevant audit entries MUST be pseudonymized (replaced with identifiers hashed under a key the audit trail never holds, so they cannot be reversed by hashing candidate values)
- **AND** the `user` field MUST NOT be pseudonymized if it refers to the acting official (not the data subject)
- **AND** the audit entry MUST remain in the chain to preserve integrity
- **AND** a new audit entry with action `gdpr.pseudonymized` MUST record the pseudonymization operation, naming the rewritten entries and no value of the subject
- @e2e exclude covered by tests/Unit/Service/Gdpr/Erasure/AuditTrailPseudonymiserTest.php::testTheSubjectsValuesAreHashedAndTheChainResealed (phpunit)

#### Scenario: Distinguish data subject from deleting actor
- **GIVEN** user `medewerker-1` deletes an object containing personal data of citizen `burger-123`
- **WHEN** `burger-123` requests erasure
- **THEN** `medewerker-1` in the `user` field MUST NOT be erased (they are the actor)
- **AND** personal data of `burger-123` in the `changed` field MUST be pseudonymized
- @e2e exclude covered by tests/Unit/Service/Gdpr/DataSubjectRequestServiceTest.php::testEraseTakesTheSubjectOutOfTheObjectsAuditTrail and tests/Unit/Service/Gdpr/Erasure/AuditTrailPseudonymiserTest.php (phpunit)

#### Scenario: Deletion audit retained during legal hold
- **GIVEN** deletion audit trail entries are subject to a legal hold (per `archivering-vernietiging` spec)
- **WHEN** an erasure request conflicts with the legal hold
- **THEN** pseudonymization MUST still proceed (data minimization)
- **BUT** the audit entry itself MUST NOT be deleted until the legal hold is lifted
- @e2e exclude covered by tests/Unit/Service/Gdpr/Erasure/AuditTrailPseudonymiserTest.php: the pseudonymiser only rewrites diffs and records the act; it has no delete (phpunit)
