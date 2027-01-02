## MODIFIED Requirements

### Requirement: Schema.org types MUST be importable as register schemas

The system MUST import a Schema.org type, referenced by IRI (`https://schema.org/Person`) or bare name (`Person`), from the **live** Schema.org vocabulary release (`https://schema.org/version/latest/schemaorg-current-https.jsonld`, pinned in provenance to the `/version/<v>/` URL the document declares), producing a register schema where:

- each imported Schema.org property becomes a JSON Schema property with its description carried over;
- Schema.org datatypes map to JSON Schema types/formats (`Text` to `string`; `Number` to `number`; `Integer` to `integer`; `Boolean` to `boolean`; `Date` to `string`/`format: date`; `DateTime` to `string`/`format: date-time`; `Time` to `string`/`format: time`; `URL` to `string`/`format: uri`; Enumeration members to `enum`; class ranges become references in the reference plan; multi-type ranges map to the most permissive of their members);
- properties marked `supersededBy` are skipped;
- the type's **direct** properties are imported by default; properties inherited from ancestor types are included only when requested;
- the caller MAY restrict the import to an explicit property subset, and the response identifies any requested properties that do not exist on the type;
- `configuration['x-schema-org']` is set to the `schema:` CURIE of the class and `configuration.jsonld` is pre-filled with `@vocab: https://schema.org/`, the class IRI and per-property term mappings;
- an unknown type reference fails with HTTP 404 `reference_not_found` naming the reference;
- an unreachable vocabulary fails with HTTP 502 `provider_unreachable`; no bundled copy is consulted.

#### Scenario: Import schema:Person with a property subset
- GIVEN the schema.org provider is enabled and reachable
- WHEN `Person` is imported with the property subset `["givenName", "familyName", "email", "birthDate"]`
- THEN a schema is created with exactly those four properties
- AND `birthDate` has type `string` with `format: date`, and `email` carries the Schema.org description
- AND `configuration['x-schema-org']` is `schema:Person` and `configuration.jsonld` maps the schema to `https://schema.org/Person`
- AND `importSource.upstream.version` is the release number the fetched document declares
- @e2e exclude {API import surface; PHPUnit over a recorded JSON-LD fixture served by a fake fetcher, plus Newman}

#### Scenario: JSON-LD output of an imported type is Schema.org-conformant
- GIVEN a schema imported from `schema:Person`
- WHEN an object of that schema is requested with `Accept: application/ld+json`
- THEN the serialized `@type` resolves to `https://schema.org/Person`
- AND the imported properties resolve to `https://schema.org/...` terms via the pre-filled mapping
- @e2e exclude {unchanged behaviour; existing Newman collection}

#### Scenario: Ancestor properties are opt-in
- GIVEN `Person` is a subtype of `Thing`
- WHEN `Person` is imported without the include-ancestors option
- THEN `Thing`-level properties such as `name` and `description` are not included
- AND importing with include-ancestors adds them
- @e2e exclude {pure mapping; PHPUnit}

#### Scenario: Unknown type fails clearly
- WHEN a type `Persoon` (not in the Schema.org vocabulary) is imported
- THEN the request fails with HTTP 404 `reference_not_found` identifying the reference
- @e2e exclude {PHPUnit}

#### Scenario: Offline is an error, not a fallback
- GIVEN the schema.org vocabulary URL cannot be fetched
- WHEN `Person` is imported
- THEN the request fails with HTTP 502 `provider_unreachable` naming the URL
- AND no schema is created
- @e2e exclude {fake fetcher throwing; PHPUnit}

### Requirement: GGM objecttypes MUST be importable as register schemas

The system MUST import a class of the Gemeentelijk Gegevensmodel from the **live** GGM release on GitHub (`Gemeente-Delft/Gemeentelijk-Gegevensmodel`, release tag configured on the preset, `v3.0.0` at the time of writing), producing a register schema where:

- the class is found under `$defs` of a diagram's JSON Schema file at `<tag>/jsonschema/<domain>/.../<Diagram>.json`; the reference names tag, domain, diagram and class;
- the class title and description become the schema's title and description, and each property's description is carried over, Dutch text preserved verbatim;
- JSON Schema `type`, `format` (`date`), `maxLength` and `enum` are carried over unchanged, `format` subject to the allowlist rule;
- when the same class title appears in more than one diagram the property sets are unioned, and a property defined differently across diagrams is reported as a warning with the picked diagram's definition kept;
- relations, cardinality and required are recovered from the diagram's Turtle file at `<tag>/linked data/<domain-slug>/.../<diagram>.ttl`: each `mim:Relatiesoort` whose `rdfs:domain` is the class becomes a relation property (array when the upper bound is `*` or `n`) referencing the `rdfs:range` class through the reference plan, and a lower bound of 1 on a relation or `mim:Attribuutsoort` puts the name in `required`;
- when the release's SHACL shapes file holds an `sh:NodeShape` for the class, its cardinality, `sh:in`, `sh:pattern` and `sh:maxLength` are preferred over the MIM predicates, per REQ-SIE-010;
- a Turtle file that cannot be read yields the warning "relations could not be read for this diagram" and the import proceeds with attributes only;
- inheritance is recovered from the model-wide Turtle file's `rdfs:subClassOf` statements, read once per release by a streaming extractor and cached by the file's ETag or commit; every parent class becomes an entry in the reference plan (`imported` or `bound`) and the child schema carries `allOf` with the local parent slugs after the plan is decided; a property the diagram flattened into the child that the parent also declares is reported as the warning "also defined on parent <Parent>";
- the import records the release tag as `importSource.upstream.version`.

