---
status: done
---

# schema-migration Specification

## Purpose
Manages schema versioning and object migration by classifying every schema definition change as compatible or breaking, recording a typed changelog with the matching version bump, and stamping objects with the schema version they validated against. Provides non-mutating revalidation runs for impact analysis, declarative migration plans that transform an object population through the standard save pipeline with rollback via content versioning, and a gate that refuses breaking changes without explicit acknowledgement across every update path.

## Requirements

### Requirement: Schema definition changes MUST be classified and recorded as a changelog

The system MUST diff every schema definition update against the previous
definition and classify the resulting change set, regardless of entry
path (UI, `schemas#update`, `schemas#uploadUpdate`, the runtime schema
API, or configuration import). The classification MUST be one of:

- `compatible`: added optional property, relaxed constraint
  (e.g. lower `minLength`, wider enum), changed
  title/description/UI-only metadata. Version bump: minor for added
  properties, patch otherwise.
- `breaking`: removed property, renamed property, property type change,
  tightened constraint (e.g. higher `minLength`, narrowed enum, new
  `format`), property newly `required` without a `default`. Version
  bump: major.

The typed change list (property, kind of change, old/new fragment) MUST
be persisted per schema version and retrievable as the schema's
changelog. Updates that do not modify the definition (metadata-only
saves) MUST NOT create a changelog entry or version bump.

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Added optional property is compatible
- GIVEN a schema at version `1.2.0`
- WHEN an optional property `nickname` (string) is added
- THEN the change is classified `compatible`
- AND the version becomes `1.3.0`
- AND the changelog lists `added property nickname`

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Type change is breaking
- GIVEN a schema at version `1.3.0` with property `age` of type `string`
- WHEN `age` is changed to type `integer`
- THEN the change is classified `breaking`
- AND the version becomes `2.0.0`
- AND the changelog entry records the old and new type

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: New required property without default is breaking
- GIVEN a schema where `email` is optional
- WHEN `email` is added to `required` with no `default`
- THEN the change is classified `breaking`

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Changelog is queryable per schema
- GIVEN a schema that has been updated three times
- WHEN the changelog is requested via the API
- THEN entries are returned newest-first, each with version, timestamp, actor, classification, and the typed change list

### Requirement: A schema's object population MUST be re-validatable without mutation (impact analysis)

The system MUST provide a revalidation run that validates every
non-deleted object of a schema against either the schema's current
definition or a supplied proposed definition (dry-run of an edit),
without modifying any object. Runs MUST execute batched in a background
job, expose progress (processed/total) and a final report (valid count,
invalid count, per-object validation errors capped per object), and be
listable per schema. Two concurrent runs on the same schema MUST be
refused.

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Dry-run against a proposed definition
- GIVEN a schema with 10,000 objects and a proposed definition that tightens `minLength` on `name`
- WHEN a revalidation run is started with the proposed definition
- THEN the run executes in background batches without modifying any object
- AND the report lists each object whose `name` violates the proposed constraint

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Progress and report are queryable
- GIVEN a running revalidation
- WHEN its status is requested
- THEN processed and total counts are returned
- AND once finished, the persisted report returns valid/invalid totals and per-object errors

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Concurrent run refused
- GIVEN a revalidation run in state `running` for a schema
- WHEN a second run is started for the same schema
- THEN the request is refused with HTTP 409 referencing the active run

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Dry-run never mutates
- GIVEN any revalidation run
- WHEN it completes
- THEN no object's data, version history, or audit trail gained an entry from the run itself

### Requirement: Objects MUST carry the schema version they validated against and a queryable validity status

Every successful object write MUST stamp the object with the schema
version it validated against (`schemaVersion` in the object metadata).
A revalidation run against the **current** definition MUST update each
object's validity status (`valid` | `invalid`, with the failing
version) without altering object data. Consumers MUST be able to filter
a schema's objects by validity status and by `schemaVersion` (e.g. "all
objects last validated before 2.0.0", "all currently invalid objects").

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Write stamps the current schema version
- GIVEN a schema at version `2.0.0`
- WHEN an object is created or updated successfully
- THEN the stored object metadata records `schemaVersion: "2.0.0"`

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Revalidation marks invalid objects
- GIVEN objects written under version `1.x` and a breaking update to `2.0.0`
- WHEN a revalidation run against the current definition completes
- THEN objects failing the new definition are queryable via the validity-status filter
- AND their data is unchanged

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Filter by schema version
- GIVEN a mixed population stamped `1.3.0` and `2.0.0`
- WHEN objects are listed with a `schemaVersion` filter of `1.3.0`
- THEN only objects last validated under `1.3.0` are returned

