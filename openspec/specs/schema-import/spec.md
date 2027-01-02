---
status: done
---

# schema-import Specification

## Purpose
Imports register schemas from external vocabulary standards — Schema.org types and GGM (Gemeentelijk Gegevensmodel) objecttypes — out of bundled versioned snapshots or uploaded export files, mapping each standard's datatypes, descriptions, and reference lists into JSON Schema and pre-filling JSON-LD term mappings. Importable types are discoverable by search, schema uploads are dialect-aware and reject unidentifiable input, and every imported schema records its provenance so it can be re-imported with a guarded diff preview that preserves local additions and flags conflicts.

## Requirements

### Requirement: Schema.org types MUST be importable as register schemas

The system MUST import a Schema.org type — referenced by IRI
(`https://schema.org/Person`) or bare name (`Person`) — from a bundled,
versioned snapshot of the official Schema.org vocabulary release,
producing a register schema where:

- each imported Schema.org property becomes a JSON Schema property with
  its description carried over;
- Schema.org datatypes map to JSON Schema types/formats (`Text` →
  `string`; `Number` → `number`; `Integer` → `integer`; `Boolean` →
  `boolean`; `Date` → `string`/`format: date`; `DateTime` →
  `string`/`format: date-time`; `URL` → `string`/`format: uri`;
  object-typed ranges default to `string`/`format: uri` references;
  multi-type ranges map to the most permissive of their members);
- the type's **direct** properties are imported by default; properties
  inherited from ancestor types are included only when requested;
- the caller MAY restrict the import to an explicit property subset,
  and the response identifies any requested properties that do not
  exist on the type;
- the schema's `configuration.jsonld` block (per `json-ld-output`) is
  pre-filled with `@vocab: https://schema.org/`, the class IRI as the
  type mapping, and per-property term mappings — so JSON-LD output of
  the schema's objects is Schema.org-conformant without manual mapping;
- an unknown type reference fails with HTTP 404 naming the reference.

#### Scenario: Import schema:Person with a property subset
- GIVEN the bundled Schema.org snapshot
- WHEN `Person` is imported with the property subset `["givenName", "familyName", "email", "birthDate"]`
- THEN a schema is created with exactly those four properties
- AND `birthDate` has type `string` with `format: date`, and `email` carries the Schema.org description
- AND `configuration.jsonld` maps the schema to `https://schema.org/Person` and each property to its Schema.org term

#### Scenario: JSON-LD output of an imported type is Schema.org-conformant
- GIVEN a schema imported from `schema:Person`
- WHEN an object of that schema is requested with `Accept: application/ld+json`
- THEN the serialized `@type` resolves to `https://schema.org/Person`
- AND the imported properties resolve to `https://schema.org/...` terms via the pre-filled mapping
- @e2e exclude {a JSON-LD response with no screen of its own; asserted by SchemaOrgImportJsonLdOutputTest::testJsonLdOutputOfAnImportedTypeIsSchemaOrgConformant (phpunit)}

#### Scenario: Ancestor properties are opt-in
- GIVEN `Person` is a subtype of `Thing`
- WHEN `Person` is imported without the include-ancestors option
- THEN `Thing`-level properties such as `name` and `description` are not included
- AND importing with include-ancestors adds them

#### Scenario: Unknown type fails clearly
- WHEN a type `Persoon` (not in the Schema.org vocabulary) is imported
- THEN the request fails with HTTP 404 identifying the unknown reference

### Requirement: GGM objecttypes MUST be importable as register schemas

The system MUST import a GGM (Gemeentelijk Gegevensmodel) objecttype
from a bundled, versioned snapshot of a published GGM release — or from
an uploaded GGM export file — producing a register schema where:

- the objecttype's Dutch name and definition become the schema's title
  and description, and each attribuutsoort's Dutch name/definition
  become the property title/description (Dutch text preserved
  verbatim);
- GGM attribute types map to JSON Schema types/formats (tekst →
  `string`; geheel getal → `integer`; decimaal → `number`; boolean →
  `boolean`; datum → `string`/`format: date`; datumtijd →
  `string`/`format: date-time`);
