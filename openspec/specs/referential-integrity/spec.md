---
status: done
---

# Referential Integrity

## Purpose

Enforce referential integrity between register objects connected via `$ref` schema properties so that modifications or deletions of referenced objects propagate correctly according to configurable integrity actions (CASCADE, SET_NULL, SET_DEFAULT, RESTRICT, NO_ACTION). The system MUST maintain data consistency across schemas, detect circular reference chains, support cross-register references, and provide auditable, transactional enforcement that prevents orphaned references while respecting performance constraints on deep reference graphs.

**Source**: Core OpenRegister capability for data consistency across related objects. Aligns with SQL standard referential integrity semantics adapted for a document-oriented register model with JSON Schema `$ref` relations.

**Cross-references**: reference-existence-validation (save-time validation), deletion-audit-trail (audit logging for integrity actions), content-versioning (version impact of cascade mutations).

## Requirements

### Requirement: Schema properties with $ref MUST support configurable onDelete behavior
Properties that reference other schemas via `$ref` MUST define what happens when the referenced object is deleted. The system MUST support five onDelete actions: `CASCADE`, `SET_NULL`, `SET_DEFAULT`, `RESTRICT`, and `NO_ACTION` (default). The `onDelete` value MUST be stored on the schema property definition alongside `$ref` and SHALL be validated against the `VALID_ON_DELETE_ACTIONS` constant in `ReferentialIntegrityService`.

#### Scenario: Configure CASCADE delete
@e2e exclude a referential-integrity data rule (onDelete CASCADE soft-deletes referencing objects recursively and lists them in DeletionAnalysis.cascadeTargets) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `order` with property `assignee` referencing schema `person` via `$ref`
- **AND** the property has `onDelete: CASCADE`
- **WHEN** person `person-1` is deleted
- **THEN** all orders referencing `person-1` MUST also be soft-deleted
- **AND** cascade deletions MUST be recursive (if orders have dependent objects with CASCADE, those cascade too)
- **AND** each cascade-deleted object MUST appear in the `DeletionAnalysis.cascadeTargets` array

#### Scenario: Configure SET_NULL on a non-required property
@e2e exclude a referential-integrity data rule (onDelete SET_NULL nulls a non-required reference via MagicMapper::update()) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `order` with property `assignee` referencing schema `person` with `onDelete: SET_NULL`
- **AND** `assignee` is NOT in the schema's `required` array
- **WHEN** person `person-1` is deleted
- **THEN** all orders with `assignee: "person-1"` MUST have `assignee` set to `null`
- **AND** the orders themselves MUST NOT be deleted
- **AND** `ReferentialIntegrityService::applySetNull()` MUST update via `MagicMapper::update()`

#### Scenario: SET_NULL falls back to RESTRICT on required property
@e2e exclude a PHP service call (canDelete() turns SET_NULL on a required property into a RESTRICT blocker) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `order` with property `assignee` referencing schema `person` with `onDelete: SET_NULL`
- **AND** `assignee` IS in the schema's `required` array
- **WHEN** person `person-1` deletion is analyzed via `canDelete()`
- **THEN** `ReferentialIntegrityService::isRequiredProperty()` MUST detect the required constraint
- **AND** the dependent orders MUST appear as blockers (not nullify targets)
- **AND** the chain path MUST include the annotation `(SET_NULL on required -> RESTRICT)`