### Requirement: Declarative migration runs MUST transform a population through the standard save pipeline

The system MUST execute migration plans: an ordered list of declarative
transforms over one schema's population, supporting at minimum:

- `rename` — move a property's value to a new name.
- `setDefault` — set a value where the property is missing/null.
- `cast` — convert a value's type (string↔number, string↔boolean,
  string→date via format); uncastable values are recorded as per-object
  failures.
- `drop` — remove a property.
- `compute` — set a property from a template over the object's own
  fields (Twig, consistent with the mapping/notification engines).

A plan MUST be previewable: applied to a bounded sample (default 10
objects) returning before/after pairs without persisting. Execution
MUST run batched in a background job, write every modified object
through the standard object save pipeline — so audit trail entries,
content versions, events/webhooks (bulk-suppression rules applying),
and system-context attribution all behave as for any other write — and
finish with a per-object report (migrated, skipped-unchanged, failed
with reason). A failed object MUST NOT abort the run by default;
`stopOnError: true` MUST halt at the first failure. Objects modified by
a migration MUST be re-stamped with the schema version they now
validate against.

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Preview shows before/after without persisting
- GIVEN a plan `[{rename: fullname → name}, {setDefault: status = "active"}]`
- WHEN the plan is previewed
- THEN up to 10 sample objects are returned as before/after pairs
- AND no object is modified

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Executed run migrates through the save pipeline
- GIVEN the same plan executed over 5,000 objects
- WHEN the run completes
- THEN every modified object has a new content version and an audit trail entry attributing the migration run
- AND the run report counts migrated, unchanged, and failed objects

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Uncastable value is reported, run continues
- GIVEN a plan with `cast: age → integer` and one object with `age: "unknown"`
- WHEN the run executes with default error policy
- THEN that object is recorded as failed with the cast error
- AND all other objects are migrated

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: stopOnError halts the run
- GIVEN the same plan with `stopOnError: true`
- WHEN the first uncastable value is hit
- THEN the run stops in state `failed`
- AND the report identifies the failing object and how many objects were already migrated
- @e2e exclude covered by tests/Unit/Service/Schema/SchemaMigrationServiceTest.php::testStopOnErrorReportsTheFailingObjectAndTheMigratedCount (phpunit)

### Requirement: Migration runs MUST be rollback-capable via content versioning

For every object a migration run modifies, the run MUST record the
object's pre-migration content-version identifier. Rolling back a
completed or failed run MUST restore each touched object to its
recorded pre-migration version, again through the standard save
pipeline (producing new audit/version entries — rollback is a forward
operation, not history erasure). Objects modified by *other* writers
after the migration MUST be skipped by rollback and listed in the
rollback report as conflicts. A rolled-back run enters state
`rolled-back` and cannot be rolled back twice.

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Rollback restores pre-migration versions
- GIVEN a completed migration run that modified 100 objects
- WHEN the run is rolled back
- THEN each of the 100 objects is restored to its recorded pre-migration version through the save pipeline
- AND the run state becomes `rolled-back`

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Post-migration edits are conflict-skipped
- GIVEN one of the migrated objects was edited by a user after the run
- WHEN the run is rolled back
- THEN that object is skipped
- AND the rollback report lists it as a conflict with its current version id

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Double rollback refused
- GIVEN a run in state `rolled-back`
- WHEN rollback is requested again
- THEN the request is refused with HTTP 409
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Schema\SchemaMigrationServiceTest::testDoubleRollbackRefused

### Requirement: Breaking schema changes MUST require explicit acknowledgement

A schema definition update classified `breaking` MUST be refused with
HTTP 409 and a structured response carrying the classification, the
typed change list, and (when available) the invalid-object count from
the most recent revalidation — unless the request carries
`acknowledgeBreaking: true`. This gate MUST apply uniformly to every
update path, including the runtime schema API used by openbuild and
virtual apps. Compatible changes MUST NOT require acknowledgement. The
acknowledgement (actor, timestamp) MUST be recorded on the changelog
entry.

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Unacknowledged breaking change refused
- GIVEN a schema update that removes property `email`
- WHEN the update is submitted without `acknowledgeBreaking`
- THEN the response is HTTP 409
- AND the body lists the classification `breaking` and the change `removed property email`

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Acknowledged breaking change proceeds
- GIVEN the same update submitted with `acknowledgeBreaking: true`
- WHEN it is processed
- THEN the schema is updated with a major version bump
- AND the changelog entry records the acknowledging actor

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Runtime schema API is gated identically
- GIVEN a breaking definition update arriving via the runtime schema API
- WHEN it lacks `acknowledgeBreaking`
- THEN it is refused with the same HTTP 409 contract as the direct API

