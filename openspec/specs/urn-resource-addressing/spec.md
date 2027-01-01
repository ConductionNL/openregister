---
status: done
---
# URN Resource Addressing

## Purpose


Implement bidirectional URN-URL mapping for system-independent resource identification, enabling Dutch government organisations to address register objects across multi-vendor environments without coupling to specific system URLs or database identifiers. Every register object MUST support a URN identifier following RFC 8141 syntax that can be resolved to an API URL and vice versa, ensuring stable addressing across system migrations, domain changes, and federated deployments. This spec covers URN format definition, resolution APIs, cross-instance federation, NL government identifier mapping, event integration, and human-readable aliases.

**Source**: Gap identified in cross-platform analysis; part of Dutch government standards ecosystem (VNG Common Ground, NL GOV API Design Rules).

**Cross-references**: deep-link-registry (URL template resolution for consuming apps), referential-integrity (URN-based cross-references in `$ref` properties), data-sync-harvesting (URN stability across federated sync sources).

## Requirements

### Requirement: Objects MUST have auto-generated URN identifiers following RFC 8141 syntax

Every register object MUST have an auto-generated URN following the pattern `urn:{organisation}:{system}:{component}:{resource}:{uuid}` where each segment maps to register and schema metadata. The URN MUST conform to RFC 8141 (Uniform Resource Names) syntax rules: the NID (Namespace Identifier) is the organisation slug, and the NSS (Namespace Specific String) encodes the system, component (register slug), resource (schema slug), and object UUID. Characters in each segment MUST be limited to RFC 8141 allowed characters: unreserved characters (A-Z, a-z, 0-9, `-`, `.`, `_`, `~`) and percent-encoded characters. The URN MUST be generated at object creation time and stored persistently on the `ObjectEntity`.

#### Scenario: Auto-generate URN on object creation
@e2e exclude a storage rule (URN generated and stored on ObjectEntity at create, returned in @self) with no screen of its own; asserted by PHPUnit
- **GIVEN** a register `zaken` with organisation `gemeente-utrecht` and system `openregister`
- **AND** schema `meldingen` in that register
- **WHEN** a new melding object with UUID `550e8400-e29b-41d4-a716-446655440000` is created
- **THEN** a URN MUST be generated: `urn:gemeente-utrecht:openregister:zaken:meldingen:550e8400-e29b-41d4-a716-446655440000`
- **AND** the URN MUST be stored on the `ObjectEntity.urn` field
- **AND** the URN MUST be returned in the `@self` metadata block of API responses

#### Scenario: Reject invalid URN segment characters
@e2e exclude a validation rule (organisation segment sanitised to RFC 8141 characters, 422 when impossible) with no screen of its own; asserted by PHPUnit
- **GIVEN** a register with organisation name `gemeente utrecht` (contains a space)
- **WHEN** a new object is created
- **THEN** the system MUST sanitize the organisation name to `gemeente-utrecht` (replacing spaces with hyphens)
- **AND** the resulting URN MUST contain only RFC 8141 allowed characters
- **AND** if sanitization is not possible (e.g., all invalid characters), the system MUST reject the operation with a 422 error

#### Scenario: URN includes version-independent base
@e2e exclude a computation rule (base URN omits the object version) with no screen of its own; asserted by PHPUnit
- **GIVEN** a register object with version `3.2.1`
- **WHEN** the URN is generated
- **THEN** the base URN MUST NOT include the version number
- **AND** the base URN `urn:gemeente-utrecht:openregister:zaken:meldingen:{uuid}` MUST remain stable across all versions of the object

#### Scenario: URN uniqueness enforcement
@e2e exclude an HTTP contract (409 on creating or importing an object with a duplicate URN) with no screen of its own; asserted by PHPUnit
- **GIVEN** object A already exists with URN `urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123`
- **WHEN** an attempt is made to create or import another object with the same URN
- **THEN** the system MUST reject the operation with a 409 Conflict response
- **AND** the error message MUST include the conflicting URN and the existing object's UUID

#### Scenario: URN persists through object updates
@e2e exclude a storage rule (URN unchanged in @self.urn after an object update) with no screen of its own; asserted by PHPUnit
- **GIVEN** an existing object with URN `urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123`
- **WHEN** the object's data properties are updated (name, description, custom fields)
- **THEN** the URN MUST remain unchanged
- **AND** the `@self.urn` field in the response MUST match the original URN

### Requirement: Register-level URN pattern configuration

Administrators MUST be able to configure URN patterns at the register level. The register entity MUST store the organisation identifier, system name (defaults to `openregister`), and an optional custom component override. This configuration determines the URN prefix for all objects in that register. The configuration MUST be stored in the `Register` entity metadata (via `IAppConfig` or register properties) and MUST be editable through the admin UI and API.

#### Scenario: Configure URN pattern per register
@e2e exclude no screen exists yet for per-register URN configuration (organisation, system, component); the register form has no URN fields
- **GIVEN** the admin configures register `producten` with:
  - Organisation: `gemeente-utrecht`
  - System: `openregister`
  - Custom component: `pdc`
- **WHEN** objects are created in this register
- **THEN** all objects MUST use URN pattern: `urn:gemeente-utrecht:openregister:pdc:{schema-slug}:{uuid}`

#### Scenario: Default URN configuration when not explicitly set
@e2e exclude a computation rule (URN defaults from register organisation and slug) with no screen of its own; asserted by PHPUnit
- **GIVEN** a register `zaken` without explicit URN configuration
- **WHEN** an object is created
- **THEN** the system MUST use defaults: organisation from register's `organisation` field, system `openregister`, component from register's `slug` field
- **AND** the resulting URN pattern MUST be `urn:{register.organisation}:openregister:{register.slug}:{schema.slug}:{object.uuid}`

#### Scenario: Update URN configuration does not change existing URNs
@e2e exclude no screen exists yet for per-register URN configuration or its retroactivity warning
- **GIVEN** register `zaken` has 500 objects with URNs using organisation `gemeente-utrecht`
- **WHEN** the admin changes the organisation to `gemeente-amersfoort`
- **THEN** existing objects MUST retain their original URNs
- **AND** only new objects MUST use the updated organisation
- **AND** the admin MUST receive a warning that existing URNs will not be retroactively changed

### Requirement: The system MUST provide a URN resolution API endpoint

A dedicated resolution endpoint MUST translate URNs to the corresponding API URLs and object metadata. The endpoint MUST be registered in `routes.php` as `GET /api/urn/resolve` and accept a `urn` query parameter. The response MUST include the resolved URL (generated via `IURLGenerator::linkToRouteAbsolute()`), object UUID, register slug, schema slug, and object existence status. For external URN mappings, the endpoint MUST also check the `UrnMapping` table.

#### Scenario: Resolve internal URN to URL and metadata
@e2e exclude an HTTP contract (200 with url and metadata on GET /api/urn/resolve) with no screen of its own; the API check is Newman's job
- **GIVEN** a URN `urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123`
- **AND** the corresponding object exists in the database
- **WHEN** `GET /api/urn/resolve?urn=urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123` is called
- **THEN** the response MUST return HTTP 200 with:
  ```json
  {
    "url": "https://gemeente-utrecht.nl/index.php/apps/openregister/api/objects/zaken/meldingen/abc-123",
    "urn": "urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123",
    "objectUuid": "abc-123",
    "register": "zaken",
    "schema": "meldingen",
    "organisation": "gemeente-utrecht",
    "exists": true
  }
  ```

