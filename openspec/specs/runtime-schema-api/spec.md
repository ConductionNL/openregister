---
status: done
---

# runtime-schema-api Specification

## Purpose
Provides runtime CRUD on registers and schemas so that creating, updating, or deleting a schema or register immediately invalidates the relevant cache and re-binds the affected declarative engines (lifecycle, aggregations, calculations, notifications) without a restart. Deletions are guarded by object counts and refuse with HTTP 409 unless forced, and slug-pairs are resolved to numeric IDs at the slug-aware layer for object search and application-config imports.

## Requirements

### Requirement: Runtime schema creation invalidates cache and reloads declarative engines

The system SHALL accept `POST /api/schemas` at runtime from any
authenticated caller with the `openregister.schema.write` permission,
persist the new schema via `SchemaMapper::insert`, and invalidate the
schema cache for the affected ID before returning the response. The
declarative blocks (`lifecycle`, `aggregations`, `calculations`,
`notifications`) are read from the schema when they are used, so no engine
keeps a registry to reload. The next request — including a request in
the same PHP worker — MUST observe the new schema in
`SchemaService::find` and in cache.

#### Scenario: Create schema with lifecycle metadata
- **WHEN** a client POSTs a schema body containing
  `x-openregister-lifecycle` to `/api/schemas`
- **THEN** the response is HTTP 201 with the canonical schema entity,
  `SchemaCacheHandler::invalidate(newId)` has been called, and a
  follow-up `GET /api/schemas/{newId}` in the same worker returns the
  freshly-persisted schema, whose lifecycle block the engine reads when
  it is used
- @e2e exclude an API write contract (status and cache invalidation) with no screen of its own; asserted by phpunit:Controller\SchemasControllerTest::testCreatingASchemaWithALifecycleBlockAnswers201AndInvalidatesIt

#### Scenario: Create schema without declarative metadata
- **WHEN** a client POSTs a schema body containing no `x-openregister-*`
  blocks
- **THEN** the response is HTTP 201, the cache invalidator is called,
  and each declarative engine MAY skip its reload step but MUST NOT
  raise an error
- @e2e exclude an API write contract (status and cache invalidation) with no screen of its own; asserted by phpunit:Controller\SchemasControllerTest::testCreatingASchemaWithoutDeclarativeBlocksAnswers201AndInvalidatesIt

### Requirement: Runtime schema update invalidates cache and reloads affected engines

The system SHALL accept `PUT /api/schemas/{id}` and
`PATCH /api/schemas/{id}` at runtime, persist the change via
`SchemaMapper::update`, and invalidate the schema cache for the affected
ID. The declarative blocks are read from the schema when they are used,
so the next read in the same worker sees a changed `x-openregister-*`
block without any engine reload.

#### Scenario: PATCH adds an aggregation
- **WHEN** a client PATCHes a schema to add an `x-openregister-aggregations`
  block where none existed
- **THEN** the response is HTTP 200, `SchemaCacheHandler::invalidate({id})`
  has been called, and the next read of the schema in the same worker
  returns the new aggregation block
- @e2e exclude an API write contract (status and cache invalidation) with no screen of its own; asserted by phpunit:Controller\SchemasControllerTest::testPatchAddingAnAggregationAnswers200AndInvalidatesTheSchema

#### Scenario: PUT replaces lifecycle block
- **WHEN** a client PUTs a schema whose `x-openregister-lifecycle` block
  differs from the persisted value
- **THEN** the response is HTTP 200, `SchemaCacheHandler::invalidate({id})`
  has been called, and the next read of the schema in the same worker
  returns the new lifecycle block
- @e2e exclude an API write contract (status and cache invalidation) with no screen of its own; asserted by phpunit:Controller\SchemasControllerTest::testPutReplacingTheLifecycleBlockAnswers200AndInvalidatesTheSchema

### Requirement: Runtime schema deletion is guarded by object count

The system SHALL refuse `DELETE /api/schemas/{id}` with HTTP 409
`{ "error": "schema-has-objects", "objectCount": N }` when any objects
exist that reference the schema. Callers MAY override the guard in exactly
two ways, which are **mutually exclusive**:

- `?deleteObjects=true` — the **cascade** disposition. The system SHALL
  hard-delete every object of the schema (each one audited per the
  `deletion-audit-trail` capability), SHALL drop the schema's now-empty magic
  table, and SHALL then delete the schema, leaving no orphaned rows and no
  orphaned table.
- `?force=true` — the legacy disposition, retained for API back-compat. It
  deletes the schema and **detaches** its objects, orphaning them. It MUST NOT
  be exposed in any user interface.

Passing both flags SHALL be refused with HTTP 400. The object count N SHALL
exclude soft-deleted rows.

A successful delete (by any disposition) MUST invalidate the schema cache and
remove the schema from every engine's registry.

The guard MUST be enforced at the mapper level (`SchemaMapper::delete()`), not
only in the controller, because the mapper is the choke point shared by all
deletion callers — including the AI-facing `SchemasToolProvider` and `SchemaTool`
surfaces. The mapper's object count MUST be taken from the **magic tables**; a
count taken from the retired `openregister_objects` blob table is always 0 for
magic-table objects and therefore guards nothing. `SchemaMapper::delete()` SHALL
accept an explicit force/bypass parameter, defaulting to refusing, so that only a
deliberate `?force=true` request can orphan data.

#### Scenario: Delete a schema with objects, no flag
- **WHEN** a client DELETEs `/api/schemas/{id}` where N > 0 objects
  reference the schema
- **THEN** the response is HTTP 409 with body
  `{ "error": "schema-has-objects", "objectCount": N }` and the schema
  remains persisted, along with all of its objects