The GGM export upload path is removed; a GGM export file is not a published shape.

#### Scenario: Import a GGM class with Dutch metadata
- GIVEN the GGM provider is enabled and reachable at tag `v3.0.0`
- WHEN `v3.0.0/99 Kern/BAG/IMBAG#Nummeraanduiding` is imported
- THEN the schema's title is `Nummeraanduiding` and its description is the class description from the file
- AND `postcode` is `string` with `maxLength: 6`, `beginGeldigheid` is `string` with `format: date`, `status` carries its four enum values
- AND `importSource.upstream.version` is `v3.0.0`
- @e2e exclude {recorded IMBAG.json and imbag.ttl fixtures through a fake fetcher; PHPUnit}

#### Scenario: Relations and required come from the Turtle file
- GIVEN the same class, whose Turtle file declares `nummeraanduiding/ligt-in-buurt` with `rdfs:range` `buurt` and `mim:kardinaliteit` `1..1`
- WHEN the import is previewed
- THEN the preview has a relation property `ligtInBuurt` with title `Ligt in` referencing `Buurt`
- AND `ligtInBuurt` is in `required`
- AND the reference plan lists `Buurt` with suggestion `imported`, or `bound` when a local schema already imported `Buurt`
- @e2e exclude {PHPUnit over the fixtures}

#### Scenario: A class drawn in two diagrams imports once
- GIVEN class `Gemeente` is defined in diagrams `IMBAG` and `RSGBPlus` with the same properties
- WHEN the GGM provider is browsed for `gemeente`
- THEN one result row `Gemeente` lists both diagrams
- AND importing it from `IMBAG` records `IMBAG` in the reference and unions the properties
- @e2e exclude {PHPUnit}

#### Scenario: A missing Turtle file does not block the import
- GIVEN the diagram's `.ttl` answers 404
- WHEN the class is imported
- THEN the schema is created with its attributes
- AND the result carries the warning "relations could not be read for this diagram"
- @e2e exclude {PHPUnit}

#### Scenario: A parent class becomes an allOf through the reference plan
- GIVEN the model-wide Turtle states `Verblijfsobject rdfs:subClassOf AdresseerbaarObject`
- WHEN `v3.0.0/99 Kern/BAG/IMBAG#Verblijfsobject` is previewed
- THEN the reference list holds `AdresseerbaarObject` as a parent, suggested `imported`
- AND importing with the plan creates `ggm-adresseerbaar-object` and `ggm-verblijfsobject`, the latter with `allOf: ["ggm-adresseerbaar-object"]`
- AND a property both declare is reported as "also defined on parent AdresseerbaarObject"
- @e2e exclude {PHPUnit over a recorded excerpt of the model-wide Turtle}

#### Scenario: A remote allOf parent is offered as a reference
- GIVEN a JSON Schema whose `allOf` member is a remote `$ref` on an allowed host
- WHEN it is previewed
- THEN the parent is fetched like any other reference and its properties show in the preview
- AND the reference list holds the parent with `kind: allOf`, suggested `imported`
- AND importing with `imported` creates the parent as its own schema, the child sets `allOf` to its slug and no longer repeats the inherited properties
- AND importing with `inline` keeps the merged properties and sets no `allOf`
- @e2e exclude {PHPUnit over the fake reference source}

#### Scenario: The hierarchy index is built once per release
- GIVEN the model-wide Turtle was indexed for commit `abc123`
- WHEN a second class of the same release is previewed
- THEN no request for the model-wide file is made beyond a conditional one that answers 304
- AND the index from the cache is used
- @e2e exclude {PHPUnit with a fake fetcher counting requests}

### Requirement: Importable types MUST be discoverable

The system MUST expose, per enabled provider, a browse endpoint `GET /api/schema-providers/{id}/browse` taking `q` (search), `path` (tree node) and `page`, returning candidates with identifier, label, description, path, property count where cheap, parent type (schema.org) and, for Objecttypen, the available versions. The response MUST carry the provider's current upstream version. Browse MAY be served from the HTTP cache (TTL from `max-age`, capped at one hour, default five minutes); an unreachable provider MUST fail with `provider_unreachable` rather than serve a stale listing. Administrators MUST see each provider's upstream version and last probe result in the admin settings. The routes `GET /api/schema-import/{dialect}/types` and `/snapshot` remain for one release as aliases onto the preset provider of that dialect.

#### Scenario: Search Schema.org types
- WHEN the schema.org provider is browsed with `q=person`
- THEN the results include `Person` with its IRI, description and parent type `Thing`
- AND the response carries the upstream release number
- @e2e exclude {PHPUnit with fixture}

#### Scenario: Browse the GGM tree
- WHEN the GGM provider is browsed with `path=` (root)
- THEN the twelve domain folders are returned as tree nodes
- AND browsing `path=99 Kern/BAG` returns the diagrams `IMBAG` and `ONDERZOEK`
- AND browsing `path=99 Kern/BAG/IMBAG` returns its eleven classes with property counts
- @e2e exclude {trees API fixture; PHPUnit}

#### Scenario: A stale listing is never served as live
- GIVEN a provider listing was cached ten minutes ago
- AND the provider is now unreachable
- WHEN it is browsed
- THEN the response is HTTP 502 `provider_unreachable`
- AND the cached listing is not returned
- @e2e exclude {PHPUnit}