#### Scenario: Resolve non-existent URN
@e2e exclude an HTTP contract (404 with suggestion on GET /api/urn/resolve for an unknown URN) with no screen of its own; the API check is Newman's job
- **GIVEN** a URN `urn:gemeente-utrecht:openregister:zaken:meldingen:does-not-exist`
- **AND** no object or external mapping matches this URN
- **WHEN** the resolution endpoint is queried
- **THEN** the response MUST return HTTP 404 with:
  ```json
  {
    "error": "URN not found",
    "urn": "urn:gemeente-utrecht:openregister:zaken:meldingen:does-not-exist",
    "suggestion": "Verify the URN format and ensure the resource exists"
  }
  ```

#### Scenario: Resolve URN with malformed syntax
@e2e exclude an HTTP contract (400 naming the invalid part on GET /api/urn/resolve) with no screen of its own; the API check is Newman's job
- **GIVEN** a URN `not-a-valid-urn`
- **WHEN** the resolution endpoint is queried
- **THEN** the response MUST return HTTP 400 with a descriptive error indicating the URN does not conform to RFC 8141 syntax
- **AND** the error MUST specify which part of the URN is invalid

#### Scenario: Resolve external URN via mapping table
@e2e exclude an HTTP contract (external mapped URL with external true on GET /api/urn/resolve) with no screen of its own; the API check is Newman's job
- **GIVEN** an external URN mapping exists for `urn:gemeente-utrecht:zaaksysteem:zaken:zaak:xyz-789` pointing to `https://zaaksysteem.gemeente-utrecht.nl/api/zaken/xyz-789`
- **WHEN** the resolution endpoint is queried with this URN
- **THEN** the response MUST return the mapped URL with `"external": true` and `"exists": null` (existence not verified for external resources)

#### Scenario: Resolution endpoint supports content negotiation
@e2e exclude an HTTP contract (Accept text/uri-list vs application/json on GET /api/urn/resolve) with no screen of its own; the API check is Newman's job
- **GIVEN** a valid URN for an existing object
- **WHEN** the resolution endpoint is called with `Accept: text/uri-list`
- **THEN** the response MUST return only the resolved URL as plain text
- **AND** when called with `Accept: application/json` (default), the full metadata response is returned

### Requirement: The system MUST provide reverse URL-to-URN resolution

A reverse resolution endpoint MUST translate API URLs back to URN identifiers. The endpoint MUST be registered as `GET /api/urn/reverse` and accept a `url` query parameter. The reverse resolver MUST parse the URL to extract register slug, schema slug, and object UUID, then construct the corresponding URN using the register's URN configuration.

#### Scenario: Reverse resolve URL to URN
@e2e exclude an HTTP contract (URN returned by GET /api/urn/reverse for an object URL) with no screen of its own; the API check is Newman's job
- **GIVEN** object `abc-123` exists in register `zaken`, schema `meldingen`
- **AND** the register has organisation `gemeente-utrecht`
- **WHEN** `GET /api/urn/reverse?url=https://gemeente-utrecht.nl/index.php/apps/openregister/api/objects/zaken/meldingen/abc-123` is called
- **THEN** the response MUST return:
  ```json
  {
    "urn": "urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123",
    "url": "https://gemeente-utrecht.nl/index.php/apps/openregister/api/objects/zaken/meldingen/abc-123"
  }
  ```

#### Scenario: Reverse resolve non-OpenRegister URL
@e2e exclude an HTTP contract (404 on GET /api/urn/reverse for a foreign URL) with no screen of its own; the API check is Newman's job
- **GIVEN** a URL `https://example.com/some-other-api/resource/123`
- **AND** no external URN mapping exists for this URL
- **WHEN** the reverse endpoint is queried
- **THEN** the response MUST return HTTP 404 with a message indicating no URN mapping exists for the given URL

#### Scenario: Reverse resolve external mapped URL
@e2e exclude an HTTP contract (mapped URN returned by GET /api/urn/reverse for an external URL) with no screen of its own; the API check is Newman's job
- **GIVEN** an external URN mapping for URL `https://zaaksysteem.gemeente-utrecht.nl/api/zaken/xyz-789`
- **WHEN** the reverse endpoint is queried with this URL
- **THEN** the response MUST return the mapped URN: `urn:gemeente-utrecht:zaaksysteem:zaken:zaak:xyz-789`

### Requirement: URN mapping tables MUST support external resources

The system MUST support registering URN-URL mappings for resources that live outside of OpenRegister. External mappings MUST be stored in a dedicated `UrnMapping` entity with fields: `urn` (indexed, unique), `url`, `label`, `sourceSystem`, `metadata` (JSON), `createdAt`, and `updatedAt`. The entity MUST follow Nextcloud's Entity/Mapper pattern and be managed via a `UrnMappingMapper`.

#### Scenario: Register external URN mapping via API
@e2e exclude an HTTP contract (POST /api/urn/mappings persists a mapping) with no screen of its own; the API check is Newman's job
- **GIVEN** an external system hosts resource `urn:gemeente-utrecht:zaaksysteem:zaken:zaak:xyz-789`
- **WHEN** `POST /api/urn/mappings` is called with:
  ```json
  {
    "urn": "urn:gemeente-utrecht:zaaksysteem:zaken:zaak:xyz-789",
    "url": "https://zaaksysteem.gemeente-utrecht.nl/api/zaken/xyz-789",
    "label": "Zaak XYZ-789 - Omgevingsvergunning",
    "sourceSystem": "zaaksysteem"
  }
  ```
- **THEN** the mapping MUST be persisted in the `urn_mappings` table
- **AND** the mapping MUST be queryable via the resolution endpoint

#### Scenario: Bulk import external mappings from CSV
@e2e exclude an HTTP contract and background job (POST /api/urn/mappings/import queues a QueuedJob with counts) with no screen of its own; the API check is Newman's job
- **GIVEN** a CSV file with 1000 URN-URL pairs from an external system with columns: `urn`, `url`, `label`, `sourceSystem`
- **WHEN** the admin uploads via `POST /api/urn/mappings/import`
- **THEN** the import MUST be processed as a `QueuedJob` to avoid HTTP timeout
- **AND** the response MUST return a job ID for status tracking
- **AND** duplicates MUST be detected (by URN) and reported in the job result
- **AND** the job result MUST include counts: `created`, `skipped`, `errors`

#### Scenario: Delete external URN mapping
@e2e exclude an HTTP contract (DELETE /api/urn/mappings/{id} then 404 on resolve) with no screen of its own; the API check is Newman's job
- **GIVEN** an external mapping for `urn:gemeente-utrecht:zaaksysteem:zaken:zaak:xyz-789`
- **WHEN** `DELETE /api/urn/mappings/{id}` is called
- **THEN** the mapping MUST be removed from the database
- **AND** subsequent resolution of this URN MUST return 404

