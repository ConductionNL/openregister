# silent-field-loss Specification

## Purpose
A schema slug that matches several schemas resolves the same way every time, a slug collision is reported by name, and a property the schema does not declare is reported instead of dropped without a word.

## Requirements

### Requirement: A slug that matches several schemas resolves deterministically (REQ-SL-001)

`SchemaMapper::find()` SHALL order its candidate rows before taking one, and
SHALL cap the read so the choice is explicit rather than left to the storage
engine. The order SHALL be:

1. an exact primary-key match, when the identifier is numeric (existing);
2. a row whose `application` is set, ahead of a row whose `application` is empty
   or null;
3. then the lowest `id`.

Rule 2 exists because the unique key is `(organisation, application, slug)`: the
key expresses OWNERSHIP, so a leftover row that no app claims SHALL NOT shadow an
app's real schema. Rule 3 matches `RegisterMapper::find()` and the
`openregister:schemas:dedup` keep-the-lowest rule.

Cross-application slug sharing SHALL remain permitted. Migration
`Version1Date20260723000000` widened the key deliberately so two apps can each own
a schema with a generic slug; reverting that would restore the collision it fixed.

When the identifier matches more than one schema, `SchemaMapper` SHALL log a
warning naming every candidate and the one it resolved to.

#### Scenario: An owned schema beats an unattributed one

- **GIVEN** two schemas share a slug, one with `application` set and one without
- **WHEN** the slug is resolved
- **THEN** the one with `application` set is returned
- @e2e exclude {no screen: slug resolution order inside SchemaMapper; no page creates two schemas sharing a slug; asserted by SchemaMapperFindGoldenTest::testFindMatchesGolden (case 'ambiguous slug')}

#### Scenario: An ambiguous identifier is reported

- **GIVEN** a slug matching more than one schema
- **WHEN** it is resolved
- **THEN** a warning names every candidate and the resolved row

@e2e exclude data-layer resolution — proven against the live duplicate
(schemas 5012 `application=''` and 5020 `application='hermiq'`, both slug
`agentflow`): the unordered query returns 5012 first, and so would a naive
`ORDER BY id ASC`; the new tie-break returns 5020, which is the schema the 64
live objects are in and the only one of the two that declares `description`

### Requirement: The slug-collision message survives the index rename (REQ-SL-002)

`DatabaseConstraintException` SHALL recognise both the pre-migration index names
(`schemas_organisation_slug_unique`, `registers_organisation_slug_unique`) and
the post-migration ones (`schemas_org_app_slug_unique`,
`registers_org_app_slug_unique`).

#### Scenario: The current index name produces the specific message

- **GIVEN** a duplicate-key error naming `schemas_org_app_slug_unique`
- **WHEN** it is translated
- **THEN** the message says a schema with this slug already exists
- @e2e exclude {no screen: the message is built from a database constraint name inside DatabaseConstraintException; asserted by DatabaseConstraintExceptionSlugTest::testCurrentIndexNamesAreRecognised}

#### Scenario: An unrelated unique index keeps the generic message

- **GIVEN** a duplicate-key error naming some other unique index
- **WHEN** it is translated
- **THEN** the generic message is returned
- @e2e exclude covered by tests/Unit/Exception/DatabaseConstraintExceptionSlugTest.php::testAnUnrelatedUniqueIndexKeepsTheGenericMessage (phpunit)


### Requirement: A property the schema does not declare is never dropped silently (REQ-SL-003)

`MagicMapper::prepareObjectDataForTable()` copies only the schema's declared
properties into the row, and there is no JSON blob column to fall back on, so an
undeclared property is discarded permanently. It SHALL log a warning naming every
discarded property and the schema, so the loss is visible.

`ImportService` filters undeclared keys BEFORE the save, so that warning can never
see them; the import summary SHALL therefore carry a `warnings` entry naming the
row and the dropped properties.

Neither SHALL reject the write. The DB write boundary is far too late for a clean
400 — the entity is built, folders may exist and cascades have run — and rejecting
would break every caller that harmlessly posts an extra key. The requirement is
VISIBILITY, not refusal.

Envelope and metadata keys (`@`-prefixed, `_`-prefixed, `id`, `uuid`) SHALL NOT be
reported: they are not user data the schema was meant to declare, and reporting
them would fire on every save.

#### Scenario: An undeclared property is reported

- **GIVEN** a payload carrying `$bindings`, which the schema does not declare
- **WHEN** the object is saved
- **THEN** the property is still not stored, and a warning names it
- @e2e exclude {no screen: the report is a server log warning; asserted by MagicMapperTest::testUndeclaredPropertiesAreDroppedButReported}

#### Scenario: A fully declared payload reports nothing

- **GIVEN** a payload whose every key the schema declares
- **WHEN** the object is saved
- **THEN** no drop warning is logged

The warning SHALL be logged once per schema and property per process (one
request, or one occ or cron run), not once per write: one import of thousands
of objects carrying the same undeclared key logged one identical warning per
object, and a throwaway instance wrote a 28 GB log that way. A property a schema
has not yet discarded in that process SHALL still warn, naming only itself.
- @e2e exclude {no screen: the absence of a server log warning; asserted by MagicMapperTest::testAFullyDeclaredPayloadReportsNoDrop}

#### Scenario: The same discard is reported once per request

- **GIVEN** three writes in one request, each carrying `legacy`, which the schema does not declare
- **WHEN** they are saved
- **THEN** exactly one warning names `legacy`
- @e2e exclude {no screen: server log warnings per request; asserted by MagicMapperTest::testTheSameDiscardIsReportedOncePerRequest}

#### Scenario: A new undeclared property still warns

- **GIVEN** a request that already reported `legacy` for a schema
- **WHEN** a later write to that schema carries `legacy` and `drifted`
- **THEN** a warning names `drifted` only
- @e2e exclude {no screen: server log warnings per request; asserted by MagicMapperTest::testANewUndeclaredPropertyIsStillReported}

#### Scenario: The same key on another schema warns

- **GIVEN** a request that already reported `legacy` for one schema
- **WHEN** a write to a second schema carries `legacy`
- **THEN** a warning names `legacy` for the second schema
- @e2e exclude {no screen: server log warnings per request; asserted by MagicMapperTest::testTheSameKeyOnAnotherSchemaIsReported}

#### Scenario: A top-level uuid is not reported

- **GIVEN** a payload carrying `uuid`, which the schema does not declare
- **WHEN** the object is saved
- **THEN** no drop warning names `uuid`

@e2e exclude data-layer write boundary — covered by MagicMapperTest with a
positive control; verified against live data (the agentflow table has no
`$bindings` / `$comment` column while every hydra flow document carries both)

### Requirement: A write answers with what it stored

The answer to a single-object create or update SHALL hold only the properties
the row stored: a user-data key the schema does not declare SHALL NOT appear
in it. The listeners handed the written entity SHALL see the same.

#### Scenario: an undeclared key is not echoed
- **GIVEN** a schema declaring `title` and `note`
- **WHEN** a caller POSTs `{"title": "T1", "bogus": "x"}`
- **THEN** the 201 answer SHALL NOT contain `bogus`
- **AND** its keys SHALL be those a GET of the object returns
- @e2e exclude {no screen: the only form that sends free JSON is the object modal's CodeMirror Data tab, which tests/e2e/crud/object-crud.spec.ts records as not driveable or assertable headlessly; the 201 body belongs in Newman; asserted by MagicDroppedPropertiesForgetTest::testAnUndeclaredKeyLeavesTheEntity}