- attributes bound to a referentielijst whose values are present in the
  source are imported as `enum` values;
- relations to other objecttypes are imported as reference properties
  (string identifiers), NOT recursively imported;
- the import records which GGM release version it came from.

#### Scenario: Import a GGM objecttype with Dutch metadata
- GIVEN the bundled GGM snapshot
- WHEN a GGM objecttype (e.g. a municipal domain objecttype) is imported
- THEN the schema's title and description are the objecttype's Dutch name and definition
- AND each attribute's type maps per the GGM mapping table

#### Scenario: Referentielijst becomes an enum
- GIVEN an imported objecttype with an attribute bound to a referentielijst whose values are in the source
- WHEN the import completes
- THEN the property carries those values as `enum`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\SchemaImport\GgmImporterTest::testReferentielijstBecomesEnum

#### Scenario: Relations become references, not recursive imports
- GIVEN an objecttype with a relation to another objecttype
- WHEN it is imported
- THEN the relation is a single reference property
- AND no second schema is created implicitly
- @e2e exclude {importer output asserted in unit tests; asserted by phpunit:Service\SchemaImport\GgmImporterTest::testRelationBecomesReferenceNotRecursive (heeftBetrekkingOp is one string/uri property, one ImportedSchema, no nested objecttype)}

#### Scenario: GGM export upload
- GIVEN a GGM export file uploaded by an administrator
- WHEN an objecttype from that file is imported
- THEN the resulting schema is equivalent to a snapshot-based import of the same objecttype, with provenance pointing at the uploaded source
- @e2e exclude {importer output asserted in unit tests; asserted by phpunit:Service\SchemaImport\GgmImporterTest::testUploadEquivalentToSnapshotImport (identical properties to the snapshot import, importSource.source upload)}

### Requirement: Importable types MUST be discoverable

The system MUST expose discovery endpoints that list/search importable
Schema.org types and GGM objecttypes by name over the bundled
snapshots, returning for each candidate its identifier, label,
description, and (for Schema.org) its parent type. Discovery MUST also
report the snapshot version in use. Administrators MUST be able to see
which snapshot versions are bundled.

#### Scenario: Search Schema.org types
- WHEN the Schema.org discovery endpoint is queried with `q=person`
- THEN the results include `Person` with its IRI, description, and parent type `Thing`
- AND the response carries the Schema.org snapshot version

#### Scenario: Search GGM objecttypes
- WHEN the GGM discovery endpoint is queried with a Dutch term
- THEN matching objecttypes are returned with their Dutch definitions and the GGM release version

### Requirement: Schema upload MUST detect or be told its dialect and reject unidentifiable input

The system MUST treat the schema ingestion path (`schemas#upload` /
`schemas#uploadUpdate`) as dialect-aware. The path
MUST accept an optional explicit `dialect` parameter (`json-schema`,
`openapi`, `schema.org`, `ggm`). When absent, the dialect MUST be
detected: a `$schema`/JSON-Schema shape → `json-schema`; an
`openapi`/`components` document → `openapi` (existing behaviour, now
labelled); Schema.org JSON-LD markers (`@context` referencing
schema.org) → `schema.org`; GGM export markers → `ggm`. An explicit
`dialect` overrides detection. Input matching no dialect MUST fail with
HTTP 422 and a structured error instead of being mis-ingested as JSON
Schema. Existing JSON Schema and OpenAPI uploads MUST behave unchanged.

#### Scenario: Explicit dialect overrides detection
- GIVEN an uploaded document that detection would classify as `json-schema`
- WHEN it is uploaded with `dialect: "schema.org"`
- THEN it is processed by the Schema.org import path (and fails its validation if it is not Schema.org input)
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\SchemaImport\SchemaImportServiceTest::testResolveUploadDialectExplicitWins

#### Scenario: Undetectable input rejected
- GIVEN an uploaded JSON document matching no known dialect
- WHEN it is uploaded without an explicit dialect
- THEN the upload fails with HTTP 422 and a structured error listing the supported dialects
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\SchemaImport\SchemaImportServiceTest::testResolveUploadDialectUndetectableThrows422