#### Scenario: List all external mappings with filtering
@e2e exclude an HTTP contract (filtered, paginated GET /api/urn/mappings) with no screen of its own; the API check is Newman's job
- **GIVEN** 50 external URN mappings from 3 different source systems
- **WHEN** `GET /api/urn/mappings?sourceSystem=zaaksysteem&_limit=20` is called
- **THEN** the response MUST return only mappings from `zaaksysteem`, paginated to 20 results
- **AND** the response MUST include standard `_page`, `_pages`, `_total` pagination metadata

### Requirement: URNs MUST be stable across system migrations

URN identifiers MUST remain valid even if the underlying URL, domain, or system infrastructure changes. The URN is the permanent identifier; the URL is the current location. The system MUST support updating URL mappings without changing URNs. Old URLs SHOULD return HTTP 301 redirects to new URLs when the redirect mapping is configured.

#### Scenario: Update URL for existing URN after domain migration
@e2e exclude a computation rule (resolved URL follows the current server base while the URN stays fixed) with no screen of its own; asserted by PHPUnit
- **GIVEN** a URN `urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123` mapped to `https://old-server.nl/index.php/apps/openregister/api/objects/zaken/meldingen/abc-123`
- **WHEN** the system migrates to `https://new-server.nl`
- **THEN** the URN MUST remain unchanged: `urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123`
- **AND** the resolution endpoint MUST return the new URL automatically (via `IURLGenerator::linkToRouteAbsolute()` which uses the current server configuration)
- **AND** the `@self.urn` field on objects MUST remain identical

#### Scenario: URN survives register slug change
@e2e exclude a storage rule (existing URNs keep the old register slug, both old and new resolve) with no screen of its own; asserted by PHPUnit
- **GIVEN** register `zaken` is renamed to `zaakregistratie` (slug change)
- **AND** 200 objects exist with URNs containing `zaken` as the component segment
- **WHEN** the slug change is saved
- **THEN** all existing URNs MUST remain unchanged (the URN was assigned at creation time)
- **AND** new objects MUST use the new slug `zaakregistratie` in their URNs
- **AND** both old and new URNs MUST be resolvable

#### Scenario: Export URN-URL mapping for migration
@e2e exclude an HTTP contract (streamed CSV from GET /api/urn/export) with no screen of its own; the API check is Newman's job
- **GIVEN** a register with 10,000 objects, each with a URN
- **WHEN** `GET /api/urn/export?register=zaken&format=csv` is called
- **THEN** the response MUST stream a CSV file with columns: `urn`, `url`, `objectUuid`, `register`, `schema`, `created`
- **AND** the export MUST complete without memory exhaustion (streamed output)

### Requirement: API responses MUST include URN in `@self` metadata

All API responses that return objects MUST include the URN in the `@self` metadata block. The `@self` block already contains `id` (UUID), `slug`, `register`, and `schema`; the URN MUST be added as an additional field. This applies to single object responses, collection responses, and search results. The URN provides a system-independent identifier alongside the URL-dependent `id`.

#### Scenario: Single object response includes URN
@e2e exclude an HTTP contract (@self.urn on GET /api/objects/{register}/{schema}/{id}) with no screen of its own; the API check is Newman's job
- **GIVEN** an object with URN `urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123`
- **WHEN** `GET /api/objects/zaken/meldingen/abc-123` is called
- **THEN** the response `@self` block MUST include:
  ```json
  {
    "@self": {
      "id": "abc-123",
      "urn": "urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123",
      "slug": "melding-fietspad",
      "register": "zaken",
      "schema": "meldingen"
    }
  }
  ```

#### Scenario: Collection response includes URN per object
@e2e exclude an HTTP contract (@self.urn per result on GET /api/objects/{register}/{schema}) with no screen of its own; the API check is Newman's job
- **GIVEN** a collection of 25 objects in register `zaken`, schema `meldingen`
- **WHEN** `GET /api/objects/zaken/meldingen` is called
- **THEN** each object in the `results` array MUST include `@self.urn`
- **AND** the URN MUST be unique per object in the response

#### Scenario: Search results include URN
@e2e exclude a server-side rule (ObjectsProvider puts the URN in unified-search result metadata, not rendered) with no screen of its own; asserted by PHPUnit
- **GIVEN** a unified search query matches 5 objects across 3 schemas
- **WHEN** the search results are returned (via `ObjectsProvider`)
- **THEN** each search result MUST include the URN in its metadata
- **AND** if the deep-link-registry has a URL template for the schema, the search result URL MUST use the deep link while the URN remains in metadata

### Requirement: Schema properties MUST support a URN reference type

The schema property type system MUST support a `urn` property type for cross-system linking. When a property is defined as type `urn`, the system MUST validate that the value conforms to RFC 8141 URN syntax. The UI MUST attempt to resolve the URN and display the resource name (if resolvable) with a clickable link to the resolved URL.

#### Scenario: Define a URN reference property on a schema
@e2e exclude no screen exists yet for a urn property type; the schema property editor offers no urn type
- **GIVEN** schema `vergunningen` with property definition:
  ```json
  {
    "bronZaak": {
      "type": "urn",
      "title": "Bron zaak",
      "description": "URN referentie naar de oorspronkelijke zaak"
    }
  }
  ```
- **WHEN** the schema is saved
- **THEN** the property MUST accept URN values and reject non-URN strings

#### Scenario: Validate URN format on property save
@e2e exclude no screen exists yet for urn-typed properties; the RFC 8141 validation error is a server-side rule asserted by PHPUnit
- **GIVEN** schema `vergunningen` with property `bronZaak` of type `urn`
- **WHEN** the user sets `bronZaak` to `not-a-urn`
- **THEN** the system MUST reject the value with a validation error: "Value must be a valid URN (RFC 8141)"
- **AND** the object MUST NOT be saved

#### Scenario: Resolve URN reference in UI display
- **GIVEN** an object with `bronZaak` set to `urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123`
- **AND** the URN resolves to an object named "Melding fietspad Heidelberglaan"
- **WHEN** the object is displayed in the UI
- **THEN** the `bronZaak` field MUST display "Melding fietspad Heidelberglaan" as a clickable link
- **AND** the link MUST point to the deep-link-resolved URL if one exists, otherwise to the OpenRegister object detail view

#### Scenario: URN reference to external resource
- **GIVEN** an object with `bronZaak` set to `urn:gemeente-utrecht:zaaksysteem:zaken:zaak:xyz-789`
- **AND** an external URN mapping exists for this URN
- **WHEN** the object is displayed
- **THEN** the field MUST display the mapping's `label` as a clickable link to the mapped URL
- **AND** an external link icon MUST indicate the resource is outside OpenRegister

### Requirement: Bulk URN resolution MUST be supported

The resolution endpoint MUST support resolving multiple URNs in a single request to avoid N+1 API calls when rendering views with many cross-references. The bulk endpoint MUST accept up to 100 URNs per request and return a map of URN to resolution result.

#### Scenario: Bulk resolve multiple URNs
@e2e exclude an HTTP contract (resolved/unresolved map from POST /api/urn/resolve) with no screen of its own; the API check is Newman's job
- **GIVEN** 10 URNs, 8 of which resolve to existing objects and 2 are not found
- **WHEN** `POST /api/urn/resolve` is called with:
  ```json
  {
    "urns": [
      "urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123",
      "urn:gemeente-utrecht:openregister:zaken:meldingen:def-456",
      "urn:gemeente-utrecht:openregister:zaken:meldingen:not-found-1",
      "..."
    ]
  }
  ```