### Requirement: Imported schemas MUST record provenance and support guarded update-from-source

Every provider-imported schema MUST record in `configuration.importSource`: `dialect`, `provider`, `reference`, `upstream` (`url`, `iri` when it differs, `version`, `etag` or `commit` when available, `fetchedAt`), `license` (`spdx`, `name`, `url`, `attribution`), `importedAt`, `importedBy`, `include` (the property names chosen), `references` (the decided reference plan) and `baseline` (the mapped definitions as imported). `Schema::source` MUST be set to `upstream.url`. Provenance MUST be visible via the schemas API and never contain a credential.

Checking for updates (`GET /api/schemas/{id}/source-update`) MUST fetch fresh (revalidating any cached copy), map, three-way merge against `baseline`, classify the merged result with the schema update classifier and return the diff with `classification` and the breaking rows; it writes only `importSource.lastCheck`. Applying (`POST /api/schemas/{id}/reimport`) MUST:

- preserve locally added properties untouched;
- keep a property the user excluded at import excluded, unless the request adds it;
- report, not overwrite, properties modified locally that the source also changes (conflicts need per-property confirmation);
- refuse a breaking merge without `acknowledgeBreaking`, with the same 409 shape as a schema update;
- flow through the standard schema update path, so version bump, changelog, audit and the breaking gate apply;
- refresh `baseline`, `upstream`, `importedAt` and `lastCheck`.

A schema whose `reference` is no longer found upstream MUST answer `reference_not_found` on check, and MUST be relinkable to another reference of the same provider without losing local properties.

#### Scenario: Provenance recorded on import
- GIVEN a schema imported from the DON provider's `api` schema
- WHEN the schema is read via the API
- THEN `configuration.importSource` exposes dialect `json-schema`, provider `don`, `upstream.url` `https://static.developer.overheid.nl/schemas/don/api`, `upstream.iri` `https://schemas.developer.overheid.nl/schemas/don/api`, a commit, `license.spdx` `EUPL-1.2`, `importedAt` and `importedBy`
- AND the schema's `source` equals `upstream.url`
- AND no key of the block holds a credential
- @e2e exclude {Newman and PHPUnit}

#### Scenario: Update-from-source previews the diff
- GIVEN an imported schema and a newer upstream document that adds a property
- WHEN the check endpoint is called
- THEN the diff lists the added property and `upstream.changed` is true
- AND nothing but `importSource.lastCheck` is written
- @e2e exclude {PHPUnit}

#### Scenario: Local additions survive re-import
- GIVEN an imported schema to which a local property `internalNote` was added
- WHEN the update is applied
- THEN `internalNote` is preserved unchanged
- @e2e exclude {PHPUnit}

#### Scenario: Locally modified property conflicts are reported
- GIVEN an imported property whose constraints were locally tightened
- AND the new source also changes that property
- WHEN the update is checked
- THEN the property is flagged as a conflict requiring explicit per-property confirmation
- AND it is not overwritten without that confirmation
- @e2e exclude {PHPUnit}

#### Scenario: Each conflict is taken from the source or kept local
- GIVEN an update with two conflicting properties `name` and `code`
- WHEN the update is applied with `resolvedConflicts: ["name"]` and `keptConflicts: ["code"]`
- THEN `name` takes the source definition and `code` keeps its local definition
- AND the update is written through the standard update path (version bump, changelog, breaking-change gate)
- AND a name in either list that is no conflict of this update is refused with 422 `unknown_conflict` and nothing is written
- AND a name in both lists is refused with 422 `conflicting_decision` naming it, and nothing is written
- @e2e exclude {PHPUnit}

#### Scenario: An upstream format addition is a breaking update
- GIVEN an imported property `postcode` of type `string` without `format`
- AND the new upstream adds `format: regex`
- WHEN the update is checked
- THEN `classification` is `breaking` and `postcode` is listed under `breaking`
- AND applying without `acknowledgeBreaking` fails with HTTP 409 `breaking_change`
- AND applying with `acknowledgeBreaking: true` succeeds and bumps the version
- @e2e exclude {PHPUnit with the real classifier}

#### Scenario: An excluded property stays excluded on update
- GIVEN a schema imported with `include` leaving out `geometrie`
- AND upstream changes `geometrie`
- WHEN the update is applied without adding `geometrie`
- THEN the schema still has no `geometrie`
- AND the diff reported it under `excluded`
- @e2e exclude {PHPUnit}

#### Scenario: A reference that vanished upstream can be relinked
- GIVEN a schema migrated from the GGM 2.2.0 snapshot with reference `INGESCHREVEN_PERSOON`
- WHEN the check endpoint is called
- THEN it answers HTTP 404 `reference_not_found` with the hint to relink
- AND relinking it to `v3.0.0/99 Kern/RSGBPlus/...#Ingeschrevenpersoon` rebuilds `baseline` and `reference` while every current property stays
- @e2e exclude {PHPUnit}

## ADDED Requirements

### Requirement: Schema providers are configured by administrators and offered as presets plus custom entries (REQ-SIE-001)

