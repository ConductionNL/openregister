# semantic-schema-references Specification

## Purpose

TBD - created by archiving change cross-app-semantic-references. Update Purpose after archive.

## Requirements

### Requirement: Schemas advertise the canonical types they implement

A schema SHALL be resolvable by the canonical semantic type(s) it implements.
The set of implemented type URIs MUST be `configuration.implements` when
present (authoritative — the defaults below are then NOT merged), otherwise the
union of `configuration.jsonld.type` and a schema-level `x-schema-org` marker.
The `x-schema-org` marker MAY be supplied as a **top-level** field (a sibling of
`properties`, matching the fleet's ADR-011 annotation convention) or inside
`configuration`; a top-level marker MUST be folded into
`configuration['x-schema-org']` on schema write so it survives save/import and
is visible on the live schema. A marker MAY be a single value or an array, and
each entry MAY be a compact schema.org CURIE (`schema:Organization`, expanded to
`https://schema.org/Organization`) or an absolute IRI. Only absolute-IRI entries
(after CURIE expansion) count; a non-IRI `implements` value is dropped.

#### Scenario: Implements defaults from jsonld.type

- **GIVEN** a schema with `configuration.jsonld.type = "https://schema.org/Organization"` and no `configuration.implements`
- **WHEN** its implemented types are computed
- **THEN** they are `["https://schema.org/Organization"]`
- @e2e exclude {no screen: only server-side when a schema's implemented types are computed by JsonLdContextService on schema read and resolution; no page shows or drives it; asserted by SemanticTypeResolverTest::testImplementedTypesDefaultFromJsonLdType and JsonLdBranchesGoldenTest::testImplementedTypesUnionsDefaults}

#### Scenario: Top-level x-schema-org survives save and resolves

- **GIVEN** a schema written with a top-level `"x-schema-org": "schema:Organization"` (a sibling of `properties`, not inside `configuration`) and no `configuration.implements`
- **WHEN** the schema is saved or imported and then re-read
- **THEN** the live schema carries `configuration['x-schema-org'] = "schema:Organization"` and its implemented types include `https://schema.org/Organization`
- @e2e exclude {no screen: only server-side on schema save/import, where the top-level marker is folded into the configuration and read by the resolver; no page shows or drives it; asserted by SchemaSemanticMarkerTest::testTopLevelXSchemaOrgIsFoldedIntoConfigurationOnHydrate and TopLevelAnnotationFoldTest::testTheSchemaOrgMarkerMovesUnlessTheConfigurationHasOne and SemanticTypeResolverTest::testSchemaOrgCurieExpansion}

#### Scenario: Multiple advertised capability URIs

- **GIVEN** a schema with `configuration.implements = ["https://schema.org/Organization", "https://openregister.app/ns#Vendor"]`
- **WHEN** its implemented types are computed
- **THEN** both URIs are returned, while the object's `@type` stays the single `jsonld.type`
- @e2e exclude covered by tests/Unit/Service/SemanticTypeResolverTest.php::testTwoAdvertisedUrisLeaveTheTypeSingle (phpunit)

#### Scenario: Non-IRI implements value dropped

- **WHEN** a schema is written with `configuration.implements = ["Organization", "https://schema.org/Organization"]`
- **THEN** only `https://schema.org/Organization` is advertised (the non-IRI entry is dropped)
- @e2e exclude {no screen: only server-side when a schema's implemented types are computed by JsonLdContextService on schema read and resolution; no page shows or drives it; asserted by SemanticTypeResolverTest::testImplementsDropsNonIri and JsonLdBranchesGoldenTest::testImplementedTypesExplicitListIsAuthoritative}

### Requirement: A property can reference a semantic type

The system SHALL let a schema property reference cross-app objects by canonical
semantic type. A property MAY declare `referenceSemanticType` (an absolute IRI)
and an optional `referenceSemanticApp` hint; the stored value is the referenced
object's UUID. `referenceSemanticType` MUST be validated as a well-formed IRI on
schema write, and is independent of `referenceType` (an integration id) and of
`$ref` (a concrete schema).

#### Scenario: Valid semantic reference accepted

- **WHEN** a `product` schema declares `vendor` with `referenceSemanticType = "https://schema.org/Organization"` and `format = uuid`
- **THEN** the schema is accepted and the property surfaces `referenceSemanticType` to the render layer

#### Scenario: Malformed semantic reference rejected

- **WHEN** a property declares `referenceSemanticType = "Organization"` (not an absolute IRI)
- **THEN** the schema write is rejected with a validation error
- @e2e exclude {no screen: only server-side on schema write, where the property validator refuses the declaration; no page shows or drives it; asserted by SemanticReferenceDeclarationTest::testTheSchemaWriteIsRejected and SemanticReferenceDeclarationTest::testABareTermIsRefused and PropertySemanticReferenceValidatorTest::testARelativeTypeIsRefusedQuotingTheValue}

### Requirement: Resolution is null-safe across installed schemas

The system SHALL resolve a semantic-type URI to a schema that implements it,
enumerating all registers (org/RBAC-scoped), and SHALL return `null` — never
raise — when no available schema implements the URI. Any schema adhering to the
requested URI is an acceptable provider; the resolver MUST NOT require
sophisticated selection. When more than one schema adheres, the resolver SHALL
pick deterministically (first by slug, optionally biased to the consuming
register when that hint is supplied) and MUST emit a WARN log naming the pick so
ambiguous vocabulary stays observable.

#### Scenario: No provider installed → null

- **GIVEN** no installed schema implements `https://schema.org/Organization`
- **WHEN** `resolveSchemaByImplements("https://schema.org/Organization")` is called
- **THEN** it returns `null` and no exception is raised
- @e2e exclude {no screen: only through SemanticTypeResolver and the GET /api/schemas/resolve-by-implements endpoint; no page shows or drives it; asserted by SemanticTypeResolverTest::testNoProviderResolvesToNull and SchemasControllerResolveAndRelatedCharacterisationTest::testNoProviderIsUnresolved}

#### Scenario: Single provider resolves

- **GIVEN** exactly one installed schema (shillinq `Payee`) implements `https://schema.org/Organization`
- **WHEN** the URI is resolved
- **THEN** the `Payee` schema (its register + slug) is returned
- @e2e exclude {no screen: only through SemanticTypeResolver and the GET /api/schemas/resolve-by-implements endpoint; no page shows or drives it; asserted by SemanticTypeResolverTest::testSingleProviderResolves and SchemasControllerTest::testResolveByImplementsReturnsTheProviderSchemaAndRegister}

#### Scenario: Multiple providers → deterministic pick

- **GIVEN** two installed schemas implement the same URI
- **WHEN** the URI is resolved
- **THEN** the pick is deterministic — the first candidate by slug, or the provider in the consuming schema's own register when that hint is supplied
- **AND** a WARN log records the ambiguity and the chosen provider
- @e2e exclude {no screen: only through SemanticTypeResolver and the GET /api/schemas/resolve-by-implements endpoint; no page shows or drives it; asserted by SemanticTypeResolverTest::testMultipleProvidersDeterministicTieBreakAndWarns and SemanticTypeResolverTest::testTieBreakPrefersConsumingRegister and SemanticTypeResolverGoldenTest::testResolverMatchesGolden}

### Requirement: A disabled provider app degrades to no provider

Resolution SHALL treat a schema as available only when its owning app is
installed AND enabled. The owning app id MUST be resolved from the schema's own
`application` field first (the reliable per-schema signal), then the owning
register's `application`. When that owning app names a concrete app that is not
enabled, the resolver MUST skip that schema as if it were not installed, and the
`resolve-by-implements` endpoint MUST return `{ "resolved": false }` (HTTP 200,
never 500). Schemas with no named owning app (core `openregister`, or an
undeclared owner) MUST NOT be filtered out by this check, and the check MUST
remain null-safe when the app manager is unavailable.

#### Scenario: Provider app enabled → resolves

- **GIVEN** shillinq is enabled and its `Payee` schema implements `https://schema.org/Organization`
- **WHEN** the URI is resolved
- **THEN** the `Payee` schema is returned
- @e2e exclude {no screen: only through SemanticTypeResolver and the GET /api/schemas/resolve-by-implements endpoint; no page shows or drives it; asserted by SemanticTypeResolverTest::testEnabledProviderAppResolves}

#### Scenario: Provider app disabled → resolved:false

- **GIVEN** shillinq's `Payee` schema still exists in OR but the shillinq app is disabled
- **WHEN** `GET /api/schemas/resolve-by-implements?uri=https://schema.org/Organization` is called
- **THEN** the response is `{ "resolved": false }` with HTTP 200 and no exception is raised
- @e2e exclude {no screen: only through SemanticTypeResolver and the GET /api/schemas/resolve-by-implements endpoint; no page shows or drives it; asserted by SemanticTypeResolverTest::testDisabledProviderAppDegradesToNull and SchemasControllerTest::testResolveByImplementsDegradesToUnresolvedWithHttp200}

### Requirement: Absent provider degrades to a disabled, explained form field

The generated form SHALL render a `referenceSemanticType` field as **disabled**,
with a mouse-over tooltip explaining the supporting app is not installed, when no
installed schema provides that semantic type — reusing the integration-availability
reason copy. When a provider IS resolved, the field SHALL render as a searchable
object picker over the provider schema, storing the referenced UUID. A property
without `referenceSemanticType` MUST be unaffected.

#### Scenario: Provider present → object picker

- **GIVEN** shillinq is installed and provides `https://schema.org/Organization`
- **WHEN** the `product` form renders the `vendor` field
- **THEN** it shows a searchable dropdown of `Payee` objects and stores the chosen UUID

#### Scenario: Provider absent → disabled + tooltip

- **GIVEN** shillinq is not installed
- **WHEN** the `product` form renders the `vendor` field
- **THEN** the field is disabled and a mouse-over tooltip states the supporting app (shillinq) is not installed
- **AND** the rest of the `product` form remains fully editable and saveable

#### Scenario: Backward compatibility

- **WHEN** a form renders a property that declares neither `referenceType` nor `referenceSemanticType`
- **THEN** it renders exactly as before this change (the normal auto-generated field)

### Requirement: A consuming app finds the rows of a semantic kind that carry an identifying number

A schema that implements a semantic kind MAY mark the property that holds an
identifying number with the property-level annotation
`x-openregister-identifier`, whose value is one of `bsn`, `kvk` or `phone`.
OpenRegister SHALL publish `OCA\OpenRegister\Contract\IdentifierMatchInterface`,
whose `findByIdentifier(identifier, value, kindUris)` answers,
for every available schema implementing one of `kindUris`, the rows whose
property annotated with `identifier` equals `value` exactly. Each answer
SHALL carry only the owning app, the register and schema slugs, the row's
uuid and its display name; never the number or any other field. When the
owning app claimed the register and schema with a deep link, the answer SHALL
also carry `url`, that app's own page for the row, resolved from the row's
uuid, register and schema alone; a template that asks for any other field of
the row SHALL give no `url`. The rows
SHALL be read without RBAC, so the asking app needs no read on the field,
and with organisation scoping on, so a row outside the calling account's
organisations SHALL be left out. An unknown
identifier kind, an empty value or a value longer than 64 characters SHALL
answer no match, and a provider whose read fails SHALL answer no match for
that provider only.

#### Scenario: A caller's BSN matches a requester row of another app

- **GIVEN** an available schema `brpPerson` of app `dossiq` implementing `https://openregister.app/ns#Requester`, whose property `citizenServiceNumber` carries `x-openregister-identifier: bsn`
- **AND** a row of it named "Anna de Vries" with `citizenServiceNumber` `999993653` and no organisation
- **WHEN** pipelinq calls `findByIdentifier('bsn', '999993653', ['https://openregister.app/ns#Requester'])`
- **THEN** it receives one entry with app `dossiq`, the register and schema slugs, the row's uuid and display name "Anna de Vries"
- **AND** the entry holds no BSN
- @e2e exclude {no screen: only through another app's PHP call to IdentifierMatchInterface::findByIdentifier; no page shows or drives it; asserted by IdentifierMatchServiceTest::testAMatchingRowAnswersOnlyWhereItLives}

#### Scenario: A match opens the owning app's own page

- **GIVEN** the same row, and dossiq claims `brpPerson` with the deep link `/apps/dossiq/contacts/{uuid}`
- **WHEN** pipelinq calls `findByIdentifier('bsn', '999993653', ['https://openregister.app/ns#Requester'])`
- **THEN** the entry carries `url` `/apps/dossiq/contacts/<the row's uuid>`
- **AND** an app that claimed no deep link for the schema gives an entry without `url`
- @e2e exclude {no screen: only through another app's PHP call to IdentifierMatchInterface::findByIdentifier; no page shows or drives it; asserted by IdentifierMatchServiceTest::testAMatchCarriesTheOwningAppsPage and IdentifierMatchServiceTest::testAMatchWithoutAPageCarriesNoUrl}

#### Scenario: Another tenant's row is not answered

- **GIVEN** the same row, owned by an organisation the calling account is not a member of
- **WHEN** pipelinq calls `findByIdentifier` as that account
- **THEN** it receives no entry
- @e2e exclude a contract call with no screen of its own; asserted by phpunit:Service\IdentifierMatch\IdentifierMatchServiceTest::testAnotherTenantsRowIsNotAnswered (the read keeps organisation scoping on, and a scoped read that returns nothing answers nothing)

#### Scenario: A property without the annotation is not searched

- **GIVEN** a schema implementing `ns#Requester` whose BSN property carries no `x-openregister-identifier`
- **WHEN** pipelinq calls `findByIdentifier('bsn', …)`
- **THEN** that schema's rows are not read and no entry is answered for it
- @e2e exclude {no screen: only through another app's PHP call to IdentifierMatchInterface::findByIdentifier; no page shows or drives it; asserted by IdentifierMatchServiceTest::testAPropertyWithoutTheAnnotationIsNotSearched}

### Requirement: A match on a reveal-only identifier is logged as a reveal

When the annotated property is reveal-only (`authorization.reveal: explicit`,
dossiq's BSN), OpenRegister SHALL read it as trusted server code, so the
filter is not refused, and SHALL write every such match to the audit trail
as a reveal (`property.revealed`), naming who asked, the calling app (the
optional fourth argument `callingApp` of `findByIdentifier`), the register,
the schema, the first matching row and how many rows matched; a match of
nobody is logged as matched 0. The row SHALL NOT hold the number. When the
row cannot be written, or no audit is available, the property SHALL answer
no match. (Ruben, 5 Dec 2026: yes, but logged.)

#### Scenario: A caller's BSN is matched and logged

- **GIVEN** dossiq's `brpPerson.citizenServiceNumber` carries `x-openregister-identifier: bsn` and `authorization.reveal: explicit`
- **WHEN** pipelinq calls `findByIdentifier('bsn', '999993653', ['https://openregister.app/ns#Requester'], 'pipelinq')` as user `kcc-agent`
- **THEN** it receives the matching row's entry, without the BSN
- **AND** the audit trail holds one `property.revealed` row for `kcc-agent`, register and schema of `brpPerson`, the row's uuid, with changed `{property: citizenServiceNumber, identifierMatch: bsn, callingApp: pipelinq, matched: 1}` and no BSN
- @e2e exclude {no screen: only through another app's PHP call to IdentifierMatchInterface::findByIdentifier; no page shows or drives it (the audit row is written server-side); asserted by IdentifierMatchAuditTest::testABsnMatchIsLoggedAsARevealWithoutTheNumber}

#### Scenario: A match that cannot be logged is not answered

- **GIVEN** the audit trail refuses the write
- **WHEN** pipelinq asks for the same BSN
- **THEN** it receives no entry
- @e2e exclude {no screen: only through another app's PHP call to IdentifierMatchInterface::findByIdentifier; no page shows or drives it; asserted by IdentifierMatchAuditTest::testAMatchThatCannotBeLoggedAnswersNoMatch and IdentifierMatchAuditFlushTest::testAThrowingFlushAnswersNoMatch}
