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
- a Turtle file that cannot be read yields the warning "relations could not be read for this diagram" and the import proceeds with attributes only;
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

OpenRegister SHALL keep a list of schema providers. Three presets SHALL exist and be declared in code: `don` (kind `json-schema-tree`, dialect `json-schema`), `ggm` (kind `ggm-release`, dialect `ggm`) and `schemaorg` (kind `rdf-vocabulary`, dialect `schema.org`); an administrator can turn a preset on or off and store its credential, nothing else. An administrator SHALL be able to add, edit, test and remove custom providers of kind `json-schema-url`, `json-schema-tree`, `openapi-document`, `objecttypen-api` and `rdf-vocabulary`, each with a title, kind-specific configuration, a licence (SPDX id, name, URL, attribution), an optional credential and an optional list of extra allowed hosts. Providers SHALL be stored in app config, credentials in separate sensitive keys. Provider configuration lives in the admin settings only; no personal settings page SHALL be added. The API SHALL never return a credential, only whether one is stored. Configuration exports SHALL not include credentials.

#### Scenario: Presets are listed with their state
- GIVEN a fresh installation
- WHEN an administrator reads `GET /api/schema-providers`
- THEN `don`, `ggm` and `schemaorg` are listed, each with `preset`, `kind`, `dialect`, `license`, `enabled` and `hasSecret: false`
- @e2e exclude {Newman}

#### Scenario: A custom Objecttypen provider is added and probed
- GIVEN an administrator posts a provider of kind `objecttypen-api` with `baseUrl` and a token
- WHEN they call `POST /api/schema-providers/{id}/probe`
- THEN the probe reports reachable, the API version and the number of objecttypes
- AND reading the provider back shows `hasSecret: true` and no token
- @e2e exclude {fake HTTP; PHPUnit and Newman}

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

### Requirement: Mapping to OpenRegister respects the platform's limits and reports every drop (REQ-SIE-004)

The mapper SHALL never emit a `type` array; a nullable union takes its first non-null member, `nullable: true` is dropped, and a warning is recorded. A `format` not in `PropertyValidatorHandler::STRING_FORMATS` SHALL be moved to `x-source-format` with a warning. The mapper SHALL write no presentation hint. The schema.org marker SHALL be `configuration['x-schema-org']`. `required` SHALL be set only from the source's own required, cardinality or required list. Every import response SHALL report `requested`, `created`, `updated`, `skipped` and `dropped`, each drop with a reference, a reason and, where known, a path. Title and slug are proposed from the source; a slug collision in the target register blocks the import until the slug is changed or the existing schema is chosen for update.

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

#### Scenario: A batch reports what it dropped
- GIVEN a batch of three references of which one maps to a schema the validator refuses
- WHEN the batch is imported
- THEN `created` has two entries, `dropped` has one with the validator's path and message
- AND the HTTP status is 207
- @e2e exclude {PHPUnit}

### Requirement: Objecttypen API instances are schema providers (REQ-SIE-005)

A provider of kind `objecttypen-api` SHALL browse `GET {baseUrl}/api/v2/objecttypes` and `GET .../objecttypes/{uuid}/versions`, offer each version (latest published by default), import the chosen version's `jsonSchema` through the JSON Schema mapper, use the objecttype's `name` and `description` as title and description, and record the version URL and integer as upstream. The token SHALL be sent as `Authorization: Token <token>` to the configured base host only.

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

#### Scenario: An administrator adds and tests a provider
- GIVEN an administrator on Settings, Integrations, Schema providers
- WHEN they add a provider of kind "Objecttypen API" with a base URL and a token and click "Test connection"
- THEN the row shows the probe result and "Credential stored"
- AND the token field is empty on reopening and offers "Replace"
- @e2e tests/e2e/schema-import/admin-schema-providers.spec.ts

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