OpenRegister SHALL keep a list of schema providers. Three presets SHALL exist and be declared in code: `don` (kind `json-schema-tree`, dialect `json-schema`), `ggm` (kind `ggm-release`, dialect `ggm`) and `schemaorg` (kind `rdf-vocabulary`, dialect `schema.org`); an administrator can turn a preset on or off and store its credential, nothing else. An administrator SHALL be able to add, edit, test and remove custom providers of kind `json-schema-url`, `json-schema-tree`, `openapi-document`, `objecttypen-api` and `rdf-vocabulary` (a Turtle or JSON-LD document at a URL or in a GitHub tree, with optional `shapesUrl`, `preferShapes` and `labelLanguages`), each with a title, kind-specific configuration, a licence (SPDX id, name, URL, attribution), a `slugPrefix` (presets `ggm-`, `don-`, `schemaorg-`; custom default empty), an optional credential and an optional list of extra allowed hosts. Providers SHALL be stored in app config, credentials in separate sensitive keys. Provider configuration lives in the admin settings only; no personal settings page SHALL be added. The API SHALL never return a credential, only whether one is stored. Configuration exports SHALL not include credentials.

#### Scenario: Presets are listed with their state
- GIVEN a fresh installation
- WHEN an administrator reads `GET /api/schema-providers`
- THEN `don`, `ggm` and `schemaorg` are listed, each with `preset`, `kind`, `dialect`, `license`, `enabled` and `hasSecret: false`
- @e2e exclude {asserted by tests/Unit/Service/SchemaImport/Provider/SchemaProviderStoreTest.php::testPresetsAreListedWithTheirState; no Newman collection calls this endpoint yet}

#### Scenario: A custom Objecttypen provider is added and probed
- GIVEN an administrator posts a provider of kind `objecttypen-api` with `baseUrl` and a token
- WHEN they call `POST /api/schema-providers/{id}/probe`
- THEN the probe reports reachable, the API version and the number of objecttypes
- AND reading the provider back shows `hasSecret: true` and no token
- @e2e exclude {fake HTTP; asserted by tests/Unit/Controller/SchemaProvidersControllerTest.php::testProbeAnswersTheProbeResult and tests/Unit/Service/SchemaImport/Provider/SchemaProviderStoreTest.php::testCustomProviderRoundTripNeverListsTheSecret}

#### Scenario: A preset cannot be deleted or re-pointed
- WHEN an administrator sends `DELETE /api/schema-providers/don` or a `PUT` that changes `config.fetchBase`
- THEN the request fails with HTTP 422 naming the field, and the preset is unchanged
- @e2e exclude {PHPUnit}

#### Scenario: A non-administrator sees only enabled providers
- GIVEN `ggm` is disabled
- WHEN a user with schema-create rights reads `GET /api/schema-providers`
- THEN `ggm` is absent and `don` and `schemaorg` are present without secrets
- AND `POST /api/schema-providers` by that user is refused
- @e2e exclude {PHPUnit}

### Requirement: Every outbound fetch for schema import goes through one guarded fetcher (REQ-SIE-002)

All HTTP requests made while browsing, probing, importing or updating from a provider SHALL go through `SchemaDocumentFetcher`. It SHALL call `SafeFetchUrl::assert` on the requested URL and on every redirect target, follow at most three redirects, apply a connect timeout, a total timeout and a body cap, send a provider's credential only to the host its configuration names, and revalidate cached documents with `If-None-Match` when freshness is requested. A cache hit SHALL never stand in for an unreachable provider.

#### Scenario: A redirect to a private address is refused
- GIVEN a custom provider URL that answers 302 to `http://169.254.169.254/`
- WHEN it is probed
- THEN the fetch fails with HTTP 400 `unsafe_url` naming the redirect target
- AND no request is made to the private address
- @e2e exclude {PHPUnit with a fake transport}

#### Scenario: A credential is not sent to another host
- GIVEN a provider for `https://objecttypen.example.nl` with a token
- AND a document from it carries a `$ref` to `https://other.example.org/x`
- WHEN the reference is resolved
- THEN the request to `other.example.org` carries no `Authorization` header
- @e2e exclude {PHPUnit}

#### Scenario: Import revalidates a cached document
- GIVEN a document cached two minutes ago with an ETag
- WHEN an import of it runs
- THEN the fetch sends `If-None-Match` and a `304` answer is accepted as live
- @e2e exclude {PHPUnit}

#### Scenario: A name lookup that fails once is retried
- GIVEN a host whose first name lookup returns no address and whose second returns a public address
- WHEN the guard resolves it
- THEN it asks again, at most twice and with a short wait, and allows the public address
- @e2e exclude {a flaky resolver cannot be produced from the browser; asserted by tests/Unit/Service/Security/OutboundAddressGuardTest.php::testALookupThatFailsOnceIsRetriedAndAllowed and testALookupThatKeepsFailingStopsAfterTwoRetries}

#### Scenario: A host that cannot be looked up is not called unsafe
- GIVEN a host that still has no address after the retries
- WHEN a fetch is attempted
- THEN it fails with HTTP 502 `host_unresolved` and a message that the address could not be looked up and to try again
- AND a host that resolves to a private, loopback or reserved address still fails with HTTP 400 `unsafe_url`
- @e2e exclude {needs a resolver that fails on demand; asserted by tests/Unit/Service/SchemaImport/Fetch/FetchUrlGuardTest.php and tests/Unit/Service/Security/OutboundAddressGuardTest.php::testAPrivateAnswerIsNotRetried}

#### Scenario: A new pick clears the old fetch error
- GIVEN the import wizard shows a fetch error for a picked item
- WHEN another item is picked, or "Next" is pressed again
- THEN the old error banner is gone before anything new is fetched
- @e2e exclude {asserted by src/modals/schema/ImportSchemaWizard.dom.spec.js "clears a preview error when another item is picked"}