- **THEN** the response MUST return HTTP 200 with a map:
  ```json
  {
    "resolved": {
      "urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123": {
        "url": "https://...",
        "objectUuid": "abc-123",
        "exists": true
      }
    },
    "unresolved": [
      "urn:gemeente-utrecht:openregister:zaken:meldingen:not-found-1"
    ]
  }
  ```

#### Scenario: Bulk resolution respects rate limits
@e2e exclude an HTTP contract (400 above 100 URNs on the bulk resolve endpoint) with no screen of its own; the API check is Newman's job
- **GIVEN** a request with 150 URNs (exceeding the 100 limit)
- **WHEN** the bulk endpoint is called
- **THEN** the response MUST return HTTP 400 with an error: "Maximum 100 URNs per request"

#### Scenario: Bulk resolution includes mixed internal and external URNs
@e2e exclude an HTTP contract (bulk resolve marks external URNs with external true) with no screen of its own; the API check is Newman's job
- **GIVEN** 5 internal URNs and 3 external URN mappings
- **WHEN** bulk resolution is called
- **THEN** the response MUST resolve both internal and external URNs
- **AND** external URNs MUST be marked with `"external": true` in the result

### Requirement: URNs MUST be included in CloudEvent webhook payloads

When webhooks fire for object lifecycle events (created, updated, deleted), the CloudEvent payload MUST include the object's URN in the event data. The existing `CloudEventFormatter` MUST be extended to include the URN alongside the object UUID and other metadata. This ensures event consumers can identify resources using system-independent URNs rather than relying on URLs or internal IDs.

#### Scenario: Object creation event includes URN
@e2e exclude an outbound delivery (URN in the object.created CloudEvent webhook payload) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook is configured for `object.created` events
- **AND** a new object is created with URN `urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123`
- **WHEN** the webhook fires
- **THEN** the CloudEvent payload `data` MUST include:
  ```json
  {
    "urn": "urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123",
    "uuid": "abc-123",
    "register": "zaken",
    "schema": "meldingen"
  }
  ```

#### Scenario: Object update event includes URN
@e2e exclude an outbound delivery (URN and subject in the object.updated CloudEvent webhook payload) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook configured for `object.updated` events
- **WHEN** an existing object is updated
- **THEN** the CloudEvent payload MUST include the unchanged URN
- **AND** the `subject` field of the CloudEvent SHOULD be set to the URN

#### Scenario: Object deletion event includes URN for traceability
@e2e exclude an outbound delivery (URN in the object.deleted CloudEvent webhook payload) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook configured for `object.deleted` events
- **WHEN** an object with URN `urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123` is deleted
- **THEN** the CloudEvent payload MUST include the URN even though the object no longer exists
- **AND** event consumers MUST be able to use the URN for audit trail and cross-reference cleanup

### Requirement: Cross-instance URN resolution MUST support federation

For federated deployments where multiple OpenRegister instances sync data via harvesting (see data-sync-harvesting spec), URN resolution MUST support cross-instance lookups. When a local resolution fails, the system MUST optionally query known federated instances. Federation endpoints MUST be configurable per register and MUST follow the same resolution API contract.

#### Scenario: Resolve URN from federated instance
@e2e exclude an external system (federated peer queried by GET /api/urn/resolve?federated=true) with no screen of its own; the API check is Newman's job
- **GIVEN** local instance `gemeente-utrecht.nl` cannot resolve URN `urn:gemeente-amersfoort:openregister:zaken:meldingen:xyz-789`
- **AND** `gemeente-amersfoort.nl` is configured as a federated peer in the register's sync sources
- **WHEN** `GET /api/urn/resolve?urn=...&federated=true` is called
- **THEN** the system MUST query `https://gemeente-amersfoort.nl/index.php/apps/openregister/api/urn/resolve?urn=...`
- **AND** return the remote result with `"federated": true` and `"source": "gemeente-amersfoort.nl"`
- **AND** the remote resolution MUST respect a configurable timeout (default 5 seconds)

#### Scenario: Cache federated URN resolution results
@e2e exclude an external system and cache rule (federated result cached for 1 hour with cached and cachedAt) with no screen of its own; asserted by PHPUnit
- **GIVEN** a federated URN was resolved from `gemeente-amersfoort.nl`
- **WHEN** the same URN is resolved again within 1 hour
- **THEN** the cached result MUST be returned without querying the remote instance
- **AND** the response MUST include `"cached": true` and `"cachedAt": "2026-03-19T10:00:00+01:00"`

#### Scenario: Federated resolution disabled by default
@e2e exclude an HTTP contract (404 with federated hint, no remote call, on GET /api/urn/resolve) with no screen of its own; the API check is Newman's job
- **GIVEN** a URN that does not match any local object or mapping
- **AND** the `federated` query parameter is not set or is `false`
- **WHEN** the resolution endpoint is called
- **THEN** the system MUST NOT query any remote instances
- **AND** the response MUST return 404 with a hint: `"hint": "Try ?federated=true to search peer instances"`

### Requirement: NL government identifier mapping (OIN, RSIN, KVK)

The system MUST support mapping Dutch government identifiers (OIN - Organisatie Identificatie Nummer, RSIN - Rechtspersonen Samenwerkingsverbanden Informatienummer, KVK - Kamer van Koophandel nummer) to URN organisation segments. This enables interoperability with Dutch government registries (Handelsregister, BRP, BAG) that use these identifiers. The mapping MUST be configurable at the register level.

#### Scenario: Map OIN to URN organisation segment
@e2e exclude a data rule (OIN and RSIN stored as register metadata, lookup via GET /api/urn/organisations) with no screen of its own; asserted by PHPUnit
- **GIVEN** register `zaken` is configured with:
  - Organisation slug: `gemeente-utrecht`
  - OIN: `00000001001299757000`
  - RSIN: `301641992`
- **WHEN** URNs are generated for objects in this register
- **THEN** the URN MUST use the organisation slug: `urn:gemeente-utrecht:openregister:zaken:{schema}:{uuid}`
- **AND** the OIN and RSIN MUST be stored as register metadata for cross-referencing
- **AND** a lookup by OIN MUST resolve to the same register (e.g., `GET /api/urn/organisations?oin=00000001001299757000`)

#### Scenario: Resolve URN by alternative identifier
@e2e exclude a computation rule (OIN-based URN resolves to the canonical slug URN) with no screen of its own; asserted by PHPUnit
- **GIVEN** a register configured with OIN `00000001001299757000` and slug `gemeente-utrecht`
- **WHEN** an external system queries with a URN using the OIN as organisation: `urn:00000001001299757000:openregister:zaken:meldingen:abc-123`
- **THEN** the system MUST recognize the OIN and resolve it as equivalent to `urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123`
- **AND** the canonical URN (using the slug) MUST be returned in the response