#### Scenario: Existing uploads unaffected
- GIVEN a plain JSON Schema document
- WHEN it is uploaded without a dialect parameter
- THEN it is ingested exactly as before this change
- @e2e exclude covered by tests/Unit/Service/SchemaImport/SchemaImportServiceTest.php::testAPlainJsonSchemaWithoutADialectResolvesToJsonSchema (phpunit; sniffed as json-schema) and tests/Unit/Controller/SchemasControllerReadAndDialectCharacterisationTest.php::testJsonSchemaAndOpenapiPassThrough (phpunit; the document returned unchanged, no import call)

### Requirement: Imported schemas MUST record provenance and support guarded update-from-source

Every standards-imported schema MUST record, in its configuration, an
import source block: dialect, source identifier (type IRI / objecttype
id), source/snapshot version, and import timestamp. Re-importing the
same source onto an existing schema MUST:

- produce a **diff preview** (added/removed/changed properties between
  the schema's current definition and the fresh import) before
  applying;
- preserve locally added properties untouched;
- report — not silently overwrite — properties whose local definition
  was modified after import and which the new source also changes
  (conflicts require explicit per-property confirmation);
- flow through the standard schema-update path, so version bump,
  changelog, and the breaking-change acknowledgement gate (per
  `schema-migration`, when present) apply as for any other update.

Provenance MUST be visible via the schemas API.

#### Scenario: Provenance recorded on import
- GIVEN a schema imported from `schema:Person` (snapshot vX)
- WHEN the schema is read via the API
- THEN its configuration exposes dialect `schema.org`, source `https://schema.org/Person`, snapshot version, and import timestamp

#### Scenario: Update-from-source previews the diff
- GIVEN an imported schema and a newer source snapshot that adds a property
- WHEN update-from-source is requested
- THEN a diff preview lists the added property
- AND nothing is applied until the update is confirmed
- @e2e exclude covered by tests/Unit/Service/SchemaImport/SchemaImportServiceTest.php::testPreviewUpdateFromSourcePreviewsAddedProperty (phpunit)

#### Scenario: Local additions survive re-import
- GIVEN an imported schema to which a local property `internalNote` was added
- WHEN update-from-source is confirmed
- THEN `internalNote` is preserved unchanged
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\SchemaImport\ThreeWayMergeTest::testLocalAdditionKept

#### Scenario: Locally modified property conflicts are reported
- GIVEN an imported property whose constraints were locally tightened
- AND the new source also changes that property
- WHEN update-from-source is requested
- THEN the property is flagged as a conflict requiring explicit per-property confirmation
- AND it is not overwritten without that confirmation
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\SchemaImport\ThreeWayMergeTest::testConflictReportedWhenBothChanged and phpunit:Service\SchemaImport\ThreeWayMergeTest::testConflictAppliedWhenResolved

### Requirement: A shipped property missing from the instance is restored on upgrade

When an app's upgrade imports a schema, a property the app ships that the instance holds no part of SHALL be written from the shipped definition, even when the shipped baseline already names it. Such a property never reached the instance; it SHALL NOT be read as a local deletion, kept absent, or reported as a conflict. A property the instance holds with one part changed or removed stays a local change.

#### Scenario: an upgrade puts back properties an earlier import did not land

- **GIVEN** a stored LearnerProfile schema with 16 properties, a shipped baseline and a new release that both name 30, and a release that also edits `personalNumber.x-notes`
- **WHEN** the upgrade runs
- **THEN** the written schema has all 30 properties, `personalNumber` as shipped, and no conflict is reported
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ShippedBaseline\ShippedConfigurationGuardTest::testAShippedPropertyMissingFromTheInstanceIsRestored

#### Scenario: a part removed locally from a property the instance has stays removed

- **GIVEN** a stored property `toelichting` whose `maxLength` was removed locally
- **WHEN** an upgrade that still ships `maxLength` runs
- **THEN** `toelichting` keeps no `maxLength` and the part is reported as preserved
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ShippedBaseline\ShippedConfigurationGuardTest::testALeafRemovedLocallyStaysRemoved

### Requirement: An untyped property stays untyped on import

A schema property that an imported descriptor declares without a `type` SHALL be stored without one. The import SHALL NOT narrow it to `string`, so a property whose values come in several shapes (a boolean or a date) keeps accepting all of them. A property with a `type` SHALL keep exactly the type it declares, a list of types included. A null `type` declares nothing and is dropped. A property that declares only a `format` is typed `string`, the type every format belongs to. A schema already stored with a `type: string` an earlier import wrote by default is not changed by this: a stored `string` cannot be told apart from a declared one.

#### Scenario: an untyped property keeps no type on import

- **GIVEN** an app register fragment whose schema declares `"lts": {"title": "LTS", "description": "Long-term support"}` with no `type`
- **WHEN** the fragment is imported
- **THEN** the stored schema's `lts` has no `type` key
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Configuration\ImportHandlerTest::testImportSchemaKeepsAnUntypedPropertyUntyped

#### Scenario: a typed property keeps its declared type

- **GIVEN** a fragment property with `type: integer` or `type: ["string", "null"]`
- **WHEN** it is imported
- **THEN** its type is kept exactly as declared
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Configuration\ImportedSchemaShapeTest::testAPropertyLeavesInItsExpectedShape

#### Scenario: values of any shape of an untyped property round-trip with their own type

- **GIVEN** a stored schema whose `lts` property has no `type` and no `format`
- **WHEN** objects are saved with `lts: false`, `lts: true` and `lts: "2024-11-01"`
- **THEN** all three are stored, in a JSON column, and a read returns the JSON type that was written (`false`, not `0` or `""`; `"1"` stays a string)
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\UntypedPropertyStorageTest::testAValueRoundTripsWithItsOwnType

#### Scenario: a column stored before keeps its values when it becomes JSON

- **GIVEN** an untyped property whose magic-table column was created as text, holding `"5"` and `"Hello"`
- **WHEN** the table is synced on PostgreSQL
- **THEN** the column becomes JSON with every old value stored as a JSON string, so `"5"` still reads as the string `"5"`
- AND a schema stored before this change with the defaulted `type: string` is left as it is: a stored `string` cannot be told apart from a declared one
- @e2e exclude a DDL step with no screen of its own; asserted by phpunit:Db\MagicMapper\MagicColumnRetyperTest::testAnUntypedTextColumnBecomesJsonKeepingItsValues

#### Scenario: equality on an untyped property matches its JSON value

- **GIVEN** objects whose untyped `lts` is `true`, `false` and `"2024-11-01"`
- **WHEN** a search filters `lts=true`, `lts=false` and `lts=2024-11-01`
- **THEN** each returns exactly the object with that value, because the column is compared as its JSON text
- AND a stored string that spells `true` is found through a typed string property only
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Db\MagicMapper\MagicSearchHandlerUntypedFilterTest::testEqualityOnAnUntypedPropertyComparesTheJsonTextOnPostgres

#### Scenario: a facet on an untyped property counts each JSON value

- **GIVEN** the same objects
- **WHEN** `lts` is faceted
- **THEN** the buckets are `true`, `false` and `2024-11-01`, one each
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Db\MagicMapper\UntypedPropertyFilterTest::testAFacetBucketKeyIsTheValueTheJsonTextHolds

#### Scenario: no btree index is declared on an untyped JSON column

- **GIVEN** a schema with an untyped property
- **WHEN** its magic table is created or synced
- **THEN** no index is declared for that column
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Db\MagicMapper\UntypedPropertyStorageTest::testARequiredUntypedPropertyGetsNoEqualityIndex

### Requirement: A schema retired from a descriptor MUST be removable from the instance

Removing a schema from an app's register descriptor does not remove it from the
instance. `ImportHandler` unions the freshly-imported schema ids into the
register's existing list and prunes only the ids it has just shadowed by slug,
so a retired schema keeps its row, its magic table and its place in the
register's `schemas` array indefinitely. On a shared instance that is how a
cross-app slug collision outlives the descriptor change intended to end it.

OpenRegister MUST therefore offer an operator command that removes a named,
app-owned schema: `openregister:schemas:prune-retired --app <appId> --slug <slug>`.

The command MUST be scoped by owning application, so it can never reach a
same-slug schema another app owns. It MUST be dry-run by default. It MUST
refuse a schema that still owns objects unless `--force` is given, and a schema
holding frozen, archived or locked rows unless `--force-kept-rows` is given too. It MUST
unlink the schema id from every referencing register before the row is deleted,
matching both the integer and the string form of the id, because the stored list
holds either depending on which import era wrote it.

#### Scenario: A retired schema is removed with its table and its links
- GIVEN app `filinq` owns schema `product`, which owns no objects
- AND one register references that schema id
- WHEN `openregister:schemas:prune-retired --app filinq --slug product --apply` runs
- THEN the schema row is deleted and its magic table is dropped
- AND the referencing register no longer lists that schema id
- @e2e exclude {occ operator command (openregister:schemas:prune-retired) with no screen; a browser cannot run occ. PHPUnit PruneRetiredSchemasCommandGoldenTest::testApplyMatrix, PruneRetiredSchemasArchivalTest::testTheRegisterIsUnlinkedAfterTheTeardown and PruneRetiredSchemasCommandTest::testRemovesBothFormsAtOnce}

#### Scenario: The command cannot reach another app's same-slug schema
- GIVEN app `filinq` owns schema `product` and app `decidiq` owns a different schema also slugged `product`
- WHEN the command runs with `--app filinq --slug product --apply`
- THEN only filinq's schema is deleted
- AND decidiq's schema is untouched
- @e2e exclude {occ operator command with no screen; the lookup is scoped by --app (find <app>/<slug>), asserted in PHPUnit PruneRetiredSchemasCommandGoldenTest::testDryRunMatrix and ::testApplyMatrix}

#### Scenario: A schema that still owns objects is refused
- GIVEN app `shillinq` owns schema `Account`, which owns 115 objects
- WHEN the command runs with `--app shillinq --slug Account --apply` and no `--force`
- THEN nothing is deleted
- AND the command reports the object count and the `--force` escape
- @e2e exclude {occ operator command with no screen; PHPUnit PruneRetiredSchemasCommandGoldenTest::testObjectGuardRefusesAndForceAllows and ::testDryRunMatrix (prints the object count and the --force escape)}

#### Scenario: A slug the app does not own is reported, not failed
- GIVEN app `filinq` owns no schema slugged `task`
- WHEN the command runs with `--app filinq --slug task`
- THEN it reports the slug as not found and exits successfully
- @e2e exclude {occ operator command with no screen; PHPUnit PruneRetiredSchemasCommandGoldenTest::testDryRunMatrix (SKIP ... owns no schema with that slug, exit SUCCESS)}

### Requirement: An administrator can reset one shipped part from occ and over HTTP

The reset of REQ-LCA-004 SHALL be reachable through an occ command and an admin-only API route. Each call SHALL name exactly one schema and one part (a dotted path such as `authorization.read`); there SHALL be no default that resets more than one part. Without an explicit apply, the call SHALL report the part's current value and the shipped value and SHALL write nothing. An apply SHALL write only the named part, SHALL leave every other part of the schema as it is, and SHALL record the actor, the schema, the part and both values on the audit trail after the schema write succeeded. The occ command SHALL refuse to apply without an `--actor` that is an administrator.

#### Scenario: a shipped authorization rule that the instance lacks is put back

- **GIVEN** schema `learner-profile` whose stored `authorization.read` lacks the shipped rule `{"group":"authenticated","match":{"ncUserId":"$userId"}}`, and which carries another local edit to a property
- **WHEN** an administrator resets `authorization.read` of `learner-profile`
- **THEN** the stored `authorization.read` equals the shipped value, including that rule
- **AND** the other local edit is unchanged
- **AND** the audit trail has one reset row naming the administrator, `learner-profile`, `authorization.read`, the old and the new value
- @e2e exclude {admin repair with no UI surface; covered by ShippedBaselineResetServiceTest and ResetSchemaToShippedCommandTest}

#### Scenario: the command only shows what it would change unless told to apply

- **GIVEN** the same schema
- **WHEN** `occ openregister:schema:reset-to-shipped learner-profile authorization.read` runs without `--apply`
- **THEN** it prints the current and the shipped value
- **AND** nothing is written and no audit row is added
- @e2e exclude {occ command; covered by ResetSchemaToShippedCommandTest}

#### Scenario: no part named, or no administrator named, means no reset

- **GIVEN** the same schema
- **WHEN** a reset is applied with an empty part, or the command is run with `--apply` but without an `--actor` that is an administrator
- **THEN** it is refused with a reason
- **AND** nothing is written
- @e2e exclude {occ command; asserted by phpunit:Command\ResetSchemaToShippedCommandTest::testNoPartNamedOrNoAdministratorNamedMeansNoReset}

### Requirement: An import adopts its app's own unlinked schema

When a register's own schema set holds no schema with an imported slug, the import SHALL reuse the importing app's own
schema row with that slug that no register lists (the highest version when there are several) instead of creating a
new row. It SHALL NOT reuse another app's row.

#### Scenario: A row an earlier import left unlinked

- **GIVEN** dossiq's `workDigest` 1.0.0 in no register
- **WHEN** dossiq imports `workDigest` 1.0.1 into its register
- **THEN** that row is updated and linked, and no second `workDigest` row is created
- @e2e exclude import-time row choice with no screen; asserted by phpunit:Service\Configuration\ImportHandlerPerRegisterSlugUniquenessTest::testAnAppsOwnUnlinkedSchemaIsAdoptedNotForked

#### Scenario: Another app's row

- **GIVEN** pipelinq's `workDigest` in no register
- **WHEN** dossiq imports `workDigest`
- **THEN** dossiq gets its own row
- @e2e exclude {import-time row choice with no screen; PHPUnit ImportHandlerPerRegisterSlugUniquenessTest::testAnotherAppsUnlinkedSchemaIsNotAdopted and ImportHandlerLookupFallbacksDirectTest::testAnOwnSchemaThatAnotherAppShipsOrARegisterLinksIsNotAdopted}

### Requirement: An authorization block settles whole (REQ-LCA-005)

On import, a schema's `authorization` block and each property's `authorization` block SHALL take one side for all their keys. When only the app changed the block, the app's block SHALL be written whole. When only the instance changed it, the instance's block SHALL stay whole. When both changed it, or each changed a different key, the instance's block SHALL stay whole and one conflict SHALL be reported on the block's root path.

#### Scenario: The app closes read and export; the instance had added export

- **GIVEN** the baseline is `authorization: {read: [authenticated]}`
- **AND** the instance runs `{read: [authenticated], export: [authenticated]}`
- **WHEN** an unattended upgrade ships `{read: [portaliq-medewerkers], export: [portaliq-medewerkers]}`
- **THEN** the schema keeps `{read: [authenticated], export: [authenticated]}`
- **AND** one conflict is reported, on `authorization`
- **AND** the schema is never written with `read` from the app and `export` from the instance
- @e2e exclude {unattended upgrade merge (a repair step, no user action); PHPUnit GuardedDescriptorMergeTest::testAnAuthorizationBlockIsNeverMergedKeyByKey and AuthorizationBlocksTest::testSettleRollsUpAndAppliesDecisions}

#### Scenario: Only the app changed the block

- **GIVEN** the instance runs the baseline block `{read: [authenticated], export: [authenticated]}`
- **WHEN** the app ships `{read: [staff]}`
- **THEN** the schema's block is `{read: [staff]}`
- @e2e exclude {unattended upgrade merge with no screen; PHPUnit GuardedDescriptorMergeTest::testAnUpstreamOnlyBlockChangeIsTakenWhole}

#### Scenario: A property's authorization is its own block

- **WHEN** both sides changed `properties.bsn.authorization`
- **THEN** one conflict is reported on `properties.bsn.authorization`
- **AND** the property's other keys merge as before
- @e2e exclude {unattended upgrade merge with no screen; PHPUnit GuardedDescriptorMergeTest::testAPropertyAuthorizationIsItsOwnBlock}

### Requirement: An administrator's re-import takes the shipped authorization (REQ-LCA-006)

An import an administrator asked for (the occ re-import, the register descriptors panel, an example-set install) SHALL count as the explicit decision of REQ-LCA-003 for every authorization block. The shipped block SHALL be written whole. Each block replaced over a local change SHALL be recorded on the audit trail as `configuration.conflict.decided`, with who asked.

#### Scenario: The administrator re-imports portaliq

- **GIVEN** the conflict of REQ-LCA-005's first scenario
- **WHEN** an administrator runs `occ openregister:descriptors:list --app=portaliq --import=portaliq`
- **THEN** `portalAccount` gets `{read: [portaliq-medewerkers], export: [portaliq-medewerkers]}`
- **AND** the audit trail records `configuration.conflict.decided` for `authorization` with `via: occ openregister:descriptors:list --import`
- @e2e exclude an occ import with no screen of its own; asserted by phpunit:Service\ShippedBaseline\ShippedConfigurationGuardTest::testAnAdministratorsReimportTakesTheShippedAuthorization (the shipped block replaces the local one whole under the administrator's re-import) and Service\ShippedBaseline\ShippedConfigurationGuardAuditGoldenTest::testAReplacedBlockRowCarriesVia (the `configuration.conflict.decided` row for `authorization` carries `via`; seen red with the `via` key dropped)

#### Scenario: The decision ends with the import

- **WHEN** the re-import finishes, or throws
- **THEN** a later unattended import keeps local authorization again
- @e2e exclude import-time merge state with no screen of its own; asserted by phpunit:Service\ShippedBaseline\GuardedDescriptorMergeTest::testTheDecisionEndsWithTheImport

### Requirement: An app-shipped descriptor keeps the definition it shipped (REQ-LCA-001)

When a register descriptor shipped by an app is imported, the system SHALL
store the shipped definition as a baseline beside the live one, naming the
app, the app version and the moment of the import. The baseline SHALL be
kept for registers, schemas and the configuration blocks they declare, and
SHALL be replaced only when a later version of the same app is imported and
its parts are applied.

#### Scenario: the shipped definition is kept

- **GIVEN** an app importing its register descriptor on install
- **WHEN** the schemas are read back
- **THEN** each carries a baseline naming the app and the app version it shipped with
- @e2e exclude an install-time import with no screen of its own; asserted by phpunit:Service\Configuration\ImportHandlerShippedBaselineTest::testTheShippedDefinitionIsKeptNamingTheAppAndItsVersion (the stored record is read back in ShippedBaseline\ShippedBaselineStoreRecordTest::testABaselineIsWrittenAtTheSubjectAddress)

#### Scenario: an upgrade moves the baseline only for what it applied

- **GIVEN** a schema with one locally changed property and an upgrade that changes another
- **WHEN** the upgrade applies the second property
- **THEN** the baseline records the new shipped definition for that property
- **AND** the baseline of the locally changed property still names the version it diverged from
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ShippedBaseline\GuardedDescriptorMergeTest::testTheBaselineMovesOnlyForWhatWasApplied

### Requirement: The instance reports where it differs from what was shipped (REQ-LCA-002)

The system SHALL answer, per register, schema and configuration block,
whether each part is unchanged, changed locally only, changed upstream only,
or changed on both sides. A locally changed part SHALL name the actor and
the moment of the change. The answer SHALL be readable for the whole
instance and for one app, and SHALL be reported beside the effective
configuration.

A part whose value is an empty array SHALL count as absent, in this report
and in the upgrade merge of REQ-LCA-003 alike: a schema read back without an
authorization block answers an empty one where the shipped definition has no
key, and that is not a local change.

#### Scenario: an administrator sees the local configuration in one place

- **GIVEN** an instance where two properties of one shipped schema were edited locally
- **WHEN** the divergence report is read
- **THEN** both properties are listed as changed locally, naming who changed them and when
- @e2e exclude a report payload; no screen renders the divergence report (src/ has none); asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline\ShippedDivergenceReportTest::testTwoLocallyEditedPropertiesAreListed and phpunit:OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline\ShippedDivergenceReportTest::testLocallyEditedPropertiesNameWhoAndWhen

#### Scenario: an untouched instance reports nothing

- **GIVEN** an instance where nothing shipped has been edited
- **WHEN** the divergence report is read
- **THEN** every part reports as unchanged
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ShippedBaseline\GuardedDescriptorMergeTest::testAnUntouchedInstanceReportsNothing

### Requirement: An upgrade never silently discards a local change (REQ-LCA-003)

When a new version of an app ships a changed descriptor, the import SHALL
apply the parts changed upstream only, SHALL preserve the parts changed
locally only, and SHALL report as a conflict any part changed on both sides.
A conflicting part SHALL NOT be applied without an explicit decision for
that part, and the decision SHALL be recorded with its actor. An import
running unattended SHALL complete, leaving the conflicting parts as they
are and reporting them, rather than applying them or failing the upgrade.

#### Scenario: an empty block is no local change

- **GIVEN** a shipped schema imported without an authorization block, which the instance now reads back as an empty one
- **WHEN** a new app version ships an authorization block for it
- **THEN** the shipped block is applied, and no conflict is reported
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\ShippedBaseline\GuardedDescriptorMergeTest::testAnEmptyLiveAuthorizationTakesTheShippedBlockOnUpgrade

#### Scenario: the extra field survives the release

- **GIVEN** a shipped schema to which the municipality added a property, and a new app version that changes a different property
- **WHEN** the upgrade runs
- **THEN** the added property is still present
- **AND** the upstream change is applied
- @e2e exclude covered by tests/Unit/Service/ShippedBaseline/GuardedDescriptorMergeTest.php::testTheExtraFieldSurvivesTheRelease (phpunit)

#### Scenario: a part changed on both sides waits for a person

- **GIVEN** a property whose constraints were tightened locally and which the new version also changes
- **WHEN** the upgrade runs
- **THEN** the property keeps its local definition
- **AND** it is reported as a conflict naming both definitions
- @e2e exclude covered by tests/Unit/Service/ShippedBaseline/GuardedDescriptorMergeTest.php::testAPartChangedOnBothSidesWaitsForAPerson (phpunit)

#### Scenario: an unattended upgrade still finishes

- **GIVEN** an `occ upgrade` with conflicts and nobody to answer
- **WHEN** it runs
- **THEN** it completes
- **AND** the conflicts are readable in the divergence report afterwards
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\ShippedBaseline\ShippedConfigurationGuardTest::testAnUnattendedUpgradeWithConflictsCompletes and Service\ShippedBaseline\ShippedConfigurationGuardTest::testTheReportNamesTheVersionDivergedFrom

#### Scenario: a decision is on the record

- **GIVEN** a reported conflict
- **WHEN** an administrator accepts the shipped definition for that part
- **THEN** it is applied
- **AND** an audit entry names the part, the actor and the definition that was accepted
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\ShippedBaseline\ShippedConflictServiceTest::testAcceptingTakesTheShippedDefinitionAndPutsItOnTheRecord

### Requirement: A diverged part can be reset to what was shipped (REQ-LCA-004)

A part that differs from its baseline SHALL be resettable to the shipped
definition as a deliberate act with an actor. The reset SHALL be audited and
SHALL report what it would change before it is confirmed. A reset SHALL NOT
be performed by a repair step or by any unattended path.

#### Scenario: a local change is taken back deliberately

- **GIVEN** a locally changed property
- **WHEN** an administrator resets it to the shipped baseline
- **THEN** the property matches the baseline
- **AND** the audit trail names the actor and both definitions
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\ShippedBaseline\ShippedConfigurationGuardTest::testAResetWithAnActorIsAudited

#### Scenario: a reset shows its effect first

- **GIVEN** the same property
- **WHEN** a reset is requested without confirmation
- **THEN** the change it would make is reported and nothing is written
- @e2e exclude covered by tests/Unit/Service/ShippedBaseline/ShippedConfigurationGuardTest.php::testAResetShowsItsEffectFirst (phpunit)