### Requirement: `$ref` is resolved at import through a confirmed reference plan (REQ-SIE-003)

The importer SHALL resolve `$ref` values before mapping: relative references against the document's `$id` (or its fetch URL), with the provider's `idRewrite` applied; `#/$defs/*`, `#/definitions/*` and `#/components/schemas/*` within the document; other references by fetching. A referenced non-object definition SHALL be inlined. Each referenced object SHALL appear in the preview's reference list with a suggestion: `bound` when a local schema already has that upstream URL as `importSource.upstream.url` or `source`, otherwise `imported`. The import SHALL refuse with HTTP 409 `reference_plan_required` while any reference is undecided. The plan options are `imported` (the referenced schema is imported in the same batch, recursively, depth at most five, a URL imported at most once per batch, a cycle closed by binding to the schema already in the batch), `bound` (an existing local schema by slug) and `inline`. Imported and bound references become OpenRegister relation properties. A reference whose URL fails the fetch guard or lies outside the allowed hosts SHALL be reported as `ref_unresolvable` and kept as a string property with `x-source-ref`.

#### Scenario: DON relative references are rewritten and offered for import
- GIVEN the DON `api` schema with `{"$ref": "organisation"}` and `{"$ref": "apilifecycle"}` and `$id` on `schemas.developer.overheid.nl`
- WHEN it is previewed
- THEN the reference list holds `organisation` resolved to `https://static.developer.overheid.nl/schemas/don/organisation` and `lifecycle` resolved to `.../don/apilifecycle`, both suggested `imported`
- @e2e exclude {PHPUnit with recorded DON documents}

#### Scenario: A reference to an already imported schema is bound
- GIVEN a local schema whose `importSource.upstream.url` is `.../don/organisation`
- WHEN the `api` schema is previewed
- THEN `organisation` is suggested `bound` to that schema's slug
- AND after import the property `organisation` is a relation property with `$ref` to that slug and `objectConfiguration.handling` `related-object`
- @e2e exclude {PHPUnit}

#### Scenario: A cycle imports each schema once
- GIVEN document A refers to B and B refers to A
- WHEN A is imported with both set to `imported`
- THEN exactly two schemas are created
- AND A's property refers to B's slug and B's property refers to A's slug
- @e2e exclude {PHPUnit}

#### Scenario: An undecided reference blocks the import
- WHEN the `api` schema is imported without a `referencePlan`
- THEN the request fails with HTTP 409 `reference_plan_required` listing the undecided references
- AND no schema is created
- @e2e exclude {PHPUnit}

#### Scenario: A file the static site does not serve yet is read from the repository
- GIVEN a tree provider whose listing names a file at a commit and the static site answers 404 for it
- WHEN the schema is previewed
- THEN the document is read from the repository at the listed commit
- AND the preview carries a note that it was served from the repository and is not yet published on the static site
- AND a file missing in both places still answers the not-found error
- @e2e exclude {asserted by tests/Unit/Service/SchemaImport/JsonSchema/JsonSchemaImporterTest.php::testAFileTheSiteLacksIsReadFromTheRepositoryAtTheListedCommit and testAFileMissingEverywhereStillSurfacesTheNotFoundError}

### Requirement: Mapping to OpenRegister respects the platform's limits and reports every drop (REQ-SIE-004)

The mapper SHALL never emit a `type` array; a nullable union takes its first non-null member, `nullable: true` is dropped, and a warning is recorded. A `format` not in `PropertyValidatorHandler::STRING_FORMATS` SHALL be moved to `x-source-format` with a warning. The mapper SHALL write no presentation hint. The schema.org marker SHALL be `configuration['x-schema-org']`. `required` SHALL be set only from the source's own required, cardinality or required list. Every import response SHALL report `requested`, `created`, `updated`, `skipped` and `dropped`, each drop with a reference, a reason and, where known, a path. Title and slug are proposed from the source, the slug prefixed with the provider's `slugPrefix` and editable in the wizard before import; referenced schemas imported in the same batch take the same prefix. A slug collision in the target register blocks the import until the slug is changed or the existing schema is chosen for update.

#### Scenario: An imported property keeps its examples
- GIVEN a JSON Schema property with `examples: ["Basisregistratie Adressen", "Haal Centraal BRP"]`
- WHEN the schema is previewed
- THEN the property carries the same `examples`
- AND a property without `examples` gets none
- @e2e exclude {asserted by tests/Unit/Service/SchemaImport/JsonSchema/JsonSchemaImporterTest.php::testAnImportedPropertyKeepsItsExamples}

#### Scenario: A nested object's required list is kept
- GIVEN `don/Api` whose property `contact` lists `email`, `name` and `url` as required
- WHEN the schema is previewed and imported
- THEN `contact.email`, `contact.name` and `contact.url` are required in the preview and in the stored schema
- AND the same holds for the items of an array property and for `Repository.publiccode`
- @e2e exclude {asserted by tests/Unit/Service/SchemaImport/JsonSchema/JsonSchemaImporterTest.php::testALiveDocumentsNestedRequiredListSurvivesTheGuard and tests/Unit/Service/SchemaImport/OpenRegisterMapperTest.php::testANestedRequiredFlagSurvivesAndAFlagThatIsNotTrueDoesNot}