- @e2e exclude an admin API with no screen of its own; asserted by phpunit:Controller\SchemasDestroySafetyTest::testDestroyWithoutForceReturns409WhenObjectsExist

#### Scenario: Cascade — delete a schema and its objects
- **WHEN** a client DELETEs `/api/schemas/{id}?deleteObjects=true` where N > 0
  objects reference the schema
- **AND** the caller passes `checkSchemaManagePermission()`
- **THEN** every object of the schema is hard-deleted, the schema's magic table
  is dropped, and the schema is removed
- **AND** the response body reports `deletedCount: N`, the deleted UUIDs, and
  `tableDropped: true`
- **AND** no row, no magic table, and no schema record referencing the schema remains
- @e2e exclude cascade delete has no screen of its own in OpenRegister (the Delete schema dialog refuses until the objects are gone and never offers deleteObjects); asserted by phpunit:SchemasDestroySafetyTest::testCascadeDeletesObjectsAndReportsWhatItRemoved and SchemaDeletionServiceTest::testCascadeDeletesObjectsDropsTableAndDeletesSchema

#### Scenario: Cascade on a schema with zero objects
- **WHEN** a client DELETEs `/api/schemas/{id}?deleteObjects=true` where 0 objects
  reference the schema
- **THEN** the schema is removed and its empty magic table is dropped
- **AND** the response reports `deletedCount: 0` and `tableDropped: true`
- @e2e exclude cascade delete has no screen of its own in OpenRegister; asserted by phpunit:SchemaDeletionServiceTest::testCascadeOnSchemaWithZeroObjects

#### Scenario: Cascade rolls back when object deletion fails
- **WHEN** a cascade delete is in progress and any audit write or row deletion fails
- **THEN** the whole transaction is rolled back
- **AND** the schema and every one of its objects remain exactly as they were
- **AND** the response is HTTP 500
- @e2e exclude a forced audit or row failure inside the cascade transaction, no screen of its own in OpenRegister; asserted by phpunit:SchemaDeletionServiceTest::testPhaseOneFailureRollsEverythingBack

#### Scenario: Cascade succeeds but the table drop fails
- **GIVEN** the objects and the schema have been deleted and committed
- **WHEN** dropping the magic table fails
- **THEN** the response is still success, reporting `tableDropped: false`
- **AND** the failure is logged at WARNING level
- **AND** the leftover table is empty, and no rollback is attempted
- @e2e exclude a forced DDL failure, no screen of its own in OpenRegister; asserted by phpunit:SchemaDeletionServiceTest::testPhaseTwoDropFailureStillReturnsSuccess and SchemasDestroySafetyTest::testCascadeReportsAFailedTableDrop

#### Scenario: Both dispositions passed at once
- **WHEN** a client DELETEs `/api/schemas/{id}?deleteObjects=true&force=true`
- **THEN** the response is HTTP 400 and the schema remains persisted
- @e2e exclude query flags on the API only, no screen of its own in OpenRegister; asserted by phpunit:SchemasDestroySafetyTest::testBothDispositionFlagsAreRefusedWith400

#### Scenario: Delete a schema with objects and force=true
- **WHEN** a client DELETEs `/api/schemas/{id}?force=true` where N > 0
  objects reference the schema
- **THEN** the response is HTTP 200, the schema is removed, and
  `SchemaCacheHandler::invalidate({id})` is called
- **AND** the objects are orphaned and the magic table is left in place
  (unchanged legacy behaviour)
- **AND** the action is logged at WARNING level with the actor's user id, the schema id and slug, and the orphan count
- @e2e exclude a forced delete with orphaned objects, no screen of its own in OpenRegister; asserted by phpunit:Controller\SchemasDestroySafetyTest::testDestroyWithForceTrueDeletesAndInvalidatesCache

#### Scenario: Delete an unused schema
- **WHEN** a client DELETEs `/api/schemas/{id}` where 0 objects
  reference the schema
- **THEN** the response is HTTP 204 and the schema is removed
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Controller\SchemasDestroySafetyTest::testDestroyOnUnusedSchemaSucceeds

#### Scenario: Mapper guard protects non-controller callers
- **GIVEN** a schema with N > 0 objects in its magic table
- **WHEN** `SchemaMapper::delete()` is invoked without the force parameter from any
  caller (including `SchemasToolProvider` and `SchemaTool`)
- **THEN** a `ValidationException` is thrown and the schema is not deleted
- @e2e exclude mapper-level guard for non-controller callers, no screen of its own in OpenRegister; asserted by phpunit:SchemaMapperDeleteGuardTest::testDeleteRefusesWhenMagicTableHoldsObjects

#### Scenario: Cascade requires manage permission
- **WHEN** a client DELETEs `/api/schemas/{id}?deleteObjects=true` and
  `checkSchemaManagePermission()` returns false
- **THEN** the response is HTTP 403 and neither the schema nor any object is deleted
- @e2e exclude cascade delete has no screen of its own in OpenRegister; asserted by phpunit:SchemasDestroySafetyTest::testCascadeWithoutManagePermissionIsRefusedWith403

### Requirement: Same CRUD guarantees apply to /api/registers

The system SHALL apply the same cache-invalidation, deletion-guard, and
audit-emit guarantees on `/api/registers` as on `/api/schemas`. Register
deletion MUST refuse when any schemas attached to the register still
have objects, unless `?force=true` is passed.

#### Scenario: Create register at runtime
- **WHEN** a client POSTs a register body to `/api/registers`
- **THEN** the response is HTTP 201 and
  `RegisterCacheHandler::invalidate({newId})` has been called
- @e2e exclude an API write contract (status and cache invalidation) with no screen of its own; asserted by phpunit:Controller\RegistersControllerWritesGoldenTest::testCreatingARegisterAnswers201AndInvalidatesItsCache