<!-- @e2e exclude API/backend flow verified via Newman (openregister-schema-migration.postman_collection.json) + PHPUnit; no UI in this change (Phase 6.2 deferred). -->
#### Scenario: Compatible change needs no acknowledgement
- GIVEN an update adding an optional property
- WHEN it is submitted without `acknowledgeBreaking`
- THEN it succeeds
- @e2e exclude schema change classification with no screen of its own; asserted by phpunit:Service\Schema\SchemaVersioningServiceTest::testAddingAnOptionalPropertyNeedsNoAcknowledgement (an added optional property classifies as compatible from the two definitions and passes the gate unacknowledged; the same property made required is breaking)

### Requirement: Migrations are reachable from the schema page

The schema page SHALL offer a Migrations tab that lists earlier runs, previews an
operation with the number of objects it touches, runs it, and rolls back a run.

#### Scenario: A functional administrator renames a field from the schema page

- **GIVEN** the schema `meldingen` with 1,200 objects carrying `omschrijving`
- **WHEN** a functional administrator opens the Migrations tab, builds a rename from `omschrijving` to `toelichting`, and previews it
- **THEN** the preview says 1,200 objects will change
- **AND** after running it, each object carries its old value under `toelichting`

### Requirement: A record type can be renamed without breaking its links

The system SHALL offer a `renameSchema` operation that changes a schema's slug,
records the old slug in `formerSlugs`, and rewrites every `$ref` and `items.$ref` in
other schemas that named the old slug, as one run that rollback undoes.

#### Scenario: Links from other schemas follow the rename
@e2e exclude no screen: a service rewrite of stored schema references; asserted by phpunit:Service\Schema\SchemaReferencePathsTest::testRewriteChangesOnlyReferencesThatNameTheSlug (a bare or path `$ref` to the old slug names the new one) and phpunit:Service\Schema\SchemaSlugRenameRollbackTest::testRestoredAndEditedPathsAreCountedPerPath (rolling back puts the old `$ref` and the old slug back)

- **GIVEN** the schema `document` with a property `$ref: melding`
- **WHEN** an administrator renames the schema `melding` to `signaal`
- **THEN** `document`'s property carries `$ref: signaal`
- **AND** rolling the run back restores `$ref: melding` and the slug `melding`
- @e2e exclude covered by tests/Unit/Service/Schema/SchemaSlugRenameRunRollbackTest.php::testLinksFromOtherSchemasFollowTheRenameAndComeBackOnRollback (phpunit)

### Requirement: A former slug keeps answering and says where to go

A request that names a former slug in an object path SHALL be served as the renamed
schema, with a `Deprecation` header and a `Link` header with `rel="successor-version"`
naming the current path. A current slug MUST win over a former one.

#### Scenario: An integration still calls the old path

- **GIVEN** the schema renamed from `melding` to `signaal`
- **WHEN** an integration requests `GET /api/objects/meldingen-register/melding`
- **THEN** the response is 200 with the objects of `signaal`
- **AND** it carries `Deprecation` and a `Link` to `/api/objects/meldingen-register/signaal`
- @e2e exclude covered by tests/Unit/Service/Schema/FormerSlugResolutionTest.php::testAFormerSlugResolvesInsideTheRegisterAfterTheCurrentSlugsMiss (phpunit; the former slug finds the renamed schema), ::testAFormerSlugCarriesDeprecationAndASuccessorLink and ::testTheSignalIsAddedToTheResponse (phpunit; `Deprecation: true` and a `Link` to the current path with `rel="successor-version"`, set on the response)

#### Scenario: An app update does not recreate a renamed schema

- **GIVEN** a schema shipped by an app as `melding` and renamed to `signaal` by the administrator
- **WHEN** the app's register descriptor is imported again with the slug `melding`
- **THEN** the import updates `signaal` and creates no schema named `melding`
- @e2e exclude covered by tests/Unit/Service/Schema/FormerSlugResolutionTest.php::testAReImportWithTheOldSlugFindsTheRenamedSchemaInTheRegister (phpunit)