#### Scenario: Every keyword the mapping does not keep is listed in the drop report
- GIVEN a published DON schema with keywords the mapping has no place for
- WHEN it is previewed
- THEN each such keyword is listed in the warnings with the code `keyword_dropped` and its path
- AND no keyword is missing from both the mapped property and the drop report
- @e2e exclude {asserted by tests/Unit/Service/SchemaImport/JsonSchema/JsonSchemaImporterTest.php::testEveryDroppedKeywordIsListedWithItsPath and testAPublishedSchemaLosesNothingSilently over the live DON fixtures}

#### Scenario: A nullable union does not drop the schema
- GIVEN an OpenAPI component with `type: ["string", "null"]` on one property
- WHEN it is imported
- THEN the schema is created with that property as `type: string`
- AND the result carries the warning "nullable expressed by omitting the value" on that path
- @e2e exclude {PHPUnit}

#### Scenario: An unknown format is kept as a source note
- GIVEN a JSON Schema property with `format: nc-group`
- WHEN it is imported
- THEN the property has no `format` and carries `x-source-format: nc-group`
- AND the schema is accepted by the property validator
- @e2e exclude {PHPUnit calling the real `PropertyValidatorHandler`}

#### Scenario: The preset prefix is proposed and can be changed
- WHEN `Nummeraanduiding` from the GGM preset is previewed
- THEN the proposed slug is `ggm-nummeraanduiding`
- AND importing with `slug: "nummeraanduiding"` creates the schema under that slug
- AND a referenced `Buurt` imported in the same batch is `ggm-buurt`
- @e2e exclude {PHPUnit}

#### Scenario: A batch reports what it dropped
- GIVEN a batch of three references of which one maps to a schema the validator refuses
- WHEN the batch is imported
- THEN `created` has two entries, `dropped` has one with the validator's path and message
- AND the HTTP status is 207
- @e2e exclude {PHPUnit}

### Requirement: Objecttypen API instances are schema providers (REQ-SIE-005)

A provider of kind `objecttypen-api` SHALL browse `GET {baseUrl}/api/v2/objecttypes` and `GET .../objecttypes/{uuid}/versions`, offer each version (latest published by default), import the chosen version's `jsonSchema` through the JSON Schema mapper, use the objecttype's `name` and `description` as title and description, and record the version URL and integer as upstream. The token SHALL be sent as `Authorization: Token <token>` to the configured base host only. A `next` link is followed only when it has the same scheme, host and port as the base URL. `upstream.version` is the version integer written as a string (`"2"`). A reference pinned as `<uuid>@<n>` imports that version whatever its status, a draft included; without a pin only the latest published version is imported.

#### Scenario: Import an objecttype version
- GIVEN a provider with two objecttypes, `Boom` having versions 1 and 2 (2 published)
- WHEN the provider is browsed and `Boom` is imported without a version
- THEN version 2's `jsonSchema` is mapped, the title is `Boom`
- AND `importSource.upstream.version` is `2` and `upstream.url` is the version URL
- @e2e exclude {fake HTTP; PHPUnit}

#### Scenario: Update follows a new version
- GIVEN the imported `Boom` at version 2 and a new published version 3 upstream
- WHEN the check endpoint is called
- THEN `upstream.changed` is true, the diff lists version 3's changes
- @e2e exclude {PHPUnit}

### Requirement: OpenAPI documents and single JSON Schema URLs are schema providers (REQ-SIE-006)

A provider of kind `openapi-document` SHALL browse `components.schemas` and import one component with `#/components/schemas/*` references handled as local references. A provider of kind `json-schema-url` SHALL offer the document and its `$defs` members. A provider of kind `json-schema-tree` SHALL list `*.json` and `*.schema.json` files under the configured repository path through the GitHub trees API, using the admin GitHub token when stored.

#### Scenario: Import a component from an OpenAPI document
- GIVEN an OpenAPI 3.0 document with components `Pet` and `Category`, `Pet.category` referring to `#/components/schemas/Category`
- WHEN `Pet` is previewed
- THEN the reference list holds `Category` suggested `imported`
- AND `Pet.status` with `nullable: true` is a plain `string`
- @e2e exclude {PHPUnit}

#### Scenario: A GitHub rate limit is reported as such
- GIVEN the trees API answers 403 with `X-RateLimit-Remaining: 0`
- WHEN a tree provider is browsed
- THEN the response is HTTP 502 `provider_unreachable` with the message naming the GitHub limit and the API tokens setting
- @e2e exclude {PHPUnit}

### Requirement: Licence and attribution are stored with every imported schema (REQ-SIE-007)

Every import SHALL copy the provider's `license` into `importSource.license`. The wizard SHALL show the licence sentence before import and the Source panel after. Presets: DON and GGM `EUPL-1.2`; schema.org `CC-BY-SA-3.0` with the attribution "Schema.org, https://schema.org, CC BY-SA 3.0".

#### Scenario: schema.org attribution is recorded
- WHEN `Person` is imported from the schema.org provider
- THEN `importSource.license.spdx` is `CC-BY-SA-3.0` and `license.attribution` names schema.org
- @e2e exclude {PHPUnit}

### Requirement: The import wizard, Source panel and admin section are the UI of this capability (REQ-SIE-008)