#### Scenario: Delete register with attached schemas-with-objects
- **WHEN** a client DELETEs `/api/registers/{id}` where any attached
  schema has objects
- **THEN** the response is HTTP 409 with body
  `{ "error": "register-has-objects", "objectCount": N }`
- @e2e exclude the Delete register dialog refuses earlier (while the register holds any schema), so the API 409 has no screen of its own in OpenRegister; asserted by phpunit:RegistersDestroySafetyTest::testDestroyWithoutForceReturns409WhenObjectsExist

#### Scenario: PATCH register schemas[] field
- **WHEN** a client PATCHes a register to add or remove a schema ID
  from `schemas[]`
- **THEN** the response is HTTP 200 and
  `RegisterCacheHandler::invalidate({id})` has been called
- @e2e exclude an API write contract (status and cache invalidation) with no screen of its own; asserted by phpunit:Controller\RegistersControllerWritesGoldenTest::testPatchingTheSchemasListAnswers200AndInvalidatesTheRegister

### Requirement: ObjectService.searchObjectsBySlug resolves slugs at the slug-aware layer

The system SHALL expose `ObjectService::searchObjectsBySlug(string $registerSlug, string $schemaSlug, array $filters): array` which resolves the
register slug and schema slug to their numeric IDs via
`RegisterMapper::findBySlug` and `SchemaMapper::findBySlug`,
constructs the `@self` filter with numeric IDs, and delegates to
`ObjectService::searchObjects`. The existing `searchObjects` method
SHALL document in its docblock that `@self.register` and
`@self.schema` MUST be numeric IDs, not slugs.

#### Scenario: Search by slug-pair
- **WHEN** a caller invokes
  `searchObjectsBySlug('openbuild', 'application', ['status' => 'published'])`
- **THEN** the method resolves both slugs to numeric IDs and the
  resulting query is identical to
  `searchObjects(['@self.register' => 7, '@self.schema' => 42, 'status' => 'published'])`
- @e2e exclude PHP service method, no screen of its own in OpenRegister; asserted by phpunit:ObjectServiceSearchBySlugTest::testSearchObjectsBySlugResolvesAndDelegates

#### Scenario: Unknown register slug
- **WHEN** a caller invokes `searchObjectsBySlug` with a register slug
  that no Register entity uses
- **THEN** the method throws `DoesNotExistException` with a message
  identifying the unknown slug
- @e2e exclude PHP service method, no screen of its own in OpenRegister; asserted by phpunit:ObjectServiceSearchBySlugTest::testSearchObjectsBySlugThrowsWhenRegisterSlugUnknown

#### Scenario: Unknown schema slug
- **WHEN** a caller invokes `searchObjectsBySlug` with a register slug
  that resolves and a schema slug that no Schema entity uses
- **THEN** the method throws `DoesNotExistException` identifying the
  schema slug
- @e2e exclude PHP service method, no screen of its own in OpenRegister; asserted by phpunit:ObjectServiceSearchBySlugTest::testSearchObjectsBySlugRefusesSchemaSlugOutsideTheRegister

### Requirement: importFromApp auto-creates Register from x-openregister.app

The system SHALL, when `ImportHandler::importFromApp` processes a
configuration whose root carries `x-openregister.type=application`,
create or update a Register entity using `x-openregister.app` as the
slug, `info.title` as the title, and `info.description` as the
description. The lookup MUST be idempotent per
`(slug, organisationId)`: a re-import on the same slug+org pair MUST
update the existing register rather than insert a duplicate. Every
schema imported in the same call MUST be appended to the resulting
Register's `schemas[]` field if not already present.

#### Scenario: First import of an OpenBuild application config
- **WHEN** `ImportHandler::importFromApp` runs against an OAS document
  with `x-openregister.type=application`, `x-openregister.app=openbuild`,
  `info.title='OpenBuild'`, and 3 schemas
- **THEN** a new Register row with slug=`openbuild`, title=`OpenBuild`,
  and `schemas` containing the 3 newly-created schema IDs is persisted
- @e2e exclude ImportHandler::importFromApp runs on app install, no screen of its own in OpenRegister; asserted by phpunit:ImportHandlerApplicationTypeTest::testFirstImportCreatesRegisterWithSchemaIds

#### Scenario: Re-import of the same application config
- **WHEN** the same import runs a second time against the same
  organisation
- **THEN** the existing Register row is found by `(slug=openbuild, org)`,
  its `schemas[]` is reconciled (no duplicates), and no second Register
  row is created
- @e2e exclude ImportHandler::importFromApp runs on app install, no screen of its own in OpenRegister; asserted by phpunit:ImportHandlerApplicationTypeTest::testReimportIsIdempotentOnSlug

#### Scenario: Import config without application type
- **WHEN** `ImportHandler::importFromApp` runs against an OAS document
  with no `x-openregister.type` or `x-openregister.type=library`
- **THEN** no Register row is auto-created; the existing pre-spec
  behaviour is preserved
- @e2e exclude ImportHandler::importFromApp runs on app install, no screen of its own in OpenRegister; asserted by phpunit:ImportHandlerApplicationTypeTest::testLibraryTypedConfigDoesNotCreateRegister

### Requirement: REQ-SDRAFT-001 A schema edit can be held as a draft until it is published

A schema SHALL accept a draft of its definition that does not affect validation of records until it is published. `PUT /api/schemas/{id}?draft=true` SHALL store the edit as the draft only. `POST /api/schemas/{id}/draft/publish` SHALL apply the draft through the normal update, with its breaking-change gate, version bump and one changelog entry, and SHALL clear it; a refused publish SHALL keep the draft. `DELETE /api/schemas/{id}/draft` SHALL remove it. An import SHALL NOT carry a draft.