#### Scenario: Configure SET_DEFAULT with a valid default value
@e2e exclude a referential-integrity data rule (onDelete SET_DEFAULT writes the schema property's default into referencing objects) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `order` with property `assignee` referencing schema `person` with `onDelete: SET_DEFAULT`
- **AND** the property has `default: "system-user-uuid"`
- **WHEN** person `person-1` is deleted
- **THEN** all orders with `assignee: "person-1"` MUST have `assignee` set to `"system-user-uuid"`
- **AND** `ReferentialIntegrityService::getDefaultValue()` MUST resolve the default from the schema property definition

#### Scenario: SET_DEFAULT without a default falls back to SET_NULL or RESTRICT
@e2e exclude a referential-integrity data rule (SET_DEFAULT without a default falls back to SET_NULL) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `order` with property `assignee` with `onDelete: SET_DEFAULT` but no `default` defined
- **AND** `assignee` is NOT required
- **WHEN** person `person-1` is deleted
- **THEN** `getDefaultValue()` returns `null`, so the system MUST fall back to SET_NULL behavior
- **AND** `assignee` MUST be set to `null`

#### Scenario: Configure RESTRICT
- **GIVEN** schema `order` with property `assignee` referencing schema `person` with `onDelete: RESTRICT`
- **AND** 3 orders reference person `person-1`
- **WHEN** deletion of person `person-1` is attempted
- **THEN** `DeletionAnalysis.deletable` MUST be `false`
- **AND** `DeletionAnalysis.blockers` MUST contain 3 entries, each with `objectUuid`, `schema`, `property`, and `action: RESTRICT`
- **AND** `DeleteObject::deleteObject()` MUST throw `ReferentialIntegrityException`
- **AND** the API MUST return HTTP 409 Conflict with `ReferentialIntegrityException::toResponseBody()` containing the blocker list
- @e2e exclude a delete refusal with no screen of its own; asserted by phpunit:Service\Object\ReferentialIntegrityOnDeleteActionsTest::testThreeRestrictingOrdersGiveThreeNamedBlockers and Service\Object\DeleteObjectTest::testDeleteObjectThrowsWhenDeletionIsBlocked and Controller\ObjectsControllerCanDeleteScopeTest::testABlockedDeleteAnswersAnAdministratorInFull

#### Scenario: Configure NO_ACTION (default)
@e2e exclude a referential-integrity data rule (NO_ACTION leaves a broken reference unmodified and out of the relation index) with no screen of its own; asserted by PHPUnit
- **GIVEN** no `onDelete` is specified on the property (defaults to NO_ACTION)
- **WHEN** the referenced person is deleted
- **THEN** `ReferentialIntegrityService::extractOnDelete()` returns `null` or `NO_ACTION`
- **AND** the property is skipped during relation indexing
- **AND** orders with the now-broken reference MUST NOT be modified
- **AND** the broken reference is the caller's responsibility (eventual consistency)

### Requirement: Referential integrity MUST apply within database transactions
All integrity actions (CASCADE, SET_NULL, SET_DEFAULT) and the root deletion MUST be atomic. `DeleteObject::executeIntegrityTransaction()` MUST wrap all operations in `IDBConnection::beginTransaction()` / `commit()` / `rollBack()`.

#### Scenario: Atomic CASCADE with rollback on failure
- **GIVEN** person `person-1` has 5 related orders with CASCADE
- **WHEN** person `person-1` is deleted
- **AND** the 4th order cascade-delete fails (e.g., database error)
- **THEN** `IDBConnection::rollBack()` MUST be called
- **AND** ALL 5 orders, plus the person, MUST remain unchanged in the database
- **AND** the error MUST be logged via `LoggerInterface::error()` with context including UUID and error message
- @e2e exclude a referential-integrity data rule (a failed cascade rolls the whole delete back and is logged) with no screen of its own; asserted by phpunit:Service\Object\DeleteObjectCascadeRollbackLoggedTest::testAFailedCascadeRollsBackAndIsLoggedWithTheUuidAndTheError (the transaction is rolled back and never committed, the error reaches the caller, and `LoggerInterface::error()` carries the uuid and the message; seen red with the rollback removed and with the logged error dropped)

#### Scenario: Mixed actions in a single transaction
@e2e exclude a referential-integrity data rule (applyDeletionActions() orders SET_NULL, SET_DEFAULT, CASCADE in one all-or-nothing transaction) with no screen of its own; asserted by PHPUnit
- **GIVEN** person `person-1` is referenced by 2 orders (CASCADE) and 3 tasks (SET_NULL)
- **WHEN** person `person-1` is deleted
- **THEN** `applyDeletionActions()` MUST process SET_NULL first, then SET_DEFAULT, then CASCADE (deepest first)
- **AND** all 5 mutations plus the root delete MUST succeed or all MUST roll back
- **AND** `DeleteObject::getLastCascadeCount()` MUST return 5 (2 cascade + 3 nullify)

#### Scenario: Nested transaction via Doctrine savepoints
@e2e exclude a referential-integrity data rule (a nested CASCADE chain runs in Doctrine savepoints after walkDeletionGraph() collects all targets) with no screen of its own; asserted by PHPUnit
- **GIVEN** a CASCADE chain: person -> order -> line-item (all CASCADE)
- **WHEN** person is deleted
- **THEN** Nextcloud's database abstraction (Doctrine DBAL) MUST handle nested transactions via savepoints
- **AND** the graph walk in `walkDeletionGraph()` MUST recurse to depth 2 and collect all targets before mutations begin

### Requirement: Circular references MUST be detected and handled safely
The system MUST detect circular reference chains and prevent infinite cascades. `ReferentialIntegrityService` MUST enforce two safeguards: visited-UUID tracking (cycle detection) and `MAX_DEPTH = 10` (depth limiting).

#### Scenario: Circular CASCADE detection via visited set
@e2e exclude a referential-integrity data rule (walkDeletionGraph() stops a circular CASCADE via its visited set) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema A references schema B (CASCADE) and schema B references schema A (CASCADE)
- **AND** object `a-1` references `b-1`, and `b-1` references `a-1`
- **WHEN** object `a-1` is deleted
- **THEN** `walkDeletionGraph()` MUST add `a-1` to the `$visited` array
- **AND** when recursion reaches `a-1` again, `in_array($uuid, $visited)` MUST return `true`
- **AND** the recursion MUST return `DeletionAnalysis::empty()` for that branch
- **AND** each object MUST be processed at most once

#### Scenario: Depth limit prevents pathological chains
@e2e exclude a referential-integrity data rule (walkDeletionGraph() stops at MAX_DEPTH 10 and logs a warning) with no screen of its own; asserted by PHPUnit
- **GIVEN** a chain of 15 schemas each referencing the next with CASCADE
- **WHEN** the root object is deleted
- **THEN** `walkDeletionGraph()` MUST stop at `$depth >= MAX_DEPTH` (10)
- **AND** a warning MUST be logged: `[ReferentialIntegrity] Max depth reached during graph walk`
- **AND** objects beyond depth 10 MUST NOT be cascade-deleted (treated as NO_ACTION)

#### Scenario: Self-referencing schema
- **GIVEN** schema `category` has property `parentCategory` referencing itself with `onDelete: CASCADE`
- **AND** a tree: root -> child-1 -> child-2 -> child-3
- **WHEN** `root` is deleted
- **THEN** `child-1`, `child-2`, and `child-3` MUST all be cascade-deleted
- **AND** the visited set MUST prevent re-processing if any child also references another in the chain
- @e2e exclude a deletion analysis with no screen of its own; asserted by phpunit:Service\Object\ReferentialIntegrityOnDeleteActionsTest::testASelfReferencingTreeCascadesEveryDescendantOnce

### Requirement: Reference validation MUST be configurable on save
The system MUST support a `validateReference` boolean on schema properties. When enabled, the save pipeline SHALL verify that the UUID stored in a `$ref` property corresponds to an existing object in the target schema before persisting. See the reference-existence-validation spec for full details.

#### Scenario: Validate reference on save (enabled)
- **GIVEN** property `assignee` with `$ref: "person"` and `validateReference: true`
- **WHEN** an order is created with `assignee: "nonexistent-uuid"`
- **THEN** `SaveObject::validateReferences()` MUST reject the save with HTTP 422
- **AND** the error message MUST include: `"Referenced object 'nonexistent-uuid' not found in schema 'person' for property 'assignee'"`
- @e2e exclude a save refusal with no screen of its own; asserted by phpunit:Service\Object\SaveObjectReferenceValidationTest::testAMissingAssigneeIsRefusedWith422NamingUuidSchemaAndProperty

#### Scenario: Validate reference on save (disabled, default)
@e2e exclude a referential-integrity data rule (a dangling $ref is accepted on save when validateReference is off) with no screen of its own; asserted by PHPUnit
- **GIVEN** property `assignee` with `$ref: "person"` and no `validateReference` set
- **WHEN** an order is created with `assignee: "nonexistent-uuid"`
- **THEN** the save MUST succeed (eventual consistency pattern)
- **AND** the reference MAY become broken if the UUID never exists

#### Scenario: Array reference with partial invalid UUIDs
- **GIVEN** property `members` is `type: array` with `items.$ref: "person"` and `validateReference: true`
- **WHEN** an object is saved with `members: ["valid-uuid", "nonexistent-uuid"]`
- **THEN** the save MUST fail with HTTP 422 identifying `nonexistent-uuid` as invalid
- @e2e exclude a save refusal with no screen of its own; asserted by phpunit:Service\Object\SaveObjectReferenceValidationTest::testOneMissingMemberRefusesTheSaveNamingThatUuid

#### Scenario: Update with unchanged reference skips validation
@e2e exclude a referential-integrity data rule (SaveObject::validateReferences() skips an unchanged reference) with no screen of its own; asserted by PHPUnit
- **GIVEN** an existing object with `assignee: "person-uuid"` and `validateReference: true`
- **AND** the referenced person has since been soft-deleted
- **WHEN** the object is updated with `assignee: "person-uuid"` (same value)
- **THEN** `SaveObject::validateReferences()` MUST skip validation for unchanged values
- **AND** the save MUST succeed

### Requirement: Orphan detection and cleanup MUST be supported for inversedBy relations
When a parent object is updated and sub-objects are removed from an `inversedBy` array property, the system MUST detect and soft-delete orphaned sub-objects. `SaveObject::deleteOrphanedRelatedObjects()` handles this cleanup. The cleanup is opt-in per parent schema through `configuration.orphanCleanup` (default false: the child stays and only loses the reference), and it deletes only a row the caller may delete within the caller's organisations.

#### Scenario: Sub-objects removed during update are soft-deleted
@e2e exclude a referential-integrity data rule (a sub-object dropped from a cascade array is soft-deleted as orphaned-related-object) with no screen of its own; asserted by PHPUnit
- **GIVEN** an `incident` object with property `notes` (array, `inversedBy: "incident"`, `cascade: true`)
- **AND** the incident has 3 notes: `[note-1, note-2, note-3]`
- **WHEN** the incident is updated with `notes: [note-1, note-3]`
- **THEN** `note-2` MUST be detected as orphaned via `array_diff($oldUuids, $newUuids)`
- **AND** `note-2` MUST be soft-deleted with deletion metadata `reason: "orphaned-related-object"`

#### Scenario: Orphan removal respects writeBack configuration
@e2e exclude a referential-integrity data rule (orphan cleanup is skipped for writeBack properties) with no screen of its own; asserted by PHPUnit
- **GIVEN** a property with `inversedBy` and `writeBack: true`
- **WHEN** the parent object is updated and sub-objects are removed
- **THEN** `SaveObject` MUST skip orphan cleanup for writeBack-enabled properties (handled by the write-back method instead)

#### Scenario: No orphan removal for properties without cascade
@e2e exclude a referential-integrity data rule (no orphan cleanup for a plain $ref without cascade or inversedBy) with no screen of its own; asserted by PHPUnit
- **GIVEN** a property with `$ref` but without `cascade: true` or `inversedBy`
- **WHEN** the parent object is updated and referenced UUIDs are removed
- **THEN** no orphan cleanup SHALL occur (the references are plain pointers, not owned sub-objects)

### Requirement: Bidirectional reference consistency via inversedBy and writeBack
When a schema property has `inversedBy` configuration, the system MUST maintain bidirectional consistency. Creating or deleting a child object MUST update the parent's reference array, and vice versa. The `CascadingHandler` and `RelationCascadeHandler` coordinate this.

#### Scenario: Cascade create populates inverse reference
@e2e exclude a referential-integrity data rule (cascade create sets the inversedBy back-reference on each created sub-object) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `incident` has property `notes` with `type: array`, `items.$ref: "note"`, `items.inversedBy: "incident"`
- **WHEN** an incident is created with inline note objects in the `notes` array
- **THEN** `CascadingHandler::handlePreValidationCascading()` MUST create each note via `SaveObject::saveObject()`
- **AND** each created note MUST have `incident: "{parent-uuid}"` set automatically
- **AND** the incident's `notes` array MUST be replaced with the created note UUIDs

#### Scenario: WriteBack updates the inverse side
@e2e exclude a referential-integrity data rule (writeBack keeps the inverse array in step with the owning reference) with no screen of its own; asserted by PHPUnit
- **GIVEN** a property with `inversedBy: "incident"` and `writeBack: true`
- **WHEN** a note is saved referencing `incident: "incident-uuid"`
- **THEN** the incident's `notes` array MUST be updated to include the note's UUID
- **AND** if the note is removed from the incident, the note's `incident` field MUST be cleared

#### Scenario: Resolve schema reference via multiple formats
- **GIVEN** `RelationCascadeHandler::resolveSchemaReference()` accepts references in multiple formats
- **WHEN** a `$ref` is provided as numeric ID, UUID, slug, JSON Schema path (`#/components/schemas/Note`), or URL
- **THEN** the system MUST resolve to the correct schema ID using case-insensitive slug matching
- @e2e exclude a reference-resolution rule with no screen of its own; asserted by phpunit:Service\Object\SaveObject\RelationCascadeSchemaReferenceFormatsTest::testEachFormatResolvesToTheNamedSchema

### Requirement: Cross-register references MUST be supported and enforced
When a `$ref` property includes a `register` configuration pointing to a different register, referential integrity MUST apply across register boundaries. `ReferentialIntegrityService::buildSchemaRegisterMap()` maps schemas to registers via magic table naming conventions.

#### Scenario: Cross-register CASCADE delete
@e2e exclude a referential-integrity data rule (CASCADE across registers queries the other register's magic table) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `order` in register `commerce` references schema `person` in register `crm` with `onDelete: CASCADE`
- **WHEN** person `person-1` in register `crm` is deleted
- **THEN** `findReferencingInMagicTable()` MUST query the magic table `oc_openregister_table_{commerceId}_{orderId}`
- **AND** all orders referencing `person-1` MUST be cascade-deleted

#### Scenario: Cross-register RESTRICT block
@e2e exclude a referential-integrity data rule (a RESTRICT blocker in another register carries its source schema id) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `contract` in register `legal` references schema `organisation` in register `crm` with `onDelete: RESTRICT`
- **WHEN** organisation deletion is attempted
- **THEN** the RESTRICT block MUST apply even though the blocker is in a different register
- **AND** the blocker info MUST include the source schema ID from the `legal` register

#### Scenario: Schema-register map built from magic table names
@e2e exclude a PHP service call (buildSchemaRegisterMap() reads information_schema.tables once per request) with no screen of its own; asserted by PHPUnit
- **GIVEN** magic tables exist with naming convention `oc_openregister_table_{registerId}_{schemaId}`
- **WHEN** `buildSchemaRegisterMap()` runs
- **THEN** it MUST query `information_schema.tables` for tables matching the pattern
- **AND** populate `$schemaRegisterMap` mapping schema IDs to Register entities
- **AND** this map MUST be cached for the duration of the request

### Requirement: Reference type validation MUST enforce correct structure
References stored in object data MUST be valid UUIDs (or resolvable reference formats). `RelationCascadeHandler::isReference()` and `looksLikeObjectReference()` define what constitutes a valid reference.

#### Scenario: UUID reference (with dashes)
@e2e exclude a referential-integrity data rule (isReference() accepts a dashed UUID) with no screen of its own; asserted by PHPUnit
- **GIVEN** a property with `$ref` pointing to another schema
- **WHEN** the value `"550e8400-e29b-41d4-a716-446655440000"` is stored
- **THEN** `isReference()` MUST return `true`
- **AND** the value MUST be accepted as a valid reference

#### Scenario: UUID reference (without dashes)
@e2e exclude a referential-integrity data rule (isReference() accepts a 32-hex UUID without dashes) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `$ref` property
- **WHEN** the value `"550e8400e29b41d4a716446655440000"` is stored
- **THEN** `isReference()` MUST return `true` (32 hex chars pattern)

#### Scenario: URL reference with /objects/ path
@e2e exclude a referential-integrity data rule (isReference() and extractUuidFromReference() handle an /objects/ URL) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `$ref` property
- **WHEN** the value `"https://example.com/api/objects/550e8400-e29b-41d4-a716-446655440000"` is stored
- **THEN** `isReference()` MUST return `true`
- **AND** `extractUuidFromReference()` MUST extract the UUID from the URL path

#### Scenario: Invalid reference format rejected
- **GIVEN** a `$ref` property with `validateReference: true`
- **WHEN** the value `"not-a-valid-reference-format"` is stored
- **THEN** `isReference()` MUST return `false`
- **AND** if validateReference is enabled, the save MUST fail with HTTP 422
- @e2e exclude a save refusal with no screen of its own; asserted by phpunit:Service\Object\SaveObjectReferenceValidationTest::testAValueInNoReferenceFormatIsNoReferenceAndIsRefusedWith422

### Requirement: Bulk operations MUST respect referential integrity per object
Bulk delete operations via `ObjectService::deleteObjects()` MUST process integrity rules for each affected object individually. Objects blocked by RESTRICT MUST be skipped, and the response MUST include aggregate counts.

#### Scenario: Bulk delete with CASCADE
- **GIVEN** 10 persons are selected for bulk deletion
- **AND** each person has 2 related orders with CASCADE
- **WHEN** the bulk delete is executed
- **THEN** `deleteObjects()` MUST call `DeleteObject::deleteObject()` for each person
- **AND** all persons AND their 20 related orders MUST be soft-deleted
- **AND** the response MUST include `cascade_count: 20` and the 10 persons in `deleted_uuids`
- @e2e exclude {a bulk API call with no screen of its own; asserted by phpunit:Service\ObjectServiceDeleteObjectsGoldenTest::testDeleteObjectsMatchesGolden case 'several deleted with cascades' (one DeleteObject::deleteObject per uuid, cascade_count the sum of each delete's cascades) and Service\Object\ReferentialIntegrityOnDeleteActionsTest::testACascadedOrderIsAuditedWithItsCascadeContext (the cascaded order is soft-deleted and audited)}

#### Scenario: Bulk delete with RESTRICT-blocked items
- **GIVEN** 5 persons are selected for bulk deletion
- **AND** 2 persons have RESTRICT-constrained references
- **WHEN** the bulk delete is executed
- **THEN** the 3 unrestricted persons MUST be deleted with their cascades
- **AND** the 2 restricted persons MUST be skipped
- **AND** the response MUST include `skipped_uuids: ["uuid-4", "uuid-5"]` with the reason
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\ObjectServiceTest::testDeleteObjectsSkipsRestrictBlockedObjects

#### Scenario: Bulk delete transaction isolation
- **GIVEN** 100 objects are selected for bulk deletion
- **WHEN** the bulk delete is executed
- **THEN** each object's integrity check and cascade MUST run within its own transaction scope
- **AND** a failure on object #50 MUST NOT roll back deletions of objects #1-#49
- @e2e exclude {a bulk API call with no screen of its own; asserted by phpunit:Service\Object\DeletionIntegrityAtomicallyTest (each DeleteObject::deleteObject runs its integrity actions and root delete in its own DeletionIntegrity::atomically transaction: false rolls back, true commits) and Service\ObjectServiceDeleteObjectsGoldenTest::testDeleteObjectsMatchesGolden case 'handler fails' (b's failed delete is reported in skipped_uuids with DELETE_FAILED while a stays in deleted_uuids)}

### Requirement: Referential integrity actions MUST be audited
Each integrity action MUST produce an audit trail entry via `ReferentialIntegrityService::logIntegrityAction()` and `AuditTrailMapper::createAuditTrail()`. The audit trail MUST distinguish user-initiated deletions from system-triggered integrity actions.

#### Scenario: Audit CASCADE action
<!-- @e2e exclude partly covered by PHPUnit CascadeShapesTest::testCascadeContextCountsEffectsOrIsNull (the root deletion's context carries `referential_integrity.root_delete` and the cascade, set-null and set-default counts) and AuditTrailMapperCascadeDeleteRowTest::testACascadeTaggedDeleteIsOneRowWrittenOnce (a cascade-tagged delete writes one row whose `changed` carries `triggeredBy: referential_integrity` and the `triggerObject`, `triggerSchema`, `action_type` and `property` of its context). The row's `action` column reads `delete` with the cascade action type in that context; the count of one row per cascaded dependant across a whole deletion is not asserted. -->
- **GIVEN** person deletion triggers CASCADE deletion of 3 orders
- **THEN** at least 4 audit trail entries MUST be created:
  - 1 for the person deletion with `action_type: referential_integrity.root_delete` and cascade counts
  - 3 for the order deletions with `action: referential_integrity.cascade_delete`
- **AND** each cascade entry MUST include `triggeredBy: referential_integrity`, `triggerObject`, `triggerSchema`, and `property` in the `changed` metadata
- @e2e exclude covered in part by tests/Unit/Service/Object/ObjectSoftRemovalTest.php::testACascadeDeleteIsAuditedWithItsActionAndContext (phpunit): a cascade delete writes one audit entry with action `referential_integrity.cascade_delete` and the cascade context it was given; the root entry with the cascade counts and the `triggeredBy`, `triggerObject`, `triggerSchema` and `property` fields are not asserted there

#### Scenario: Audit RESTRICT block
- **GIVEN** person deletion is blocked by RESTRICT
- **THEN** `logRestrictBlock()` MUST create an audit entry with `action: referential_integrity.restrict_blocked`
- **AND** the entry MUST include `blockerCount`, `blockerSchema`, `blockerProperty`, and `reason`
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\ReferentialIntegrityServiceBranchTest::testLogRestrictBlockLogsAuditTrail

#### Scenario: Audit SET_NULL and SET_DEFAULT actions
- **GIVEN** person deletion triggers SET_NULL on 2 tasks and SET_DEFAULT on 1 contract
- **THEN** 3 audit entries MUST be created:
  - 2 with `action: referential_integrity.set_null` including `property`, `previousValue`, `newValue: null`
  - 1 with `action: referential_integrity.set_default` including `property`, `previousValue`, `defaultValue`
- @e2e exclude covered by tests/Unit/Service/Object/ReferentialIntegrityOnDeleteActionsTest.php::testSetNullAndSetDefaultEachWriteTheirAuditEntry (phpunit)

#### Scenario: Audit trail expiry
- **GIVEN** an integrity action audit entry is created
- **THEN** the entry's `expires` MUST follow the retention of the object it describes (not a flat 30 days, or#4101),
  and an entry whose object cannot be found MUST have no `expires` (it is kept)
- **AND** expired entries SHALL be eligible for cleanup per the deletion-audit-trail spec
- @e2e exclude {an audit row's expiry with no screen of its own; asserted by phpunit:Service\Object\IntegrityAndFileAuditExpiryTest::testASetNullRowFollowsTheObjectsRetention (a P10Y object gives a set_null row an expiry beyond nine years) and ::testARowWhoseObjectCannotBeFoundIsKept (no object, no expiry)}

### Requirement: API _extend parameter MUST support lazy and eager reference resolution
The API MUST support an `_extend` query parameter that controls whether referenced objects are resolved inline (eager) or returned as UUIDs (lazy, default). `RelationHandler::bulkLoadRelationshipsBatched()` handles bulk resolution.

#### Scenario: Lazy resolution (default)
@e2e exclude an HTTP contract (GET /api/objects/{register}/{schema}/{uuid} without _extend returns the bare UUID) with no screen of its own; the API check is Newman's job
- **GIVEN** an order object with `assignee: "person-uuid"`
- **WHEN** `GET /api/objects/{register}/{schema}/{uuid}` is called without `_extend`
- **THEN** the response MUST return `assignee: "person-uuid"` (UUID only)

#### Scenario: Eager resolution with _extend
@e2e exclude an HTTP contract (?_extend=assignee inlines the referenced object) with no screen of its own; the API check is Newman's job
- **GIVEN** an order object with `assignee: "person-uuid"`
- **WHEN** `GET /api/objects/{register}/{schema}/{uuid}?_extend=assignee` is called
- **THEN** `RelationHandler::bulkLoadRelationshipsBatched()` MUST resolve the UUID
- **AND** the response MUST return the full person object inline under `assignee`

#### Scenario: Performance circuit breaker on relationship loading
@e2e exclude an HTTP contract (_extend caps relationship loading at 200 ids in batches of 50) with no screen of its own; the API check is Newman's job
- **GIVEN** an object with 500 relationship IDs across multiple properties
- **WHEN** `_extend` is requested
- **THEN** `bulkLoadRelationshipsBatched()` MUST cap the load at 200 relationship ids, logging a warning
- **AND** `bulkLoadRelationshipsBatched()` MUST process in batches of 50

#### Scenario: _extend across registers
@e2e exclude an HTTP contract (_extend resolves a reference in another register with RBAC filtering) with no screen of its own; the API check is Newman's job
- **GIVEN** an order with `customer` referencing a person in a different register
- **WHEN** `_extend=customer` is requested
- **THEN** `getUses()` MUST search across all magic tables (register+schema pairs) to find the referenced object
- **AND** RBAC filtering MUST be applied to extended objects via `filterByRbac()`

### Requirement: Relation graph MUST support bidirectional traversal (uses/usedBy)
The system MUST provide API endpoints to traverse the relation graph in both directions: outgoing references (uses) and incoming references (usedBy). `RelationHandler::getUses()` and `RelationHandler::getUsedBy()` implement this.

#### Scenario: Get outgoing references (uses)
@e2e exclude an HTTP contract (paginated total, limit, offset on GET /api/objects/{register}/{schema}/{uuid}/uses) with no screen of its own; the API check is Newman's job
- **GIVEN** an order object that references person `p-1` and product `prod-1`
- **WHEN** `GET /api/objects/{register}/{schema}/{uuid}/uses` is called
- **THEN** `RelationHandler::getUses()` MUST extract UUIDs from `getRelations()` on the object
- **AND** MUST search across all magic tables to resolve the referenced objects
- **AND** MUST return paginated results with `total`, `limit`, `offset`

#### Scenario: Get incoming references (usedBy)
@e2e exclude an HTTP contract (paginated results without self-references on GET /api/objects/{register}/{schema}/{uuid}/used) with no screen of its own; the API check is Newman's job
- **GIVEN** person `p-1` is referenced by 5 orders and 3 tasks
- **WHEN** `GET /api/objects/{register}/{schema}/{uuid}/used` is called
- **THEN** `RelationHandler::getUsedBy()` MUST search `_relations_contains` across all magic tables
- **AND** MUST return 8 results (paginated)
- **AND** the object itself MUST be excluded from results (no self-references)

#### Scenario: Self-reference filtered from uses
@e2e exclude a PHP service call (getUses() drops the object's own UUID) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object whose `_relations` array includes its own UUID
- **WHEN** `getUses()` is called
- **THEN** the object's own UUID MUST be filtered out before loading related objects

### Requirement: Performance MUST be bounded for deep reference chains
The system MUST enforce performance boundaries to prevent timeout on complex reference graphs. This includes depth limits, batch sizes, and circuit breakers.

#### Scenario: Relation index cached per request
@e2e exclude a referential-integrity data rule (ensureRelationIndex() builds the relation index once per request) with no screen of its own; asserted by PHPUnit
- **GIVEN** 50 schemas exist in the system
- **WHEN** multiple objects are deleted in a single request
- **THEN** `ensureRelationIndex()` MUST build the index only once (cached in `$relationIndex`)
- **AND** subsequent `canDelete()` calls MUST reuse the cached index

#### Scenario: Magic table direct query for referencing objects
@e2e exclude a PHP service call (findReferencingInMagicTable() uses exact, jsonb @> or JSON_CONTAINS matches capped at 100 rows) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema has a known register+schema mapping in `$schemaRegisterMap`
- **WHEN** `findReferencingObjects()` looks for objects referencing a deleted UUID
- **THEN** it MUST use `findReferencingInMagicTable()` to query the specific magic table column directly
- **AND** for scalar properties, it MUST use an exact `=` match
- **AND** for array properties on PostgreSQL, it MUST use `::jsonb @> to_jsonb(?::text)`
- **AND** for array properties on MySQL, it MUST use `JSON_CONTAINS()`
- **AND** results MUST be limited to 100 rows per query

#### Scenario: Fallback to findByRelation when no magic table mapping exists
@e2e exclude a PHP service call (findReferencingObjects() falls back to MagicMapper::findByRelation() without a magic-table mapping) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema without a register mapping in `$schemaRegisterMap`
- **WHEN** `findReferencingObjects()` is called
- **THEN** it MUST fall back to `MagicMapper::findByRelation()` for broad search
- **AND** MUST filter results by schema and property name in PHP

#### Scenario: Batch CASCADE delete grouped by register+schema
@e2e exclude a PHP service call (applyBatchCascadeDelete() groups by register and schema with per-object audit entries) with no screen of its own; asserted by PHPUnit
- **GIVEN** 20 objects need to be cascade-deleted, spread across 3 schemas
- **WHEN** `applyBatchCascadeDelete()` is called
- **THEN** targets MUST be grouped by `registerId::schemaId`
- **AND** each group MUST be deleted via a single `MagicMapper::deleteObjects()` call
- **AND** audit trail entries MUST still be created individually per object

### Requirement: Array-type reference properties MUST be handled correctly
Properties with `type: array` and `items.$ref` MUST be handled differently from scalar `$ref` properties for all integrity actions (SET_NULL removes the UUID from the array rather than nullifying the whole property).

#### Scenario: SET_NULL on array property removes specific UUID
@e2e exclude a referential-integrity data rule (SET_NULL on an array property removes only the deleted UUID) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `team` has property `members` with `type: array`, `items.$ref: "person"`, `onDelete: SET_NULL`
- **AND** a team has `members: ["p-1", "p-2", "p-3"]`
- **WHEN** person `p-2` is deleted
- **THEN** `applySetNull()` MUST detect `isArray: true` from the target metadata
- **AND** MUST filter `p-2` from the array: `members: ["p-1", "p-3"]`
- **AND** MUST NOT set the entire `members` property to `null`

#### Scenario: CASCADE on array property applies to each referenced object
@e2e exclude a referential-integrity data rule (CASCADE on an array property deletes the referencing object) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `department` has property `employees` with `type: array`, `items.$ref: "person"`, `onDelete: CASCADE`
- **WHEN** a person referenced in the employees array is deleted
- **THEN** the department itself MUST be cascade-deleted (the department references the person, so the department is the dependent)

#### Scenario: Relation index correctly identifies array properties
@e2e exclude a PHP service call (indexRelationsForSchema() marks items.$ref properties isArray) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema property with `type: array` and `items.$ref`
- **WHEN** `indexRelationsForSchema()` builds the relation index
- **THEN** the index entry MUST have `isArray: true`
- **AND** `extractTargetRef()` MUST extract the `$ref` from `items.$ref`

### Requirement: Multi-tenancy and RBAC MUST be respected during integrity enforcement
Referential integrity operations MUST bypass RBAC and multi-tenancy filters when scanning for dependent objects (system-level enforcement), but MUST respect them when loading schemas and registers for user-facing operations.

#### Scenario: Integrity scan bypasses RBAC
@e2e exclude a security property (ensureRelationIndex() indexes all schemas with _rbac and _multitenancy off) with no screen of its own; asserted by PHPUnit
- **GIVEN** a user deletes object X which triggers CASCADE on objects owned by other users
- **WHEN** `ReferentialIntegrityService::ensureRelationIndex()` loads all schemas
- **THEN** it MUST pass `_rbac: false` and `_multitenancy: false` to `SchemaMapper::findAll()` and `RegisterMapper::findAll()`
- **AND** ALL schemas MUST be indexed regardless of user permissions

#### Scenario: Cascade delete applies to all matching objects regardless of ownership
@e2e exclude a security property (CASCADE deletes other users' referencing objects without RBAC filtering) with no screen of its own; asserted by PHPUnit
- **GIVEN** person `p-1` is referenced by orders owned by 3 different users
- **AND** the deleting user only has access to their own orders
- **WHEN** person `p-1` is deleted with CASCADE
- **THEN** ALL 3 users' orders MUST be cascade-deleted (integrity enforcement is system-level)
- **AND** `MagicMapper::deleteObjects()` MUST operate without RBAC filtering

#### Scenario: usedBy and uses endpoints respect RBAC for display
@e2e exclude a security property (getUses() with _rbac true returns only schema-authorised results) with no screen of its own; asserted by PHPUnit
- **GIVEN** person `p-1` is referenced by 5 orders, but the current user only has RBAC access to 3
- **WHEN** `getUses()` is called with `_rbac: true`
- **THEN** `filterByRbac()` MUST check schema authorization for each result
- **AND** only the 3 accessible orders MUST be returned

### Requirement: A reference that cites a row by a key property MUST be able to refuse its delete
A schema property whose values cite rows of another schema by a key property (a code, not a uuid) MUST be able to declare `referenceSchema` (the cited schema, on the property or on `items`), `referenceKey` (the cited schema's property, e.g. `code`) and `onDelete: RESTRICT`. Deleting a cited row MUST then be refused with the citing rows as blockers, exactly as for a uuid reference. `referenceSchema` MUST NOT engage the `$ref` relation behaviour (rendering, `_extend`, uuid validation). A key reference MUST be honoured only with `RESTRICT`: saving a schema that declares `referenceKey` with any other action MUST be refused (a `referenceKey` that is empty or the literal `uuid` is a plain uuid reference, to which every action applies, and is read that way by the save and by the delete), and such a relation that reaches the relation index anyway MUST be left out with a warning. `onDelete` MUST be accepted on a property with `referenceSchema` as it is on one with `$ref`. The check MUST fail closed: when the citing rows cannot be read, the delete MUST be refused with a blocker whose `reason` is `unverifiable`; only a citing table that does not exist yet MUST count as "nothing cites it". A row without a value for the key MUST be deletable. This is the generic reference guard (capability C25 of hydra's `procedures-are-configuration`), so an app needs no delete listener of its own.

#### Scenario: A cited code refuses the delete
- **GIVEN** schema `note` with property `labels` = `{type: array, items: {type: string}, referenceSchema: label, referenceKey: code, onDelete: RESTRICT}`
- **AND** a note whose `labels` holds `A1`
- **WHEN** the `label` row with `code` `A1` is deleted
- **THEN** the delete MUST be refused with `DELETION_BLOCKED`, naming the note as blocker
- **AND** the citing table MUST be searched for `A1`, not for the label's uuid
- @e2e exclude a delete refusal with no screen of its own; asserted by phpunit:Service\Object\ReferentialIntegrityKeyReferenceTest::testCitedByKeyIsRestricted and Service\Object\DeleteObjectTest::testDeleteObjectThrowsWhenDeletionIsBlocked

#### Scenario: An unreadable citation refuses the delete
- **GIVEN** the same schemas, and the citing table exists but cannot be read
- **WHEN** the `label` row is deleted
- **THEN** the delete MUST be refused with a blocker whose `reason` is `unverifiable`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Object\ReferentialIntegrityKeyReferenceTest::testUnreadableCitationFailsClosed

#### Scenario: A key reference does not cascade
@e2e exclude a PHP service call (the relation index drops a key reference declared onDelete CASCADE and logs a warning) with no screen of its own; asserted by PHPUnit
- **GIVEN** a key reference declared with `onDelete: CASCADE`
- **WHEN** the relation index is built
- **THEN** the relation MUST be left out and a warning logged

### Requirement: An object's tree along its declared parent property can be read (REQ-OTR-001)

OpenRegister SHALL return the descendants, the ancestors, or both of one object along
the parent property its schema declares (`x-openregister-hierarchy.parent`, else
`x-openregister-party.parentProperty`), each with its level, its parent and its name.
The walk MUST stop at the declared `maxDepth`, at the requested depth and at the
instance node cap, MUST never visit an object twice, and MUST say in `truncatedBy`
which bound stopped it when more objects exist past it. A schema without a declared
parent SHALL answer with the root alone.

#### Scenario: a holding's subsidiaries by level
@e2e exclude an HTTP contract (levels and parents on GET /api/objects/{register}/{schema}/{id}/tree); no screen exists yet for the organisation tree

- **GIVEN** an organisation schema declaring `x-openregister-party` with `parentProperty` `parentOrganisation`
- **AND** a holding with two subsidiaries, one of which has a subsidiary of its own
- **WHEN** a client reads the tree of the holding
- **THEN** it gets four nodes with levels 0, 1, 1 and 2, each with its name and parent

#### Scenario: a cycle in the data ends the walk
@e2e exclude an HTTP contract (a parent cycle ends the walk on GET /api/objects/{register}/{schema}/{id}/tree); no screen exists yet for the organisation tree

- **GIVEN** three organisations whose parents form a cycle
- **WHEN** a client reads the tree of one of them
- **THEN** each organisation appears once and the answer returns

#### Scenario: a level wider than the node cap is not read in full
@e2e exclude an HTTP contract (truncatedBy cap and a bounded row limit on GET /api/objects/{register}/{schema}/{id}/tree); no screen exists yet for the organisation tree

- **GIVEN** a holding with fifty subsidiaries and an instance node cap of ten
- **WHEN** a client reads the holding's tree
- **THEN** the level is read with a row limit of at most one more than the cap still admits, never in full
- **AND** `truncated` is true with `truncatedBy` `cap`

#### Scenario: a depth below the tree's height is reported
@e2e exclude an HTTP contract (truncatedBy depth on GET /api/objects/{register}/{schema}/{id}/tree?depth=1); no screen exists yet for the organisation tree

- **GIVEN** the holding of the first scenario
- **WHEN** a client reads its tree with depth 1
- **THEN** it gets the holding and its two subsidiaries
- **AND** `truncated` is true with `truncatedBy` `depth`

### Requirement: The tree read honours the caller's read access (REQ-OTR-002)

Every node of the tree SHALL pass the caller's read access. A node the caller may not
read MUST be left out together with everything reached only through it, and the walk up
MUST stop at the first ancestor the caller may not read. A root the caller may not read
SHALL be answered with 404 before anything is walked.

#### Scenario: a hidden subsidiary is not returned
@e2e exclude a security property (an unreadable subsidiary is left out of GET /api/objects/{register}/{schema}/{id}/tree); no screen exists yet for the organisation tree

- **GIVEN** the holding of REQ-OTR-001 and a user who may read the holding, the second subsidiary and the grandchild, but not the first subsidiary
- **WHEN** that user reads the holding's tree
- **THEN** only the holding and the second subsidiary are returned

#### Scenario: an unreadable root is not found
@e2e exclude a security property (404 and no level read on the tree of an unreadable root); no screen exists yet for the organisation tree

- **GIVEN** an organisation the user may not read
- **WHEN** the user requests its tree
- **THEN** the answer is 404 and no level is read

#### Scenario: a failing access check is an incomplete tree
@e2e exclude a security property (truncatedBy unreadable when the access check fails on the tree read); no screen exists yet for the organisation tree

- **GIVEN** a holding with subsidiaries and an access check that cannot be established
- **WHEN** a client reads the holding's tree
- **THEN** no subsidiary is returned
- **AND** `truncated` is true with `truncatedBy` `unreadable`, not `null`

#### Scenario: the topmost ancestor does not name a hidden parent
@e2e exclude a security property (the topmost readable ancestor returns parent null); no screen exists yet for the organisation tree

- **GIVEN** a subsidiary below a parent the caller may read, which is below a grandparent the caller may not
- **WHEN** the caller reads the subsidiary's ancestors
- **THEN** the parent is returned with `parent` null

### Requirement: The tree carries only what the caller may read of an object's properties (REQ-OTR-003)

The `fields` a client names SHALL be read from the object as every other read of it
renders it: a `writeOnly` property is never returned, a property whose `authorization.read`
the caller does not satisfy is never returned, and an encrypted property is returned
decrypted for a caller who may read it. This holds for the root and for every ancestor
and descendant, and `fields` is a projection of that result.

#### Scenario: a write-only secret is not returned by naming it
@e2e exclude a security property (writeOnly and unreadable fields are not returned on tree nodes via fields); no screen exists yet for the organisation tree

- **GIVEN** a schema property `secret` with `writeOnly: true` and a property the caller's groups may not read
- **WHEN** the caller reads the tree with both names in `fields`
- **THEN** neither value is returned on any node

### Requirement: The tree read honours doelbinding (REQ-OTR-004)

On a register or schema that asks for a declared purpose, the tree read (and the relation
graph and its CSV) SHALL refuse a request that names none, with the same 403 body the
object read answers, after the read check and before anything is walked.

#### Scenario: a purpose-bound schema refuses an unbound tree read
@e2e exclude a security property (403 on a tree read of a purpose-bound schema without a purpose); no screen exists yet for the organisation tree

- **GIVEN** a schema that requires a declared purpose and a caller who may read the object
- **WHEN** the caller reads the tree without a purpose
- **THEN** the answer is 403 and no level is read

### Requirement: A reference property declares how it reads from both sides

A `$ref` property MAY carry `x-openregister-relation` with `label`,
`inverseLabel` and `symmetric`, or a `type` naming an entry of the schema's
`x-openregister-relation-types` vocabulary. Schema validation SHALL refuse
an `inverseLabel` on a symmetric relation and a `type` the vocabulary does
not hold. Labels SHALL be i18n keys.

#### Scenario: a symmetric relation with an inverse label is refused

- **GIVEN** a property with `x-openregister-relation: {label: "duplicate of", inverseLabel: "duplicated by", symmetric: true}`
- **WHEN** the schema is saved
- **THEN** the save fails with HTTP 422 naming the property
- @e2e exclude covered by tests/Unit/Service/Relation/RelationAnnotationValidatorTest.php::testASymmetricRelationWithAnInverseLabelIsRefused (phpunit)

#### Scenario: a vocabulary key is shared by two properties
@e2e exclude a referential-integrity data rule (two properties with one x-openregister-relation-types key resolve to the same label pair) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema declaring `x-openregister-relation-types: [{key: "blocks", label: "blocks", inverseLabel: "blocked by"}]` and two properties with `type: "blocks"`
- **WHEN** the schema is saved and read back
- **THEN** both properties resolve to the same label pair

### Requirement: Relation rows carry the property and the label for each direction

`GET .../uses` SHALL return, per row, the property name and its `label`.
`GET .../used` SHALL return, per row, the referencing property name and its
`inverseLabel`, falling back to the property title and to a generic
"referenced by" when the property declares no relation.

#### Scenario: the far side reads "blocked by"

- **GIVEN** case A whose `blocks` property references case B, with `inverseLabel` "blocked by"
- **WHEN** `GET .../B/used` is called
- **THEN** the row for A carries property `blocks` and label "blocked by"
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Object\RelationHandlerLabelsTest::testAnIncomingRowReadsTheInverseLabel

#### Scenario: an unannotated reference still reads

- **GIVEN** a property `owner` with a `$ref` and no relation annotation
- **WHEN** `GET .../used` is called on the referenced object
- **THEN** the row carries property `owner`, the property's title as label and "referenced by" as the inverse label
- @e2e exclude the relation row label of a read endpoint with no screen of its own; asserted by phpunit:Service\Relation\RelationTypeResolverTest::testAnUnannotatedReferenceReadsAsItsTitleAndReferencedBy

### Requirement: A split keeps its provenance, and a relation may declare inheritance (REQ-RTI-003)

Creating an object from an entry of another object SHALL record a typed
relation to the source object and to the entry it came from. A relation
type MAY declare which properties a new child takes from its parent at
creation, from classification, confidentiality and responsible principal.
Inheritance SHALL happen once, at creation, SHALL be recorded on the
relation, and a later change to the parent SHALL NOT change the child.

#### Scenario: one melding becomes two zaken, traceably
@e2e exclude a referential-integrity data rule (an object created from a timeline entry gets a typed relation to source and entry); no screen exists yet for creating an object from a timeline entry

- **GIVEN** an object with a timeline entry
- **WHEN** a new object is created from that entry
- **THEN** a typed relation names the source object and the entry

#### Scenario: a sub-case starts with the parent's access triad
@e2e exclude a referential-integrity data rule (a child created under a parent inherits classification, confidentiality and responsible principal) with no screen of its own; asserted by PHPUnit

- **GIVEN** a relation type declaring inheritance of classification, confidentiality and responsible principal
- **WHEN** a child is created under a parent
- **THEN** the child carries the parent's three values and the relation records that it inherited them

#### Scenario: reclassifying the parent does not reclassify the child

- **GIVEN** that child
- **WHEN** the parent's classification changes
- **THEN** the child's classification is unchanged
- @e2e exclude covered by tests/Unit/Service/Relation/ObjectRelationServiceTest.php::testReclassifyingTheParentDoesNotReclassifyTheChild (phpunit)

### Requirement: An external address and a reference in prose are relation rows (REQ-RTI-004)

A web address outside the product MAY be a relation target, carrying a
title and a type, and SHALL appear wherever relations appear. A reference
recorded from text on an object SHALL create a typed relation row on both
sides, and removing the text SHALL remove the row.

#### Scenario: a link to another system is part of the record
@e2e exclude an HTTP contract (an external address relation is listed by GET /api/objects/{register}/{schema}/{id}/relation-rows); no screen exists yet for relation rows

- **GIVEN** an external address added as a relation with a title and a type
- **WHEN** the object's relations are read
- **THEN** it is listed like any other relation

#### Scenario: the graph follows from the prose
@e2e exclude a referential-integrity data rule (a declared reference pattern in a note creates and removes a typed relation on save) with no screen of its own; asserted by PHPUnit

- **GIVEN** a declared reference pattern and a note naming another object
- **WHEN** the note is saved
- **THEN** both objects hold a typed relation, and deleting the text removes it

### Requirement: The relation graph is readable and exportable within a bounded depth (REQ-RTI-005)

The system SHALL answer, for a root object and a requested depth within an
administered maximum, the objects reachable along relations, with the
relation type and direction on each edge. The answer SHALL say whether it
was truncated by the depth or by a result cap, and SHALL be exportable.

#### Scenario: what is this case linked to
@e2e exclude an HTTP contract (typed directed edges on GET /api/objects/{register}/{schema}/{id}/graph at depth two); no screen exists yet for the relation graph

- **GIVEN** an object with relations two steps deep
- **WHEN** the graph is requested at depth two
- **THEN** the objects and the typed, directed edges between them are returned

#### Scenario: a truncated graph says so
@e2e exclude an HTTP contract (GET /api/objects/{register}/{schema}/{id}/graph bounded at the administered maximum and marked truncated); no screen exists yet for the relation graph

- **GIVEN** a request at a depth above the administered maximum
- **WHEN** it runs
- **THEN** the answer is bounded at the maximum and is marked truncated

### Requirement: The relations of a record answer who else is affected (REQ-RTE-001)

The system SHALL answer, for a root object, the objects and the parties
reachable along the relation types the caller names, within the administered
depth. Each entry SHALL carry the path that reached it, the relation type of
each edge and its direction. The answer SHALL be evaluated for the calling
principal, SHALL never include a record the caller may not read, and SHALL
report truncation by depth or by cap exactly as the graph read does.

#### Scenario: who else hears about this decision
@e2e exclude an HTTP contract (objects and parties with their paths on GET /api/objects/{register}/{schema}/{id}/affected); no screen exists yet for the affected set

- **GIVEN** a case referencing two objects, each referencing a party, within the administered depth
- **WHEN** the affected set is read for the relation types that carry an interest
- **THEN** both objects and both parties are returned, each with the path that reached it

#### Scenario: a record the caller may not read is absent
@e2e exclude a security property (an unreadable object is absent from GET /api/objects/{register}/{schema}/{id}/affected); no screen exists yet for the affected set

- **GIVEN** a reachable object the caller has no read access to
- **WHEN** the affected set is read
- **THEN** that object is not in the answer

#### Scenario: a truncated answer says so
@e2e exclude an HTTP contract (GET /api/objects/{register}/{schema}/{id}/affected bounded and marked truncated); no screen exists yet for the affected set

- **GIVEN** a graph deeper than the administered maximum
- **WHEN** the affected set is read
- **THEN** the answer is bounded and marked truncated

### Requirement: A branch of the walk is pruned, and the prune is reported (REQ-RTE-002)

The affected-set read SHALL accept relation types to exclude, and SHALL NOT
traverse past an excluded edge. The answer SHALL list what was excluded: the
relation type, and the node the walk stopped at. An excluded branch SHALL
NOT be silently omitted.

#### Scenario: the archive branch is not notified
@e2e exclude an HTTP contract (an excluded relation type prunes the affected set and is reported); no screen exists yet for the affected set

- **GIVEN** a root whose relations include an archival reference reaching forty objects
- **WHEN** the affected set is read excluding that relation type
- **THEN** none of the forty is in the answer
- **AND** the exclusion is reported naming the relation type and the node it stopped at

#### Scenario: nothing excluded behaves as the unpruned walk
@e2e exclude an HTTP contract (no exclusions equals the unpruned affected-set walk); no screen exists yet for the affected set

- **GIVEN** the same root and no exclusions
- **WHEN** the affected set is read
- **THEN** the answer equals the unpruned walk and reports no exclusions

### Requirement: Two parties hold a typed, reciprocal relationship for a period (REQ-RTE-003)

A relationship between two parties SHALL be its own record, naming both
parties, a relationship type, and the period it runs. A relationship type
SHALL declare the party kind permitted at each end, a label and a reciprocal
label, drawn from the same vocabulary a record relation uses. A relationship
whose ends do not match the declared kinds SHALL be refused with HTTP 422
naming the end, and a party SHALL NOT hold a relationship to itself. Reading
a party SHALL return its relationships with the label for the direction it
is read from.

#### Scenario: a guardian and a ward are one fact read two ways
@e2e exclude a referential-integrity data rule (a guardian of relationship reads in guardianship of from the other party); no screen exists yet for party relationships

- **GIVEN** a relationship type `guardian of` with reciprocal label `in guardianship of` and two person parties
- **WHEN** the relationship is created and each party is read
- **THEN** the first reads `guardian of` the second and the second reads `in guardianship of` the first

#### Scenario: an organisation cannot be somebody's guardian

- **GIVEN** a relationship type declaring person at both ends
- **WHEN** a relationship is created with an organisation at one end
- **THEN** it is refused with HTTP 422 naming that end

#### Scenario: an ended relationship stops being current

- **GIVEN** a relationship whose period has passed
- **WHEN** the party's current relationships are read
- **THEN** it is not among them and is still readable as history
- @e2e exclude {time-dependent, covered by unit tests with a clock fixture}

### Requirement: Incoming references are found on every supported database

The system MUST find an object's incoming references (`_relations_contains`, the reverse view
`referenced-by`, `usedBy`) on PostgreSQL and on MySQL/MariaDB alike, and MUST match a relation
stored as a reference URL that ends in the object's uuid.

#### Scenario: The magic tables are listed on MySQL/MariaDB
@e2e exclude a PHP service call (getExistingRegisterSchemaTables() lists magic tables on MySQL/MariaDB from the connection's own database) with no screen of its own; asserted by PHPUnit
- **GIVEN** an instance on MySQL or MariaDB with magic tables `oc_openregister_table_<register>_<schema>`
- **WHEN** `getExistingRegisterSchemaTables()` runs
- **THEN** it MUST read `information_schema.tables` limited to the connection's own database
- **AND** MUST return every magic table, not an empty list

#### Scenario: A relation stored as an object URL is found
@e2e exclude an HTTP contract (_relations_contains matches a relation stored as an object URL on PostgreSQL and MySQL/MariaDB) with no screen of its own; the API check is Newman's job
- **GIVEN** a record whose `_relations` holds `https://host/index.php/apps/openregister/api/objects/5/12/<uuid>`
- **WHEN** a search runs with `_relations_contains=<uuid>`
- **THEN** the record MUST be returned, on PostgreSQL and on MySQL/MariaDB

#### Scenario: A uuid is not read as a pattern
@e2e exclude a referential-integrity data rule (% and _ in a _relations_contains value are escaped in the URL-suffix match) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `_relations_contains` value holding `%` or `_`
- **WHEN** the URL-suffix match is built
- **THEN** those characters MUST be escaped, so they match only themselves

## Current Implementation Status

**Substantially implemented.** Core referential integrity logic exists:

- `lib/Service/Object/ReferentialIntegrityService.php` -- Main service class with:
  - All 5 `onDelete` actions supported: `CASCADE`, `RESTRICT`, `SET_NULL`, `SET_DEFAULT`, `NO_ACTION` (defined in `VALID_ON_DELETE_ACTIONS` constant)
  - `MAX_DEPTH = 10` for circular reference detection (prevents infinite recursion)
  - Graph-walking logic (`walkDeletionGraph()`) for recursive cascade operations with visited-set cycle detection
  - Relation index built once per request from all schemas (`ensureRelationIndex()`)
  - Direct magic table queries via `findReferencingInMagicTable()` for PostgreSQL and MySQL with JSON containment support
  - Batch cascade delete grouped by register+schema (`applyBatchCascadeDelete()`)
  - Audit trail logging for all integrity actions (`logIntegrityAction()`, `logRestrictBlock()`)
- `lib/Dto/DeletionAnalysis.php` -- Immutable value object with `cascadeTargets`, `nullifyTargets`, `defaultTargets`, `blockers`, `chainPaths`
- `lib/Exception/ReferentialIntegrityException.php` -- Custom exception for RESTRICT blocks, returns HTTP 409 with structured `toResponseBody()`
- `lib/Service/Object/DeleteObject.php` -- Integrates with referential integrity:
  - `handleIntegrityDeletion()` orchestrates the analysis-then-apply flow
  - `executeIntegrityTransaction()` wraps all actions in `IDBConnection::beginTransaction()`/`commit()`/`rollBack()`
  - `cascadeDeleteObjects()` handles legacy `cascade: true` property behavior
  - `getLastCascadeCount()` returns total affected count
- `lib/Service/Object/SaveObject.php` -- Save-time integrity:
  - `validateReferences()` validates `$ref` properties with `validateReference: true`
  - `deleteOrphanedRelatedObjects()` cleans up orphaned sub-objects on update
- `lib/Service/Object/SaveObject/RelationCascadeHandler.php` -- Handles:
  - `resolveSchemaReference()` -- multi-format schema resolution (ID, UUID, slug, path, URL)
  - `resolveRegisterReference()` -- multi-format register resolution
  - `scanForRelations()` -- recursive relation detection in object data
  - `cascadeObjects()` -- pre-validation cascade creation for `inversedBy` properties
- `lib/Service/Object/CascadingHandler.php` -- Handles `inversedBy` cascade creation with `writeBack` support
- `lib/Service/Object/RelationHandler.php` -- Relation graph traversal:
  - `getUses()` -- outgoing references with cross-register magic table search
  - `getUsedBy()` -- incoming references via `_relations_contains` search
  - `bulkLoadRelationshipsBatched()` with a 200-id cap and 50-object batch size
  - `filterByRbac()` for RBAC-filtered relation results
- `lib/Db/Schema.php` -- Schema property `onDelete`, `validateReference`, `inversedBy`, `writeBack`, `cascade` configuration
- Schema property `onDelete` configuration supported and validated

**What is NOT yet implemented:**
- UI indication of referential integrity constraints (warning before deleting referenced objects, schema editor for `onDelete` configuration)
- `RelationCascadeHandler::cascadeSingleObject()` returns null (TODO: needs event system to avoid circular dependency with ObjectService)
- `RelationCascadeHandler::handleInverseRelationsWriteBack()` returns data unchanged (TODO: needs refactoring)

**Recently implemented:**
- Full transactional atomicity: `DeleteObject::executeIntegrityTransaction()` wraps all cascade operations + root deletion in `IDBConnection::beginTransaction()`/`commit()`/`rollBack()`
- Audit trail tagging: root deletions get `action_type: referential_integrity.root_delete` with cascade counts; cascade deletions get `referential_integrity.cascade_delete` with trigger metadata
- Bulk delete with referential integrity: `ObjectService::deleteObjects()` processes each object through `DeleteObject::deleteObject()`, skipping RESTRICT-blocked objects, returning `cascade_count`, `total_affected`, `skipped_uuids`
- Direct magic table queries for performance: `findReferencingInMagicTable()` queries specific columns instead of scanning `_relations` JSONB
- SET_NULL fallback to RESTRICT for required properties, SET_DEFAULT fallback chain
- Orphan detection and cleanup in `SaveObject::deleteOrphanedRelatedObjects()`

## Standards & References
- SQL standard referential integrity actions (CASCADE, SET NULL, SET DEFAULT, RESTRICT, NO ACTION) -- ISO/IEC 9075
- HTTP 409 Conflict (RFC 9110) for RESTRICT violations
- HTTP 422 Unprocessable Entity (RFC 4918) for invalid reference validation
- Database transaction isolation levels (ACID principles)
- JSON Schema `$ref` keyword (RFC draft-bhutton-json-schema-01)
- Competitor analysis: Directus uses database-level foreign keys with 7 relationship types (M2O, O2M, M2M, M2A); Strapi uses 10 relation types with Document Service API; OpenRegister uses application-level integrity enforcement over JSON Schema `$ref` for maximum flexibility across database backends

## Specificity Assessment
- **Specific enough to implement?** Yes -- the scenarios clearly define each action, fallback chains, transaction boundaries, and performance constraints with concrete references to implementation classes.
- **Missing/ambiguous:**
  - No specification for how referential integrity interacts with soft-delete vs hard delete (currently all operations use soft-delete)
  - No specification for webhooks/event dispatching for each cascaded object (should `IEventDispatcher` fire `BeforeObjectDeletedEvent`/`ObjectDeletedEvent` for cascade-deleted objects?)
  - Schema migration impact: when a schema's `$ref` target changes, existing objects with old references are not automatically migrated
- **Resolved questions:**
  - RESTRICT + bulk delete: skip restricted items and continue with the rest (implemented)
  - SET_NULL on required property: falls back to RESTRICT (implemented)
  - SET_DEFAULT without default: falls back to SET_NULL -> RESTRICT chain (implemented)
  - Circular reference handling: visited-set + MAX_DEPTH=10 (implemented)
  - Cross-register integrity: schema-register map from magic table names (implemented)

## Nextcloud Integration Analysis

**Status**: IMPLEMENTED (backend complete, UI pending)

**What Exists**: The core referential integrity service (`ReferentialIntegrityService.php`) is in place with all five `onDelete` behaviors functional. `DeletionAnalysis` DTO encapsulates the graph-walk results. `DeleteObject.php` integrates with the integrity service, wrapping operations in `IDBConnection` transactions. `RelationHandler` provides bidirectional graph traversal (uses/usedBy) across all magic tables. `RelationCascadeHandler` resolves schema references in multiple formats and manages cascade creation for `inversedBy` properties. `CascadingHandler` handles pre-validation cascade creation. `SaveObject` handles reference validation on save and orphan cleanup on update.

**Gap Analysis**: The `onDelete` attribute exists on schema properties but the UI does not yet expose a way to configure it visually. `cascadeSingleObject()` and `handleInverseRelationsWriteBack()` in `RelationCascadeHandler` are not yet functional (TODO: needs event system refactor). `IEventDispatcher` events are not yet fired for cascade-deleted objects, limiting visibility for other Nextcloud apps.

**Nextcloud Core Integration Points**:
- **IDBConnection transaction management**: `DeleteObject::executeIntegrityTransaction()` uses `beginTransaction()` / `commit()` / `rollBack()` via Nextcloud's database abstraction layer (Doctrine DBAL), which supports nested transactions via savepoints for recursive cascades.
- **IEventDispatcher** (pending): Fire `BeforeObjectDeletedEvent` and `ObjectDeletedEvent` for each cascade-deleted object, allowing other apps (OpenCatalogi, OpenConnector) to react. Use `GenericEvent` with context metadata indicating referential integrity trigger.
- **LoggerInterface (PSR-3)**: All integrity operations log warnings and errors via Nextcloud's logger, visible in the Nextcloud log viewer.
- **ICache (OCP\ICache)**: Consider caching resolved schema references to avoid repeated lookups during bulk operations with many cross-references.
- **Activity app integration** (pending): Register cascade deletions as activity events so the Activity stream shows "Object X was deleted (cascade from Object Y deletion)".

**Recommendation**: Remaining work priorities: (1) integrate `IEventDispatcher` for cascade-deleted objects; (2) add UI for `onDelete` configuration in schema editor; (3) add deletion confirmation dialog showing `DeletionAnalysis` preview (cascade count, affected objects); (4) complete `cascadeSingleObject()` and `handleInverseRelationsWriteBack()` via event system to break circular dependency with ObjectService.

### Requirement: Drafts take no part in RESTRICT, CASCADE or SET_NULL

An object with lifecycle status `draft` SHALL NOT be counted as a reference by
the deletion walk: it SHALL NOT block a RESTRICT delete, a CASCADE SHALL NOT
delete it, and a SET_NULL SHALL NOT clear its reference (Ruben, 8 Dec 2026,
#4709). This holds for both lookups, the reference by `$ref` and the reference
by key. A draft is often another user's and hidden from the caller, so a 409
naming it would name an object the caller cannot open. A magic table without a
`_status` column holds no drafts and is read without the draft condition.

#### Scenario: Another user's draft does not block a RESTRICT delete
- **GIVEN** user A's draft cites code `X` through a RESTRICT relation
- **WHEN** user B deletes `X`
- **THEN** the delete is not refused because of the draft
- @e2e exclude covered by tests/Unit/Service/Object/ReferentialIntegrityDraftsTest.php::testDraftsAndDeletedObjectsAreNotLive (phpunit)

#### Scenario: A CASCADE does not reach into a draft
@e2e exclude a referential-integrity data rule (a CASCADE delete leaves a draft that cites the deleted object) with no screen of its own; asserted by PHPUnit
- **GIVEN** a draft cites an object through a CASCADE relation
- **WHEN** the object is deleted
- **THEN** the draft is not deleted with it