The schemas index SHALL offer "Import from provider" beside "Add schema", and a register's schemas panel the same with the register preselected. The wizard (`ImportSchemaWizard.vue`) SHALL have the steps provider, find, preview, target, result; the preview SHALL show per-property include toggles, warnings and the reference plan; the target step SHALL show register, slug with collision check, title and the licence sentence; the result step SHALL show the count-in, count-out table. The schema page SHALL show a Source panel for a schema with `importSource` with provider, upstream version, licence, imported at and by, last check and the actions "Check for updates", "Update from source" and, after `reference_not_found`, "Relink". `UpdateSchemaFromSource.vue` SHALL show the classified diff with per-conflict decisions and the breaking acknowledgement. The admin settings Integrations tab SHALL hold the section "Schema providers" with the list, toggles, add, edit, test and remove. Every `NcSelect` SHALL carry `inputLabel`; modals live in their own files under `src/modals/`; colours come from NL Design tokens.

#### Scenario: Import a DON schema through the wizard
- GIVEN a user with create rights on register "Developer Overheid" opens the schemas index
- WHEN they click "Import from provider", choose DON, pick `api`, uncheck `oasUrl`, set the two references to "Import too", pick the register and confirm
- THEN three schemas are created, the result table shows 3 requested, 3 created, 0 dropped
- AND the `api` schema has no `oasUrl` property and its Source panel names DON, EUPL-1.2 and the commit
- @e2e tests/e2e/schema-import/import-wizard-don.spec.ts

#### Scenario: Update from source through the dialog
- GIVEN an imported schema whose upstream added `beschrijving` and tightened `postcode`
- WHEN the user clicks "Check for updates" and then "Update from source"
- THEN the dialog lists `beschrijving` as added and `postcode` as breaking
- AND the apply button reads "Apply breaking update" and is enabled only after the acknowledgement checkbox
- AND after applying, the schema version is bumped and the changelog names both properties
- @e2e tests/e2e/schema-import/update-from-source.spec.ts

#### Scenario: A folder reference is refused with a clear message
- GIVEN a tree provider and a reference that is a folder in its listing (no `.json` file)
- WHEN preview or import is called
- THEN the answer is 400 `not_a_schema` with the message "This is a folder. Pick a schema inside it."
- AND no outbound fetch is made
- @e2e exclude {asserted by tests/Unit/Service/SchemaImport/JsonSchema/JsonSchemaImporterTest.php::testAFolderReferenceIsRefusedBeforeAnythingIsFetched}

#### Scenario: A folder of a tree provider opens in the wizard
- GIVEN a tree provider whose listing holds a folder and the user is on the find step
- WHEN the user picks the folder
- THEN the wizard lists the folder's content instead of choosing the folder as the schema
- AND the folder is marked as a folder and no preview is requested for it
- @e2e exclude {asserted by src/modals/schema/ImportSchemaWizard.dom.spec.js "opens a folder of a tree provider instead of choosing it as the schema"}

#### Scenario: An administrator adds and tests a provider
- GIVEN an administrator on Settings, Integrations, Schema providers
- WHEN they add a provider of kind "Objecttypen API" with a base URL and a token and click "Test connection"
- THEN the row shows the probe result and "Credential stored"
- AND the token field is empty on reopening and offers "Replace"
- @e2e tests/e2e/schema-import/admin-schema-providers.spec.ts

### Requirement: Turtle and JSON-LD documents are importable, with SHACL preferred when shapes are present (REQ-SIE-010)

The `rdf` dialect importer SHALL parse Turtle and JSON-LD with `sweetrdf/easyrdf` and serve providers of kind `rdf-vocabulary` (URL or GitHub tree), the schema.org preset, the `rdf-upload` path (a document pasted or uploaded in the wizard, 8 MiB cap) and the GGM importer's Turtle needs. Mapping: when the graph (or the provider's `shapesUrl` graph) holds an `sh:NodeShape` targeting the class and `preferShapes` is on, each `sh:property` becomes a property named by `sh:path`, typed by `sh:datatype` through the XSD table, a relation when `sh:class` or `sh:node` is set, `required` when `sh:minCount` is at least 1, an array unless `sh:maxCount` is 1, `enum` from `sh:in`, `pattern` from `sh:pattern`, `maxLength` and `minLength` from the SHACL constraints. Otherwise `rdfs:Class` and `owl:Class` subjects are classes, and `rdf:Property`, `owl:DatatypeProperty` and `owl:ObjectProperty` with `rdfs:domain` or `schema:domainIncludes` on the class are properties, XSD ranges mapped through the table and class ranges to relations. In both paths `rdfs:subClassOf` parents become `allOf` entries to local schemas through the reference plan. Labels and comments are taken in the provider's `labelLanguages` order (default `nl`, `en`, any). `configuration['x-rdf-class']` records the class IRI. An unparseable document SHALL fail with HTTP 422 `rdf_parse_failed` carrying line, column and the parser message. Every guard rail of REQ-SIE-004 applies.

#### Scenario: Import a class from a Turtle URL
- GIVEN a custom `rdf-vocabulary` provider pointing at a Turtle file declaring `ex:Boom a owl:Class; rdfs:label "Boom"@nl, "Tree"@en` with properties `ex:soort` (`rdfs:range xsd:string`) and `ex:staatIn` (`rdfs:range ex:Perceel`)
- WHEN `ex:Boom` is imported
- THEN a schema titled `Boom` is created with `soort` as `string`
- AND `staatIn` appears in the reference plan as a relation to `Perceel`
- AND `configuration['x-rdf-class']` is `ex:Boom`'s full IRI
- @e2e exclude {PHPUnit over a Turtle fixture}