#### Scenario: a draft does not refuse live records

- **GIVEN** a published schema and a draft that makes `email` required
- **WHEN** a client saves a record without `email`
- **THEN** the record is saved
- @e2e exclude covered by tests/Unit/Controller/SchemaDraftTest.php::testADraftDoesNotRefuseLiveRecords (phpunit)

#### Scenario: publishing applies the draft

- **GIVEN** the same draft
- **WHEN** the administrator publishes it
- **THEN** a record without `email` is refused, the schema version is bumped and the changelog has one entry for the change
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Controller\SchemaDraftTest::testPublishingAppliesTheDraftOnceWithOneChangelogEntry

### Requirement: A schema keeps its declared uniqueness constraints on save

A schema SHALL keep `configuration.uniqueConstraints` through every create, update and import, in the list form (`[{name, properties, action}]`) and the keyed form (`{name: {properties, action}}`), beside the legacy `configuration.unique`. The constraints served back SHALL be the ones declared, so the uniqueness check on a record save reads what the schema owner wrote.

#### Scenario: a declared refuse constraint survives the save

- **GIVEN** a client creates a schema with `configuration.uniqueConstraints` `[{"name": "een-bezwaar", "properties": ["besluit", "indiener"], "action": "refuse"}]`
- **WHEN** the schema is read back
- **THEN** its configuration carries that constraint unchanged
- **AND** the uniqueness check reads `een-bezwaar` as a refuse constraint
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\SchemaUniqueConstraintsConfigTest::testListedConstraintsAreKept and phpunit:Db\SchemaUniqueConstraintsConfigTest::testTheEvaluatorSeesTheSavedConstraints

#### Scenario: a record that shares its key can still be deleted

- **GIVEN** two records holding the same key, saved before the schema declared a refuse constraint on it
- **WHEN** either record is deleted
- **THEN** the delete succeeds, because removing a record never breaches uniqueness
- @e2e exclude {asserted on the real listener, evaluator and ObjectUpdatingEvent in tests/Unit/Listener/UniqueConstraintListenerDeleteTest.php; the Newman upsert collection deletes both duplicates in its tearDown}

### Requirement: A form role the consumer reads is accepted and forwards nothing (REQ-PVP-004)