### Requirement: The breaking-change gate shows who will be affected

The 409 that refuses an unacknowledged breaking schema change SHALL report the
number of accounts that called the schema's object routes in the last 90 days,
the ten busiest of them with their call counts and last call, and the number of
followers. When the caller record is switched off, the response SHALL say so
instead of reporting zero.

#### Scenario: the administrator sees two suppliers before acknowledging

- **GIVEN** a schema "Melding" whose objects two supplier accounts called last month
- **WHEN** a functional administrator sends a `PUT /api/schemas/{id}` that removes a required property, without `acknowledgeBreaking`
- **THEN** the response is 409 and `affectedCallers.count` is 2, with both accounts in `affectedCallers.top`
- @e2e exclude covered by tests/Unit/Controller/SchemasControllerWriteGoldenTest.php::testWriteMatchesGolden (phpunit; case 'update breaking refused': 409 with affectedCallers.count 2 and both leveranciers in top) and tests/Unit/Service/Schema/SchemaChangeNoticeServiceTest.php::testTheGateShowsTwoSuppliersAndTheFollowers (phpunit; the reach counts callers of the schema's object routes over 90 days)

### Requirement: An acknowledged breaking change tells the people who build on the schema

After a breaking schema change is acknowledged and applied, a background job
SHALL notify, once each, every account that called the schema's object routes
in the last 90 days and every follower of the schema, who can still read the
schema, up to 500 recipients. The notification SHALL name the schema, the new
version and the changelog, and SHALL carry the administrator's `changeNotice`
when one was given. The changelog entry SHALL record how many were told.

#### Scenario: a supplier is told

- **GIVEN** the same schema and change, now sent with `acknowledgeBreaking: true` and `changeNotice: "Field toelichting is removed, use omschrijving"`
- **WHEN** the notice job has run
- **THEN** each supplier account has a Nextcloud notification naming "Melding", the new major version and the note, linking to the schema changelog
- **AND** `GET /api/schemas/{id}/changelog` shows the entry with `noticeSentTo` 2
- @e2e exclude {a background notice with no screen of its own; asserted by phpunit:Service\Schema\SchemaChangeNoticeServiceTest::testASupplierIsToldAndTheCountIsRecorded (both suppliers get schema_breaking_change naming Melding, 2.0.0 and the note; recordNotice stores 2) and phpunit:Notification\SchemaChangeSubjectRendererTest::testASupplierReadsTheSchemaVersionNoteAndChangelogLink (the rendered notification names schema, version and note and links to the schema changelog)}

### Requirement: A reader may follow a schema's breaking changes

A user who may read a schema SHALL be able to follow and unfollow its breaking
changes at `/api/schemas/{id}/change-followers`. A user who may not read the
schema SHALL receive 404.

#### Scenario: a data user follows a dataset

- **GIVEN** a signed-in data user who can read the "Melding" schema
- **WHEN** they call `POST /api/schemas/{id}/change-followers`
- **THEN** the response is 201, and the next acknowledged breaking change to "Melding" notifies them
- @e2e exclude covered by tests/Unit/Controller/SchemaChangeFollowersControllerTest.php::testAReaderFollowsAndIsAnswered201 (phpunit; 201) and tests/Unit/Service/Schema/SchemaChangeNoticeServiceTest.php::testRecipientsAreToldOnceAndOnlyWhenTheyExistAndMayRead (phpunit; a follower who may read is a recipient of the next notice)

### Requirement: Clients see a breaking change on the schema's responses

For 30 days after a breaking change, responses of the schema's object read and
list routes SHALL carry a header naming the new version and the moment of the
change, and a `Link` to the schema changelog.

#### Scenario: an unattended client sees the header

- **GIVEN** a breaking change to "Melding" applied yesterday
- **WHEN** any client calls `GET /api/objects/{register}/melding`
- **THEN** the response carries `OpenRegister-Schema-Changed` with the new version and a `Link` to `/api/schemas/{id}/changelog`
- @e2e exclude covered by tests/Unit/Middleware/SchemaChangeHeaderMiddlewareTest.php::testAListOfManyObjectsDoesOneLookupAndCarriesTheHeaders (phpunit; OpenRegister-Schema-Changed names version 2.0.0 and the moment, Link points at /api/schemas/12/changelog)