#### Scenario: SHACL cardinality becomes required and array
- GIVEN the same graph plus `ex:BoomShape a sh:NodeShape; sh:targetClass ex:Boom` with `sh:property [sh:path ex:soort; sh:minCount 1; sh:maxCount 1; sh:maxLength 80]` and `[sh:path ex:staatIn; sh:class ex:Perceel; sh:minCount 0]` and `[sh:path ex:status; sh:in ("levend" "dood")]`
- WHEN `ex:Boom` is previewed
- THEN `soort` is in `required` with `maxLength: 80` and is single-valued
- AND `staatIn` is an array relation and not required
- AND `status` has `enum: ["levend", "dood"]`
- @e2e exclude {PHPUnit}

#### Scenario: A parent class in Turtle becomes allOf
- GIVEN `ex:Loofboom rdfs:subClassOf ex:Boom`
- WHEN `ex:Loofboom` is imported with the parent set to `imported`
- THEN two schemas are created and `Loofboom` carries `allOf` with `Boom`'s local slug
- @e2e exclude {PHPUnit}

#### Scenario: An uploaded Turtle file is imported
- GIVEN a user pastes a Turtle document into the wizard's "Own file" step
- WHEN they pick a class and import it into a register they may create schemas in
- THEN the schema is created with `importSource.provider` `upload`, `upstream.sha256` and `upstream.fileName`, and no URL
- @e2e tests/e2e/schema-import/import-wizard-upload.spec.ts

#### Scenario: Unparseable Turtle is refused with a position
- GIVEN a pasted document with a missing `.` on line 42
- WHEN it is previewed
- THEN the response is HTTP 422 `rdf_parse_failed` with `detail.line` 42 and the parser message
- AND the wizard shows "Line 42: ..." under the text field
- @e2e exclude {PHPUnit for the response; the wizard rendering is a Vitest case}

#### Scenario: Labels follow the language order
- GIVEN a class with `rdfs:label "Tree"@en` and `"Boom"@nl` and a provider with `labelLanguages: ["nl", "en"]`
- WHEN it is previewed
- THEN the title is `Boom`
- AND with `labelLanguages: ["en"]` the title is `Tree`
- @e2e exclude {PHPUnit}

### Requirement: A nightly job marks imported schemas whose source changed (REQ-SIE-011)

A timed background job SHALL run once a day, on by default and switchable off by an administrator (`schema_import_nightly_check`), and for every schema with `importSource` check whether the upstream changed, writing only `importSource.lastCheck` (`at`, `upstreamVersion`, `updateAvailable`, `skipped` or `error`). It SHALL never apply an update. It SHALL fetch each upstream document at most once per run, use conditional requests (`If-None-Match`, `If-Modified-Since`), short-circuit tree providers on an unchanged commit SHA, stay within a per-provider request budget per run (default 30) and carry the remainder to the next run, and stop retrying a provider that answered unreachable or rate-limited within the run. The schemas list and the Source panel SHALL show "Update available" from `lastCheck`; the admin section SHALL show per provider the last run and the number of marked schemas.

#### Scenario: An unchanged tree costs one request
- GIVEN eight schemas imported from the DON provider at commit `9b2c4e1`
- AND the repository is still at `9b2c4e1`
- WHEN the job runs
- THEN exactly one request is made to the provider
- AND every schema's `lastCheck.at` is updated and `updateAvailable` stays false
- @e2e exclude {PHPUnit with a counting fake fetcher}

#### Scenario: A changed document marks the schema
- GIVEN a schema imported from a single-URL provider whose document now has a new ETag and a changed property
- WHEN the job runs
- THEN `lastCheck.updateAvailable` is true and the schemas list shows "Update available"
- AND the schema's properties and version are unchanged
- @e2e exclude {PHPUnit}

#### Scenario: The budget carries over
- GIVEN forty schemas from forty distinct single-URL documents of one provider and a budget of 30
- WHEN the job runs
- THEN thirty are checked, ten carry `lastCheck.skipped: "budget"`
- AND the next run checks those ten first
- @e2e exclude {PHPUnit}

#### Scenario: Switched off by the administrator
- GIVEN `schema_import_nightly_check` is false
- WHEN the job's interval elapses
- THEN it makes no request and writes nothing
- @e2e exclude {PHPUnit}

### Requirement: Bundled snapshots are retired and existing provenance is migrated (REQ-SIE-009)

The bundled Schema.org and GGM snapshots SHALL no longer be registered as importers; their files move to test fixtures. A repair step SHALL rewrite every `importSource` carrying `snapshotVersion` and no `provider` into the new block (`provider`, `upstream.version`, `upstream.url`, `license`) without touching `baseline` or any property. The repair step SHALL be idempotent.

#### Scenario: A snapshot-era schema is migrated
- GIVEN a schema with `importSource: {dialect: "schema.org", reference: "https://schema.org/Person", snapshotVersion: "schemaorg-current-https-27.01", baseline: {...}}`
- WHEN the repair step runs twice
- THEN `importSource.provider` is `schemaorg`, `upstream.version` is `27.01`, `license.spdx` is `CC-BY-SA-3.0`, `baseline` is unchanged
- AND the second run changes nothing
- @e2e exclude {PHPUnit over the repair step}

#### Scenario: Check for updates compares the migrated release to live
- GIVEN the migrated `Person` schema at `27.01`
- WHEN the check endpoint is called against a live release `30.1`
- THEN `upstream.changed` is true and the diff is computed against the kept `baseline`
- @e2e exclude {PHPUnit}