#### Scenario: KVK number for non-government organisations
@e2e exclude a computation rule (kvk lookup resolves to the owning register) with no screen of its own; asserted by PHPUnit
- **GIVEN** a private organisation uses OpenRegister with KVK number `12345678`
- **AND** the register is configured with organisation slug `bedrijf-x` and KVK `12345678`
- **WHEN** a URN lookup includes `kvk=12345678`
- **THEN** the system MUST resolve it to the register owned by `bedrijf-x`

### Requirement: URN-based search and lookup MUST be supported

The system MUST support searching for objects by URN or partial URN. The existing search infrastructure (MagicMapper, ObjectsProvider) MUST be extended to index and query URN fields. This enables users to paste a URN into the search bar and find the corresponding object.

#### Scenario: Find object by exact URN
@e2e exclude an HTTP contract (exact URN match on GET /api/objects?_search=) with no screen of its own; the API check is Newman's job
- **GIVEN** an object with URN `urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123`
- **WHEN** `GET /api/objects?_search=urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123` is called
- **THEN** the object MUST be returned as the sole result
- **AND** the match MUST be exact (not fuzzy)

#### Scenario: Find objects by partial URN (wildcard)
@e2e exclude an HTTP contract (URN prefix filter on GET /api/objects?urn=) with no screen of its own; the API check is Newman's job
- **GIVEN** 50 objects in register `zaken`, schema `meldingen`
- **WHEN** `GET /api/objects?urn=urn:gemeente-utrecht:openregister:zaken:meldingen:*` is called
- **THEN** all 50 objects MUST be returned (matching the URN prefix)
- **AND** pagination MUST apply normally