An `x-openregister-extends-form` declaration SHALL accept a map role that the
shipped consumer reads to steer the form rather than to fill a property key.
Such a form role SHALL NOT count as a forwarded vocabulary key and SHALL NOT
become a key of a property built from a form submission. The accepted form
roles SHALL be published on the extending-forms read. The form roles are
`hideOnCreate`, `sort` (where the field sits), `group` (the heading it sits
under), `placeholder` (the empty input's example text), `readOnlyWhen` (a condition on the object that locks the field) and `readOnlyHint` (the reason shown while it is locked).

#### Scenario: a declaration that maps hideOnCreate is accepted

- **GIVEN** an app whose form declaration maps `hideOnCreate` to its own field
- **WHEN** a schema carrying that declaration is imported
- **THEN** the schema is saved and the declaration reports no errors
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\SchemaMapper\PropertyDeclarationRefusalsTest::testADeclarationThatMapsHideOnCreateIsAccepted

#### Scenario: a declaration that maps the layout roles is accepted

- **GIVEN** an app whose form declaration maps `sort`, `group` and `placeholder` to its own fields
- **WHEN** a schema carrying that declaration is imported
- **THEN** the schema is saved, the declaration reports no errors and none of the three is a forwarded key
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\SchemaMapper\PropertyDeclarationRefusalsTest::testADeclarationThatMapsTheLayoutRolesIsAccepted

#### Scenario: a form role forwards no key

- **GIVEN** a declaration mapping `hideOnCreate`
- **WHEN** its forwarded keys are read and a form submission is turned into a property
- **THEN** `hideOnCreate` is not among the forwarded keys and not on the property
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Schemas\ExtendingFormDeclarationTest::testTheHideOnCreateFormRoleIsAcceptedAndNotForwarded

#### Scenario: a role nobody defines is still refused

- **GIVEN** a declaration mapping a role that is neither a vocabulary key, a source alias nor a form role
- **WHEN** the declaration is validated
- **THEN** it is refused naming the role
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Schemas\ExtendingFormDeclarationTest::testARoleNobodyDefinesIsStillRefusedBesideAFormRole

### Requirement: A closed-list modifier publishes its accepted values (REQ-PVP-005)

A modifier whose value the save path checks against a closed list SHALL
publish that list as `allowedValues` on its row of the property vocabulary.
The published list SHALL be the list the save path enforces, so an app can
check its shipped schemas before an import refuses them. Today that is
`inputControl` and `matchType`.

#### Scenario: inputControl publishes the controls the save path accepts

- **GIVEN** the published property vocabulary
- **WHEN** the `inputControl` modifier row is read
- **THEN** it carries `allowedValues`, every listed value saves, and `textarea` is not listed and is refused
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Schemas\PropertyVocabularyTest::testAClosedListModifierPublishesTheListTheSavePathEnforces

### Requirement: A property declares its meaning and its help text (REQ-CLH-003)

A property MAY declare a semantic role of `title`, `status`, `assignee` or
`term`, and a schema declaring the same role on two properties SHALL fail
to save naming both. A property MAY carry administered help text,
resolvable per language, beside its existing description, and the schema
read SHALL return it in the negotiated language.

#### Scenario: one list component serves an unknown schema

- **GIVEN** a schema declaring `onderwerp` as the title and `fase` as the status
- **WHEN** the schema is read
- **THEN** the roles are returned with the properties that hold them
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Schemas\SemanticRoleHandlerTest::testTheRolesComeBackWithThePropertiesThatHoldThem

#### Scenario: two titles are refused

- **GIVEN** a schema declaring the role `title` on two properties
- **WHEN** the schema is saved
- **THEN** the save fails with 422 naming both properties
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Schemas\SemanticRoleHandlerTest::testTwoTitlesAreRefusedNamingBoth

#### Scenario: help text is read in the caller's language

- **GIVEN** a property with Dutch and English help text
- **WHEN** the schema is read with `Accept-Language: nl`
- **THEN** the Dutch help text is returned
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Schemas\SemanticRoleHandlerTest::testHelpTextIsReadInTheCallersLanguage

### Requirement: Uniqueness over a named field combination (REQ-CLH-004)

A schema MAY declare a uniqueness constraint over a named combination of
properties, with the action `refuse` or `report` on a breach. A `refuse`
constraint SHALL fail the save with 422 naming the combination and the
conflicting object. A `report` constraint SHALL let the save succeed and
SHALL record the breach where it can be read.

#### Scenario: a second bezwaar on one besluit is refused

- **GIVEN** a constraint over `besluit` and `indiener` with action `refuse`, and an object holding that pair
- **WHEN** a second object with the same pair is saved
- **THEN** the save fails with 422 naming both properties and the existing object
- @e2e exclude a save refusal with no screen of its own; asserted by phpunit:Listener\UniqueConstraintListenerGoldenTest::testRefuseStopsTheWrite; gap: the 422 status is set by the controller, not asserted at that level

#### Scenario: a reporting constraint does not block the intake

- **GIVEN** a constraint over `email` with action `report`
- **WHEN** a second object with the same e-mail is saved
- **THEN** the save succeeds and the breach is recorded and readable
- @e2e exclude a save-time report with no screen of its own; asserted by phpunit:Listener\UniqueConstraintListenerGoldenTest::testReportIsRecorded

### Requirement: A property type change on populated objects is a declared conversion (REQ-CLH-005)

The system SHALL publish which property type conversions it supports. A
conversion request on a property that has stored values SHALL first return
a preview over those values, naming how many convert and which do not. A
conversion that is not on the published list SHALL be refused with a
reason, never attempted.

#### Scenario: an administrator sees what a conversion would cost

- **GIVEN** a string property with 4,000 stored values of which 12 are not numeric
- **WHEN** a conversion to number is previewed
- **THEN** the preview reports 3,988 convertible and names the 12 that are not
- @e2e exclude covered by tests/Unit/Service/Schema/PropertyConversionServiceTest.php::testAnAdministratorSeesWhatAConversionWouldCost (phpunit)

#### Scenario: an unsupported conversion is refused

- **GIVEN** a request to convert a file property to a number
- **WHEN** the conversion is requested
- **THEN** it is refused with a reason and the property is unchanged
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Schema\PropertyConversionServiceTest::testAnUnsupportedConversionIsRefusedWithAReason

### Requirement: The property vocabulary is published (REQ-PVP-001)

The system SHALL publish every property type it accepts, with the
constraint keys that type takes, the formats it supports and a description
a human can read. The published list SHALL be generated from the same
source the save-time validator reads, so the two cannot disagree. Each
entry SHALL state whether converting a populated property to that type is
supported.

#### Scenario: an editor is generated rather than typed

- **GIVEN** an instance whose validator accepts more property types than any
  leaf editor offers
- **WHEN** the property vocabulary is read
- **THEN** every type the validator accepts is returned, each with its
  constraint keys, its formats and its conversion answer
- @e2e exclude no browser surface; asserted by phpunit:Service\Schemas\PropertyVocabularyTest::testEveryTypeRowCarriesItsConstraintsConversionAndASentence and testEveryTypeTheValidatorAcceptsIsPublished

#### Scenario: the published list cannot drift from the validator

- **GIVEN** a type accepted by the validator
- **WHEN** the vocabulary is read
- **THEN** that type is present
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Schemas\PropertyVocabularyTest::testEveryTypeTheValidatorAcceptsIsPublished

### Requirement: A declared property is validated against the vocabulary (REQ-PVP-002)

A schema save naming a property type, a constraint key or a format that
the vocabulary does not hold SHALL fail with HTTP 422 naming the offending
value. A property that validates today SHALL continue to validate.

#### Scenario: a typo does not become an untyped string

- **GIVEN** a schema declaring a property of type `sting`
- **WHEN** the schema is saved
- **THEN** the save fails with 422 naming `sting`
- @e2e exclude a save-time refusal asserted on the validator; asserted by phpunit:Service\Schemas\PropertyVocabularyTest::testATypeTheVocabularyDoesNotPublishIsRefused

#### Scenario: an unknown constraint key is refused

- **GIVEN** a property declaring a constraint key the vocabulary does not hold
- **WHEN** the schema is saved
- **THEN** the save fails with 422 naming the key
- @e2e exclude a save-time refusal asserted on the validator; asserted by phpunit:Service\Schemas\PropertyVocabularyTest::testAnUnknownConstraintKeyIsRefusedNamingIt

### Requirement: An app's property form declares what it forwards (REQ-PVP-003)

An application that lets an administrator author schema properties through
its own form SHALL declare which vocabulary keys that form forwards. The
declaration SHALL map each vocabulary key to the application's own field
name, in that direction, because that is the direction the shipped consumer
reads. The declaration SHALL be validated against the vocabulary, a
vocabulary key the vocabulary does not hold SHALL be refused naming it, and
a forwarded property SHALL be validated exactly as a directly declared one.
The declared narrowing SHALL be readable, so the difference between the
app's list and the vocabulary can be counted.

#### Scenario: a narrower editor is a stated narrowing

- **GIVEN** an app whose property form forwards six of the vocabulary's keys,
  each named on the left of its map
- **WHEN** its declaration is read
- **THEN** the six are listed and the keys it does not forward can be derived
- @e2e exclude covered by tests/Unit/Service/Schemas/ExtendingFormDeclarationTest.php::testANarrowerEditorIsAStatedNarrowing (phpunit)

#### Scenario: forwarding a key nobody defines is refused

- **GIVEN** an app declaring that its form forwards a key the vocabulary does not hold
- **WHEN** the declaration is saved
- **THEN** it is refused naming the key
- @e2e exclude covered by tests/Unit/Service/Schemas/ExtendingFormDeclarationTest.php::testForwardingAKeyNobodyDefinesIsRefused (phpunit)

#### Scenario: a key an app owns stays out of the vocabulary until it is defined

- **GIVEN** a property annotation in the `x-` namespace that this layer does
  not define
- **WHEN** a schema carrying it is saved
- **THEN** the save succeeds and the annotation is not published as a
  vocabulary key
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Schemas\PropertyVocabularyTest::testAnUndefinedVendorKeyStillSaves

### Requirement: A repeating group is a declared property kind (REQ-RGC-001)

A property MAY be declared a repeating group, naming its member
properties, a minimum and a maximum count, whether the order is
meaningful, and which member acts as the item label. Each item SHALL be
validated the way an object is validated, and a violation SHALL name the
item's position and the member property. Counts outside the declared
bounds SHALL be refused.

#### Scenario: two gemachtigden on one record

- **GIVEN** a repeating group `gemachtigden` with a maximum of three
- **WHEN** two items are saved
- **THEN** both are stored, in order, each validated
- @e2e exclude covered by tests/Unit/Service/Object/RepeatingGroupValidatorTest.php::testTwoRowsAreAccepted (phpunit)

#### Scenario: a violation says which item

- **GIVEN** the same group and an item missing a required member
- **WHEN** it is saved
- **THEN** the refusal names the item's position and the member property
- @e2e exclude covered by tests/Unit/Service/Object/RepeatingGroupValidatorTest.php::testAViolationNamesTheRowAndTheMember (phpunit)

#### Scenario: the maximum is enforced

- **GIVEN** the same group with a maximum of three
- **WHEN** four items are saved
- **THEN** the write is refused, naming the maximum
- @e2e exclude covered by tests/Unit/Service/Object/RepeatingGroupValidatorTest.php::testTheMaximumIsEnforced (phpunit)

### Requirement: A property records that a value was not supplied, with a reason (REQ-RGC-002)

A property MAY be marked as not supplied, carrying a reason from an
administered list. That state SHALL be distinguishable from empty, SHALL
satisfy a required-value rule, and SHALL be readable with the object.

#### Scenario: honest incompleteness beats a typed "onbekend"

- **GIVEN** a required property and an administered reason
- **WHEN** the property is marked not supplied with that reason
- **THEN** the object saves and the property reads as not supplied with the reason
- @e2e exclude {behaviour with no screen of its own; asserted by phpunit:Service\Object\NotSuppliedHandlerTest::testAnAdministeredReasonIsAccepted (an administered reason gives no violation), Service\Object\NotSuppliedHandlerTest::testNotSuppliedIsExcusedFromTheRequiredRule (the required rule no longer applies to that property) and Service\Object\NotSuppliedHandlerTest::testNotSuppliedIsDistinguishableFromEmpty (the property reads back as not supplied with its reason)}

#### Scenario: not supplied is not empty

- **GIVEN** one object with an empty property and one marked not supplied
- **WHEN** both are read
- **THEN** the two states are distinguishable
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Object\NotSuppliedHandlerTest::testNotSuppliedIsDistinguishableFromEmpty

### Requirement: A schema can be downloaded as a standard JSON Schema document

The system SHALL serve each schema as a JSON Schema draft 2020-12 document that carries
its properties, its required list and its constraints, so that tools outside Open
Register can read it and validate against it. The document MUST be the same definition
the save path validates records with.

#### Scenario: an outside validator reads the downloaded schema

- **WHEN** an administrator downloads a schema from its detail page
- **THEN** the file declares `$schema` draft 2020-12, and a record the API refuses for a missing required field also fails a standard JSON Schema validator run with that file
- @e2e exclude the document is a plain JSON file with no screen of its own; asserted by phpunit:Db\SchemaJsonSchemaDocumentTest::testTheDocumentIsADraft202012SchemaWithItsConstraints and testAStandardValidatorAgreesWithTheSavePath

### Requirement: A property may be declared at a scope narrower than the schema (REQ-FUC-001)

A property MAY declare a `scope` naming an organisational unit or a team.
Such a property SHALL be a full property of the schema: validated, indexed,
searchable, facetable, groupable and exportable exactly as an unscoped one.
It SHALL be returned and writable only for principals inside its scope, and
SHALL be absent from the read of a principal outside it. Adding, changing
and removing a scoped property SHALL be a declared action gated by a group,
so it can be granted without granting the schema.

#### Scenario: a team adds the field it needs

- **GIVEN** a user holding the scoped-property action for their team
- **WHEN** they add a property scoped to that team
- **THEN** the property is saved and is visible on the team's records
- @e2e exclude the schema property editor has no scope field, so declaring a scoped property has no screen of its own in OpenRegister; asserted by phpunit:SchemaSaveGovernsScopedPropertiesTest::testAMemberOfTheScopeSavesIt; gap: the property showing on the team's records not asserted

#### Scenario: the field behaves like every other field

- **GIVEN** objects carrying values for a scoped property
- **WHEN** the list is filtered, facetted and grouped on it
- **THEN** it behaves exactly as an unscoped property of the same type
- @e2e exclude the schema property editor has no scope field, so a scoped property has no screen of its own in OpenRegister; gap: filtering, faceting and grouping on a scoped property is not asserted by any test

#### Scenario: another team does not see it

- **GIVEN** the same property
- **WHEN** a user of another team reads one of those objects
- **THEN** the property is absent from the read and a write to it is refused
- @e2e exclude the schema property editor has no scope field, so a scoped property has no screen of its own in OpenRegister; asserted by phpunit:Service\Schemas\ScopedPropertyGovernanceTest::testAUserOutsideTheScopeIsRefused (the write side); gap: the read side, the property absent for another team, is not asserted

#### Scenario: an ordinary user without the action cannot add one

- **GIVEN** a user outside the declared group
- **WHEN** they try to add a scoped property
- **THEN** the request is refused
- @e2e exclude the schema property editor has no scope field, so adding a scoped property has no screen of its own; asserted by phpunit:Db\SchemaSaveGovernsScopedPropertiesTest::testSavingAScopeYouAreNotInIsRefused

### Requirement: Scoped properties are bounded, reviewable and promotable (REQ-FUC-002)

The number of scoped properties per scope SHALL be bounded by an
administered ceiling, and a property above it SHALL be refused naming the
ceiling. The system SHALL report scoped properties with no value written for
a declared period. A scoped property SHALL be promotable to a schema
property as a recorded act, and promotion SHALL keep the values already
stored.

#### Scenario: the register does not fill up unnoticed

- **GIVEN** a scope at its administered ceiling
- **WHEN** another scoped property is added
- **THEN** it is refused naming the ceiling
- @e2e exclude the schema property editor has no scope field, no screen of its own in OpenRegister; asserted by phpunit:SchemaSaveGovernsScopedPropertiesTest::testAFullScopeIsRefusedOnSave and ScopedPropertyGovernanceTest::testAScopeAtItsCeilingRefusesAndNamesIt

#### Scenario: an abandoned field is visible as abandoned

- **GIVEN** a scoped property with no values written for longer than the declared period
- **WHEN** the report is read
- **THEN** it is listed as unused
- @e2e exclude the unused report has no screen of its own in OpenRegister; asserted by phpunit:Service\Schemas\ScopedPropertyGovernanceTest::testAPropertyWithNoValuesIsReportedUnused

#### Scenario: promotion keeps what people typed

- **GIVEN** a scoped property with values on forty objects
- **WHEN** it is promoted to a schema property
- **THEN** the forty values are still readable
- **AND** the promotion is on the audit trail with its actor
- @e2e exclude promotion of a scoped property has no screen of its own in OpenRegister; asserted by phpunit:ScopedPropertyGovernanceTest::testPromotionKeepsTheNameAndEverythingElse and ScopedPropertyGovernanceTest::testThePromotionRecordNamesItsActor; gap: the forty stored values staying readable not asserted

### Requirement: A reference property may narrow its choices with a query over the record (REQ-FUC-003)

A reference property MAY declare a filter over the referenced schema whose
operands are properties of the record being edited. The options read SHALL
return only the matching objects, paged and evaluated under the caller's
access. A write of a reference outside the filter SHALL be refused on the
server with HTTP 422 naming the filter, whatever client made it. Schema save
SHALL refuse a filter naming a property that neither the record's schema nor
the referenced schema declares.

#### Scenario: only the contacts of this organisation

- **GIVEN** a case holding an organisation, and a `contactPerson` reference filtered on the contact's organisation matching it
- **WHEN** the options are read for that case
- **THEN** only contacts of that organisation are returned
- @e2e exclude no OpenRegister screen reads the reference-options endpoint (the object form's pickers do not call it); asserted by phpunit:ReferenceOptionsReaderTest::testAResolvedOperandYieldsTheFilter and ReferenceOptionsReaderTest::testTheQueryCarriesTheFilterAndThePaging; gap: the filtered search on real rows not asserted

#### Scenario: a client that ignores the filter is refused

- **GIVEN** the same property
- **WHEN** a client writes a contact of another organisation directly to the API
- **THEN** the write is refused with HTTP 422 naming the filter
- @e2e exclude a save refusal with no screen of its own; asserted by phpunit:Service\Object\SaveObject\ReferenceFilterGuardTest::testTheReferencedObjectMustMatch

#### Scenario: an unknown operand is refused at schema save

- **GIVEN** a filter naming a property neither schema declares
- **WHEN** the schema is saved
- **THEN** the save fails with HTTP 422 naming the property
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Schemas\ReferenceFilterDeclarationTest::testAnOperandNeitherSchemaDeclaresIsRefused

### Requirement: An unresolved filter offers nothing and names what it needs (REQ-FUC-004)

When the property a filter depends on holds no value, the options read SHALL
return no options and SHALL name the property whose value it needs. It SHALL
NOT return the unfiltered set.

#### Scenario: choose the organisation first

- **GIVEN** a case with no organisation chosen and a `contactPerson` reference filtered on it
- **WHEN** the options are read
- **THEN** no options are returned
- **AND** the response names the organisation property as the one it needs
- @e2e exclude no OpenRegister screen reads the reference-options endpoint (the object form's pickers do not call it); asserted by phpunit:ReferenceOptionsReaderTest::testAnUnresolvedOperandYieldsNoOptionsAndNamesIt

#### Scenario: no options is not every option

- **GIVEN** the same case
- **WHEN** the options are read
- **THEN** the full contact list is not returned
- @e2e exclude no OpenRegister screen reads the reference-options endpoint; asserted by phpunit:Controller\Support\ReferenceOptionsAnswerTest::testNoOptionsIsNotEveryOption

### Requirement: The schema bulk read reuses the hydrated entity of an unchanged row

When the host has a local memory cache, the bulk schema read SHALL keep each
schema entity it hydrates, keyed on the schema's id, its `updated` stamp and the
shape of the Schema entity class. It SHALL answer a later bulk read of the same
id and stamp with a fresh copy of that entity instead of hydrating the row
again. A changed stamp, a changed entity class or a mutation through the mapper
SHALL never be answered from an older entity. The schemas answered SHALL be the
same as before.

#### Scenario: the dashboard on a fleet install
- **GIVEN** 529 schemas whose rows have not changed since the last request
- **WHEN** the dashboard reads them in bulk
- **THEN** no schema SHALL be hydrated from its row
- **AND** the answer SHALL equal the answer built from hydrated rows
- @e2e exclude {hydration has no screen; covered by SchemaRowCacheTest, SchemaMapperScopedRowCacheTest and the live byte comparison}

#### Scenario: a schema is changed
- **GIVEN** a cached entity of a schema
- **WHEN** the schema is updated through the mapper
- **THEN** the next bulk read SHALL hydrate the new row
- @e2e exclude {hydration has no screen; asserted by phpunit:Db\SchemaMapperCompositionGoldenTest::testAnUpdateThroughTheMapperDropsTheKeptEntity (an entity kept for the same id and stamp is gone after SchemaMapper::update, so the bulk read hydrates the row) and Db\SchemaMapper\SchemaRowCacheTest::testForgetDropsTheEntityToo}

### Requirement: The parameterless schema list is served from a stamp-keyed cache

GET /api/schemas without parameters for a signed-in reader SHALL answer with the same body,
`ETag` and `Cache-Control` as when it is built, from a host-local cache of the encoded answer
(and of its gzip variant for a client that accepts gzip) when one is available. The cache key
SHALL cover every listed row's id and `updated` stamp, a generation every insert, update,
delete and cache clear through the schema mapper changes, and the installed version; an entry
SHALL live at most 300 seconds. A row without a stamp, an anonymous reader, any parameter, or
a host without a local cache SHALL get the answer built as before. A cached answer SHALL NOT
be compressed again by Nextcloud or the web server.

#### Scenario: the boot schema read on a fleet install
- **GIVEN** 397 schemas and a signed-in reader
- **WHEN** an OpenRegister page reads the schema list a second time
- **THEN** the answer SHALL come from the cache with the same body and ETag
- **AND** a client that accepts gzip SHALL get the stored gzip body with `Content-Encoding: gzip`
- @e2e exclude {a server read path with no screen of its own; covered by SchemasControllerTest, SchemaListAnswerCacheTest, PrecompressedJsonTest and the live byte comparison}

#### Scenario: a schema is written
- **GIVEN** a cached schema list
- **WHEN** a schema is created, updated or deleted through the mapper
- **THEN** the next parameterless read SHALL build the list again
- @e2e exclude {a server cache key with no screen of its own; asserted by phpunit:Db\SchemaMapperCompositionGoldenTest::testAWriteThroughTheMapperMovesTheListAnswerKey (same rows and stamps, yet insert, update and delete through SchemaMapper each give a new list key, so the next read misses and builds again) and Db\SchemaMapper\SchemaListAnswerCacheTest::testAWriteMakesEveryKeptAnswerUnreachable}

### Requirement: Schema-wide object deletion is available as a bulk operation

The system SHALL provide a working schema-wide object delete that removes every
object of a register/schema pair **without** deleting the schema itself, exposed at
`POST /api/bulk/{register}/{schema}/delete-objects`. The operation SHALL be gated on
`checkSchemaManagePermission()` and SHALL return the deleted count and the deleted UUIDs.

`ObjectService::deleteObjectsBySchema()` SHALL implement this on top of
`MagicMapper::deleteObjectsBySchema()`. It MUST collect the object UUIDs and snapshots
**before** deleting the rows, because the mapper primitive returns only a count.

#### Scenario: Bulk-delete every object of a schema
- **WHEN** a client POSTs to `/api/bulk/{register}/{schema}/delete-objects`
- **AND** the caller passes `checkSchemaManagePermission()`
- **THEN** every object of that register/schema is deleted
- **AND** the response reports `deleted_count` and `deleted_uuids`
- **AND** the schema itself remains persisted
- @e2e exclude a bulk delete API with no screen of its own; asserted by phpunit:Service\SchemaDeletionServiceTest::testBulkDeleteObjectsBySchemaReturnsCountAndUuids (every object deleted and audited, count and uuids reported, schema and table kept) and Controller\BulkControllerTest::testDeleteSchemaObjectsSuccess

#### Scenario: Schema-wide object delete no longer returns HTTP 500
- **GIVEN** `ObjectService::deleteObjectsBySchema()` previously threw a
  `RuntimeException` stub ("needs reimplementation using MagicMapper")
- **WHEN** either `/delete-objects` or the legacy `/delete-schema` bulk route is called
- **THEN** the request succeeds instead of returning HTTP 500
- @e2e exclude a bulk delete API with no screen of its own; asserted by phpunit:Controller\BulkControllerTest::testDeleteSchemaObjectsSuccess and Controller\BulkControllerTest::testDeleteSchemaSuccess (both routes answer 200 through the real service path tested in Service\SchemaDeletionServiceTest)

#### Scenario: Bulk delete on a schema with no objects
- **WHEN** a client POSTs to `/api/bulk/{register}/{schema}/delete-objects` for a
  schema with zero objects
- **THEN** the response is success with `deleted_count: 0` and an empty `deleted_uuids`
- @e2e exclude the Delete objects dialog offers no confirm on an empty schema, so the empty bulk call has no screen of its own in OpenRegister; asserted by phpunit:SchemaDeletionServiceTest::testBulkDeleteOnSchemaWithNoObjects