#### Scenario: Unified search finds by URN
@e2e exclude a server-side rule (ObjectsProvider matches a URN query in the Nextcloud unified search, a core screen not OpenRegister's) with no screen of its own; asserted by PHPUnit
- **GIVEN** a user types `urn:gemeente-utrecht:openregister:zaken:meldingen:abc-123` in the Nextcloud unified search bar
- **WHEN** the `ObjectsProvider` processes the search query
- **THEN** the object MUST appear in the search results
- **AND** the deep-link-registry MUST be used for URL resolution (if a deep link is registered for the schema)

### Requirement: Human-readable URN aliases MUST be supported

Objects MUST support optional human-readable URN aliases alongside their canonical UUID-based URN. An alias replaces the UUID segment with a slug or meaningful identifier (e.g., `urn:gemeente-utrecht:openregister:pdc:producten:paspoort-aanvragen`). Aliases MUST be unique within the same register and schema scope. Both the canonical URN and the alias MUST resolve to the same object.

#### Scenario: Create object with human-readable alias
@e2e exclude a computation rule (slug-based alias URN resolves alongside the canonical URN) with no screen of its own; asserted by PHPUnit
- **GIVEN** register `pdc` with schema `producten`
- **WHEN** an object is created with slug `paspoort-aanvragen`
- **THEN** two URNs MUST be resolvable:
  - Canonical: `urn:gemeente-utrecht:openregister:pdc:producten:550e8400-e29b-41d4-a716-446655440000`
  - Alias: `urn:gemeente-utrecht:openregister:pdc:producten:paspoort-aanvragen`

#### Scenario: Alias uniqueness conflict
@e2e exclude a validation rule (duplicate slug rejected, canonical URN still generated) with no screen of its own; asserted by PHPUnit
- **GIVEN** an existing object with alias URN `urn:gemeente-utrecht:openregister:pdc:producten:paspoort-aanvragen`
- **WHEN** a second object in the same register and schema is created with slug `paspoort-aanvragen`
- **THEN** the system MUST reject the duplicate slug (existing behavior via slug uniqueness)
- **AND** the canonical UUID-based URN MUST still be generated

#### Scenario: Alias changes when slug changes
@e2e exclude a computation rule (alias URN follows the slug, old alias redirects with 301) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with slug `paspoort-aanvragen` and corresponding alias URN
- **WHEN** the slug is updated to `paspoort-verlengen`
- **THEN** the alias URN MUST change to `urn:gemeente-utrecht:openregister:pdc:producten:paspoort-verlengen`
- **AND** the canonical UUID-based URN MUST remain unchanged
- **AND** the old alias URN SHOULD return a 301 redirect to the new alias for a configurable grace period

### Requirement: URN versioning MUST support version-specific addressing

For objects that use content versioning, URNs MUST support an optional version qualifier appended as a query component (per RFC 8141 q-component). The base URN (without version) MUST always resolve to the latest version. Version-specific URNs MUST resolve to the exact version requested.

#### Scenario: Resolve version-specific URN
@e2e exclude an HTTP contract (q-component version resolves to ?_version= URL on GET /api/urn/resolve) with no screen of its own; the API check is Newman's job
- **GIVEN** an object with 3 versions (1.0, 2.0, 3.0) and base URN `urn:gemeente-utrecht:openregister:pdc:producten:abc-123`
- **WHEN** `GET /api/urn/resolve?urn=urn:gemeente-utrecht:openregister:pdc:producten:abc-123?=version:2.0` is called (using RFC 8141 q-component syntax)
- **THEN** the response MUST resolve to version 2.0 of the object
- **AND** the URL MUST include the version parameter: `.../abc-123?_version=2.0`

#### Scenario: Base URN resolves to latest version
@e2e exclude a computation rule (base URN resolves to the latest object version) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same object with 3 versions
- **WHEN** the base URN `urn:gemeente-utrecht:openregister:pdc:producten:abc-123` is resolved (without version qualifier)
- **THEN** the response MUST resolve to version 3.0 (latest)

#### Scenario: Resolve non-existent version
@e2e exclude an HTTP contract (404 with availableVersions on GET /api/urn/resolve) with no screen of its own; the API check is Newman's job
- **GIVEN** an object with versions 1.0 and 2.0
- **WHEN** version `5.0` is requested via URN version qualifier
- **THEN** the response MUST return HTTP 404 with: `"error": "Version 5.0 not found for this object"`
- **AND** the response MUST include available versions: `"availableVersions": ["1.0", "2.0"]`

### Requirement: URN capabilities MUST be discoverable via Nextcloud capabilities API

The URN resolution endpoint availability, configured URN namespace, and supported features MUST be exposed via `ICapability` in Nextcloud's capabilities API (`/ocs/v2.php/cloud/capabilities`). This enables clients and federated instances to discover URN support programmatically.

#### Scenario: Capabilities response includes URN configuration
@e2e exclude an HTTP contract (openregister.urn block in GET /ocs/v2.php/cloud/capabilities) with no screen of its own; the API check is Newman's job
- **WHEN** `GET /ocs/v2.php/cloud/capabilities` is called
- **THEN** the response MUST include:
  ```json
  {
    "openregister": {
      "urn": {
        "supported": true,
        "resolveEndpoint": "/index.php/apps/openregister/api/urn/resolve",
        "reverseEndpoint": "/index.php/apps/openregister/api/urn/reverse",
        "bulkSupported": true,
        "federationSupported": true,
        "maxBulkUrns": 100,
        "version": "1.0"
      }
    }
  }
  ```

#### Scenario: Federated instance discovers URN support
@e2e exclude an external system (a peer reads openregister.urn.supported from the capabilities API) with no screen of its own; the API check is Newman's job
- **GIVEN** `gemeente-amersfoort.nl` wants to check if `gemeente-utrecht.nl` supports URN resolution
- **WHEN** the capabilities endpoint is queried
- **THEN** the presence of `openregister.urn.supported: true` confirms URN resolution is available
- **AND** the `resolveEndpoint` path can be used to construct the full resolution URL

#### Scenario: Capabilities reflect disabled features
@e2e exclude an HTTP contract (federationSupported false and 501 on ?federated=true) with no screen of its own; the API check is Newman's job
- **GIVEN** URN federation is disabled in the admin configuration
- **WHEN** capabilities are queried
- **THEN** `federationSupported` MUST be `false`
- **AND** the `federated=true` query parameter on the resolve endpoint MUST return HTTP 501 Not Implemented

### Requirement: The URN resolver MUST expose resolve, lookup, and bulk operations over a fixed URN grammar
`UrnController` MUST expose three `@NoAdminRequired` / `@NoCSRFRequired` endpoints backed by
`UrnService`: `GET /api/urn/resolve?urn=...` (URN → URL), `GET /api/urn/lookup?url=...`
(URL → URN), and `POST /api/urn/bulk` with body `{ "urns": [...] }` (batch URN → URL). The URN
grammar is `urn:<DEFAULT_NID>:<instance>:<register>:<schema>:<uuid>` where `<DEFAULT_NID>` is the
`UrnService::DEFAULT_NID` constant (`nl-or`).

#### Scenario: Resolve a URN to its canonical URL
@e2e exclude an HTTP contract (200 with urn, url and parts on GET /api/urn/resolve) with no screen of its own; the API check is Newman's job
- **GIVEN** a syntactically valid URN whose register/schema exist on this instance
- **WHEN** `GET /api/urn/resolve?urn=<urn>` is called
- **THEN** the response MUST return HTTP 200 with `{ urn, url, instance, register, schema, uuid }` where `url` is produced by `UrnService::resolveUrl()` and the segment fields come from `UrnService::parse()`

#### Scenario: Missing urn parameter
@e2e exclude an HTTP contract (400 urn parameter is required on GET /api/urn/resolve) with no screen of its own; the API check is Newman's job
- **GIVEN** no `urn` query parameter (null or empty)
- **WHEN** the resolve endpoint is called
- **THEN** the response MUST return HTTP 400 with `{ "error": "urn parameter is required" }`

#### Scenario: Malformed URN
@e2e exclude an HTTP contract (400 describing the expected shape on GET /api/urn/resolve) with no screen of its own; the API check is Newman's job
- **GIVEN** a `urn` value that `UrnService::parse()` cannot parse
- **WHEN** the resolve endpoint is called
- **THEN** the response MUST return HTTP 400 with an error describing the expected `urn:<nid>:<instance>:<register>:<schema>:<uuid>` shape

#### Scenario: Parsable URN that does not resolve on this instance
@e2e exclude an HTTP contract (404 URN does not resolve on this instance on GET /api/urn/resolve) with no screen of its own; the API check is Newman's job
- **GIVEN** a well-formed URN whose register/schema/object is not present on this instance
- **WHEN** the resolve endpoint is called
- **THEN** the response MUST return HTTP 404 with `{ "error": "URN does not resolve on this instance", "urn": ..., "parts": ... }`

#### Scenario: Reverse lookup URL to URN
@e2e exclude an HTTP contract (200, 400 and 404 on GET /api/urn/lookup) with no screen of its own; the API check is Newman's job
- **GIVEN** an OpenRegister object URL
- **WHEN** `GET /api/urn/lookup?url=<url>` is called
- **THEN** the response MUST return HTTP 200 with `{ url, urn }` where `urn` is produced by `UrnService::urnFromUrl()`
- **AND** a missing `url` parameter MUST return HTTP 400 with `{ "error": "url parameter is required" }`
- **AND** a URL that is not an OpenRegister object reference MUST return HTTP 404 with `{ "error": "URL is not an OpenRegister object reference", "url": ... }`

#### Scenario: Bulk resolution returns a urn→url map
@e2e exclude an HTTP contract (count and resolved map from POST /api/urn/bulk, 400 without urns) with no screen of its own; the API check is Newman's job
- **GIVEN** a POST body `{ "urns": ["urn:nl-or:...", ...] }`
- **WHEN** `POST /api/urn/bulk` is called
- **THEN** the response MUST return HTTP 200 with `{ "count": <n>, "resolved": { <urn>: <url-or-null>, ... } }` from `UrnService::resolveBulk()`
- **AND** a missing/empty/non-array `urns` MUST return HTTP 400 with `{ "error": "urns array is required" }`

#### Scenario: Bulk resolution enforces a hard input cap
@e2e exclude an HTTP contract (422 above 1000 URNs on POST /api/urn/bulk) with no screen of its own; the API check is Newman's job
- **GIVEN** a POST body with more than 1000 URNs
- **WHEN** `POST /api/urn/bulk` is called
- **THEN** the response MUST return HTTP 422 with `{ "error": "Too many URNs (max 1000 per request)", "count": <n> }`
- **AND** this cap MUST NOT be relaxed without an upstream per-user rate limit, because each URN triggers a parse → register-find → schema-find → object-find chain reachable by any authenticated user

### Requirement: URNs MUST be constructed on demand in the shipped `urn:nl-or:{instance}:{register}:{schema}:{uuid}` shape

`UrnService` MUST construct RFC 8141 URNs using a fixed informal NID `nl-or` (per RFC 8141 §5.1) followed by four colon-separated segments: an instance slug, the register slug, the schema slug, and the object UUID. URNs MUST be built on demand and MUST NOT be persisted on the object or auto-generated at object-creation time.

- `build(registerSlug, schemaSlug, uuid)` MUST emit `urn:nl-or:{instance}:{register}:{schema}:{uuid}` with the register slug, schema slug, and uuid lower-cased (URN comparison is case-insensitive per RFC 8141 §3; emitting one canonical case avoids cache mismatches).
- `buildForObject(ObjectEntity)` MUST return `null` when the object lacks a UUID, or when the register or schema reference cannot be resolved to a slug; otherwise it MUST resolve the register/schema slugs and delegate to `build()`.
- `getInstanceSlug()` MUST resolve the instance slug in order: (1) the `openregister.urn_instance` app-config value when non-empty, (2) the sanitised host portion of the absolute base URL, (3) the literal `localhost` as a final fallback. Sanitisation MUST lower-case and replace runs of non-alphanumeric characters with single hyphens, trimming leading/trailing hyphens.

#### Scenario: Build a URN from explicit parts
@e2e exclude a PHP service call (UrnService::build() lower-cases the trailing segments) with no screen of its own; asserted by PHPUnit
- **GIVEN** register slug `decidesk`, schema slug `meeting`, and uuid `1C1C970F-D50C-4943-8128-78999E240EEC`
- **WHEN** `build()` is called
- **THEN** the result MUST be `urn:nl-or:{instance}:decidesk:meeting:1c1c970f-d50c-4943-8128-78999e240eec` with all three trailing segments lower-cased
- **AND** the `{instance}` segment MUST equal the value returned by `getInstanceSlug()`

#### Scenario: Build for an object with incomplete identity returns null
@e2e exclude a PHP service call (UrnService::buildForObject() returns null on incomplete identity) with no screen of its own; asserted by PHPUnit
- **GIVEN** an `ObjectEntity` with a null or empty UUID, OR whose register/schema reference does not resolve to a slug
- **WHEN** `buildForObject()` is called
- **THEN** the method MUST return `null` rather than emitting a partial URN

#### Scenario: Instance slug honours config override then host then localhost
@e2e exclude a PHP service call (UrnService::getInstanceSlug() config, host, localhost fallback) with no screen of its own; asserted by PHPUnit
- **GIVEN** `openregister.urn_instance` is set to `My Stable ID`
- **WHEN** `getInstanceSlug()` is called
- **THEN** it MUST return the sanitised slug `my-stable-id`
- **AND** when the config value is empty it MUST fall back to the sanitised host of the base URL, and to `localhost` when no host can be derived

### Requirement: The shipped resolver MUST map URN↔URL in-memory for the local instance only

`UrnService` MUST provide in-memory, on-demand resolution between URNs and OpenRegister API URLs for the local instance. Cross-instance / federated resolution is explicitly out of scope of the shipped service and MUST return `null`. There is no `/api/urn/*` HTTP endpoint and no external `UrnMapping` table in the shipped surface.

- `parse(urn)` MUST return `['instance','register','schema','uuid']` only when the string matches the anchored RFC 8141 URN regex AND its NID equals `nl-or` AND the NSS has at least four colon-separated parts; otherwise it MUST return `null`.
- `resolveUrl(urn)` MUST return `null` when the URN does not parse, when its instance segment differs from the local `getInstanceSlug()`, or when the register/schema cannot be looked up; otherwise it MUST return the absolute API URL `/apps/openregister/api/objects/{register-slug}/{schema-slug}/{uuid}` (each path segment `rawurlencode`d) via `IURLGenerator`.
- `urnFromUrl(url)` MUST recognise the three URL shapes the Smart Picker `ObjectReferenceProvider` accepts — hash-routed (`#/registers/{id}/schemas/{id}/objects/{uuid}`), API (`/api/objects/{ref}/{ref}/{uuid}`), and direct (`/objects/{ref}/{ref}/{uuid}`) — resolve numeric ids or slugs to canonical slugs, and return the constructed URN, or `null` when the URL does not match or the register/schema does not resolve.
- `resolveBulk(urns)` MUST return a `{urn => url|null}` map preserving input order, skipping non-string / empty entries, by delegating each entry to `resolveUrl()`. The shipped method imposes no per-request URN cap.

#### Scenario: Parse rejects a foreign NID
@e2e exclude a PHP service call (UrnService::parse() returns null for a non nl-or NID) with no screen of its own; asserted by PHPUnit
- **GIVEN** a string `urn:isbn:0451450523`
- **WHEN** `parse()` is called
- **THEN** it MUST return `null` because the NID is not `nl-or`
- **AND** a well-formed `urn:nl-or:{instance}:{register}:{schema}:{uuid}` MUST parse into its four named parts

#### Scenario: Resolve a local URN to its API URL
@e2e exclude a PHP service call (UrnService::resolveUrl() builds the rawurlencoded API URL) with no screen of its own; asserted by PHPUnit
- **GIVEN** a URN whose instance segment equals the local instance slug and whose register/schema resolve
- **WHEN** `resolveUrl()` is called
- **THEN** the result MUST be the absolute `/apps/openregister/api/objects/{register}/{schema}/{uuid}` URL with `rawurlencode`d segments

#### Scenario: Cross-instance or unresolvable URN returns null
@e2e exclude a PHP service call (UrnService::resolveUrl() returns null cross-instance or unresolved) with no screen of its own; asserted by PHPUnit
- **GIVEN** a URN whose instance segment differs from the local instance slug, OR whose register/schema cannot be found
- **WHEN** `resolveUrl()` is called
- **THEN** it MUST return `null` (federation is out of scope for the shipped service)

#### Scenario: Reverse-resolve a Smart Picker URL
@e2e exclude a PHP service call (UrnService::urnFromUrl() on hash, API and direct URL shapes) with no screen of its own; asserted by PHPUnit
- **GIVEN** an OpenRegister object URL in the hash-routed, API, or direct shape
- **WHEN** `urnFromUrl()` is called and the register/schema resolve
- **THEN** the method MUST return the canonical `urn:nl-or:{instance}:{register-slug}:{schema-slug}:{uuid}` URN
- **AND** a non-OpenRegister URL MUST yield `null`

#### Scenario: Bulk resolve preserves order and maps misses to null
@e2e exclude a PHP service call (UrnService::resolveBulk() order, null misses, skipped non-strings) with no screen of its own; asserted by PHPUnit
- **GIVEN** a list mixing resolvable and unresolvable URNs plus a non-string entry
- **WHEN** `resolveBulk()` is called
- **THEN** the result MUST be a `{urn => url|null}` map where resolvable URNs map to their URL and unresolvable ones map to `null`
- **AND** the non-string / empty entry MUST be skipped (absent from the map)

### Requirement: A record keeps its URN when it moves to another register or schema

A record's URN SHALL be assigned once and MUST keep resolving to the record after it
moves to another register or schema. Resolving the URN the record had before the move
SHALL return the record at its new address.

#### Scenario: a moved record is still found by its URN
@e2e exclude an HTTP contract (pre-move URN resolves to the new URL on GET /api/urn/resolve) with no screen of its own; the API check is Newman's job

- **WHEN** a record is moved to another schema and a client resolves the URN it had before the move
- **THEN** the resolver returns the record's new URL, and the record keeps its uuid

## Current Implementation Status

**Not implemented.** No URN support exists in the codebase:

- No `urn` field on `ObjectEntity` (objects have `uuid`, `slug`, and `uri` fields but no `urn`)
- No URN generation logic or `UrnService`
- No URN resolution endpoint (`/api/urn/resolve`) or reverse endpoint (`/api/urn/reverse`)
- No URN mapping table or `UrnMapping` entity
- No URN property type in schema definitions
- No organisation-level URN configuration on registers (registers have `organisation` and `slug` fields that can serve as URN segments)
- No URN in `@self` metadata block (currently contains: `id`, `slug`, `name`, `description`, `uri`, `version`, `register`, `schema`, `source`)
- No URN in CloudEvent webhook payloads (current `CloudEventFormatter` includes object data but not URN)
- No URN-based search or lookup capability
- The only URN-like patterns in the codebase are unrelated (`urn:ietf:params:...` in JWT authentication)

**Existing infrastructure that supports implementation:**
- `ObjectEntity.uuid` — UUID generation already exists; URN would wrap the UUID with namespace segments
- `ObjectEntity.uri` — existing field that could hold the URN (or a new dedicated `urn` field)
- `ObjectEntity.slug` — existing slug field can serve as human-readable alias segment
- `Register.organisation` and `Register.slug` — existing fields that provide the organisation and component URN segments
- `Schema.slug` — existing field that provides the resource type URN segment
- `@self` metadata block — existing metadata structure in `ObjectEntity::getObjectArray()` at line 649
- `CloudEventFormatter` — existing webhook payload formatter that can be extended with URN
- `DeepLinkRegistryService` — existing URL resolution that can be combined with URN resolution
- `IURLGenerator` — Nextcloud URL generator for constructing the URL portion of URN-URL mappings
- `MagicMapper` — indexed lookup infrastructure for efficient URN queries

## Standards & References

- **RFC 8141** — Uniform Resource Names (URNs): Defines URN syntax (`urn:<NID>:<NSS>`), q-component for version qualifiers, r-component for resolution parameters. The OpenRegister URN uses the organisation as NID and `{system}:{component}:{resource}:{uuid}` as NSS.
- **RFC 3986** — Uniform Resource Identifier (URI) Generic Syntax: URNs are a subset of URIs. The reverse resolution (URL to URN) maps between the URI schemes.
- **RFC 2141** — URN Syntax (superseded by RFC 8141): Historical reference; RFC 8141 is the current standard.
- **NEN 3610** — Dutch geographic information standard: Uses URN-based identifiers for geo-objects (`NL.IMBAG.Pand.0599100000610021`). OpenRegister URN pattern is inspired by but not identical to NEN 3610 identifiers.
- **NL GOV API Design Rules (API-49)** — Stable identifiers for government resources: Recommends persistent URIs for government API resources. URNs provide the stability layer that API-49 requires.
- **VNG Common Ground** — Recommends URN-based resource identification for interoperability across municipal systems.
- **CloudEvents 1.0 Specification** — Event format used by OpenRegister webhooks. URNs SHOULD be included as the `subject` field of CloudEvents for cross-system event correlation.
- **OIN (Organisatie Identificatie Nummer)** — Dutch government organisation identifier (20-digit number). Used in PKIoverheid certificates and Digikoppeling.
- **RSIN (Rechtspersonen Samenwerkingsverbanden Informatienummer)** — Dutch legal entity identifier from the Handelsregister.
- **KVK (Kamer van Koophandel)** — Dutch Chamber of Commerce registration number (8-digit).
- **PURL (Persistent URL)** — Alternative approach to stable resource addressing; URNs provide stronger decoupling from transport protocol.

## Specificity Assessment

- **Specific enough to implement?** Yes — the URN pattern, segment sources, resolution API, and integration points are clearly defined.
- **Addressed in this enrichment:**
  - URN format: `urn:{register.organisation}:{system}:{register.slug}:{schema.slug}:{object.uuid}` with RFC 8141 character validation
  - URN storage: dedicated `urn` field on `ObjectEntity` (or computed from existing fields)
  - URN uniqueness: enforced at database level (unique index on `urn` column)
  - URN configuration: register-level metadata (organisation, system, custom component)
  - Mapping table schema: `UrnMapping` entity with `urn` (unique, indexed), `url`, `label`, `sourceSystem`, `metadata`, timestamps
  - Bulk resolution: `POST /api/urn/resolve` with max 100 URNs per request
  - Performance: indexed `urn` column, cached federated lookups, streamed exports
  - CloudEvent/webhook integration: URN in event `data` and `subject` fields
  - NL government identifiers: OIN, RSIN, KVK mapping to organisation segment
  - Versioning: RFC 8141 q-component for version-specific URN resolution
- **Open questions resolved:**
  - URN is stored as a dedicated column (not computed on-the-fly) for indexing and query performance
  - Federated resolution uses existing sync source configuration for peer discovery
  - URN pattern aligns with RFC 8141 using organisation slug as informal NID

## Nextcloud Integration Analysis

**Status**: Not yet implemented. No URN generation, resolution endpoints, mapping tables, or URN property types exist. Objects have `uuid`, `slug`, and `uri` fields but no `urn` field.

**Nextcloud Core Interfaces**:
- `IURLGenerator` (`OCP\IURLGenerator`): Use `linkToRouteAbsolute()` to generate the URL portion of URN-URL mappings. Ensures correct URLs regardless of reverse proxy, subdirectory installation, or domain changes.
- `ICapability` (`OCP\Capabilities\ICapability`): Expose URN support status, resolution endpoint paths, federation support, and configured namespace via `/ocs/v2.php/cloud/capabilities`.
- `IAppConfig` (`OCP\IAppConfig`): Store URN configuration (default organisation, default system name) as app-level config. Register-level URN overrides stored as register entity properties.
- `routes.php`: Register dedicated URN endpoints: `GET /api/urn/resolve`, `GET /api/urn/reverse`, `POST /api/urn/resolve` (bulk), `GET/POST/DELETE /api/urn/mappings`, `GET /api/urn/export`, `GET /api/urn/organisations`.
- `QueuedJob` (`OCP\BackgroundJob\QueuedJob`): Process bulk URN mapping imports asynchronously to avoid HTTP timeout.
- `ICacheFactory` (`OCP\ICacheFactory`): Cache federated URN resolution results with configurable TTL.

**Implementation Approach**:
1. **`UrnService`** — Core service with methods: `generateUrn(ObjectEntity, Register, Schema): string`, `resolveUrn(string): ?array`, `reverseResolve(string): ?string`, `bulkResolve(array): array`, `validateUrn(string): bool`. Parses URN segments to identify register, schema, and UUID. Uses `ObjectService` for existence verification.
2. **`ObjectEntity` extension** — Add `urn` field (string, nullable, indexed unique). Set in `ObjectService::saveObject()` at creation time by calling `UrnService::generateUrn()`. Include in `getObjectArray()` alongside existing `@self` fields.
3. **`UrnMapping` entity** — New Nextcloud Entity with Mapper for external URN-URL pairs. Table `oc_openregister_urn_mappings` with columns: `id`, `urn` (varchar 512, unique index), `url` (text), `label` (varchar 255), `source_system` (varchar 128), `metadata` (json), `created_at`, `updated_at`.
4. **`UrnController`** — Handles resolve, reverse, bulk resolve, mapping CRUD, export, and organisation lookup endpoints. Validates URN syntax against RFC 8141 before processing.
5. **`CloudEventFormatter` extension** — Add `urn` to event `data` payload and set CloudEvent `subject` to the object URN.
6. **Schema property type** — Add `urn` to the property type system. Validation checks RFC 8141 syntax. UI resolves URN references via `UrnService` for display.
7. **Register entity extension** — Add `urnOrganisation`, `urnSystem`, `urnComponent` fields (or store in existing metadata JSON). Provide defaults from `organisation` and `slug` fields.

**Dependencies on Existing OpenRegister Features**:
- `ObjectEntity` (`lib/Db/ObjectEntity.php`) — object model where URN is generated and stored; `@self` metadata block at `getObjectArray()`.
- `ObjectService` — object retrieval for URN resolution verification and save-time URN generation.
- `Register` entity (`lib/Db/Register.php`) — `organisation` and `slug` fields provide URN segments.
- `Schema` entity (`lib/Db/Schema.php`) — `slug` field provides the resource type URN segment.
- `CloudEventFormatter` (`lib/Service/Webhook/CloudEventFormatter.php`) — webhook payload formatter to extend with URN.
- `DeepLinkRegistryService` (`lib/Service/DeepLinkRegistryService.php`) — URL resolution for search results; URN provides the stable identifier while deep links provide the display URL.
- `MagicMapper` — indexed lookup for efficient URN queries via the search infrastructure.
- Schema property type system — extension point for the `urn` property type validation.
- `Source` entity and sync configuration — federation peer discovery for cross-instance URN resolution.
