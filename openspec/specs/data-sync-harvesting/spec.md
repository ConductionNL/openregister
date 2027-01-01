---
status: done
---

# data-sync-harvesting Specification

## Purpose


A robust, multi-source data synchronization and harvesting pipeline that pulls
data from external APIs (REST, OData, SOAP), file feeds, other OpenRegister
instances, and Dutch government base registrations into register schemas. The
pipeline follows CKAN's three-stage pattern (gather, fetch, import) with
per-record status tracking (`openregister_sync_records`), scheduled execution
via the `SyncDataJob` `TimedJob`, configurable conflict resolution, incremental
sync via last-modified / change-token checkpoints, encrypted credential storage,
and multi-tenant organisation isolation — reusing the existing `Source`,
`Mapping`, and `ObjectService` infrastructure. Conflict, scheduling, and
status-transition logic live in pure injectable services
(`SyncConflictResolver`, `SyncScheduleService`, `SyncRecordStatus`) and are
exhaustively unit-tested; transport is decoupled behind `SourceFetcherInterface`
(`RestApiSourceFetcher` is the built-in REST/OpenRegister transport).

## Requirements

### Requirement: The system MUST support configurable sync source definitions with connection details, authentication, and scheduling
Administrators MUST be able to define external data sources specifying the source type, endpoint URL or file path, authentication credentials, target register and schema, field mapping reference, sync schedule (cron expression or interval), and conflict resolution strategy. The `Source` entity (`lib/Db/Source.php`) MUST be extended with sync-specific fields: `syncEnabled` (boolean), `syncSchedule` (string, cron expression), `syncInterval` (integer, hours), `lastSyncDate` (datetime), `lastSyncStatus` (string: `success|partial|failed|running`), `authType` (string: `none|apikey|basic|oauth2|certificate`), `authConfig` (json, encrypted credentials), `mappingId` (integer, reference to `Mapping` entity), `conflictStrategy` (string: `source-wins|local-wins|newest-wins|manual`), and `deleteStrategy` (string: `soft-delete|hard-delete|ignore`). This mirrors the sync fields already present on the `Configuration` entity (`syncEnabled`, `syncInterval`, `lastSyncDate`).

#### Scenario: Define a REST API sync source for BAG addresses
@e2e exclude no screen exists yet for sync-source fields (URL, authentication, target, mapping, conflict and delete strategy) or a "Sync enabled" badge; the Sources form holds title, type, schedule and account only
- **GIVEN** the admin navigates to Sources management and creates a new sync source
- **WHEN** they configure:
  - Name: `BAG Adressen`
  - Type: `rest-api`
  - URL: `https://api.bag.kadaster.nl/v2/adressen`
  - Authentication: API key header (`X-Api-Key: <key>`)
  - Target register: `bag` (ID: 1), Target schema: `nummeraanduiding` (ID: 3)
  - Mapping: reference to Mapping entity `bag-address-mapping` (ID: 5)
  - Schedule: cron `0 2 * * *` (daily at 02:00)
  - Conflict strategy: `source-wins`
  - Delete strategy: `soft-delete`
- **THEN** the sync source MUST be persisted via `SourceMapper::insert()` with all sync fields populated
- **AND** a `SourceCreatedEvent` MUST be dispatched (per event-driven-architecture spec)
- **AND** the source MUST appear in the Sources list with a "Sync enabled" badge

#### Scenario: Define a CSV file sync source from Nextcloud Files
@e2e exclude no screen exists yet for a `csv-file` source (file path, delimiter, column mapping); the Sources type list has no such type
- **GIVEN** the admin creates a sync source of type `csv-file`
- **WHEN** they configure:
  - Name: `Productenlijst import`
  - File path: `/admin/files/imports/producten.csv` (Nextcloud Files path)
  - Delimiter: `;`, Encoding: `UTF-8`
  - Target schema: `producten`
  - Column mapping: `Productnaam -> title`, `Omschrijving -> description`, `Prijs -> price`
- **THEN** the system MUST validate that the CSV file exists and is readable
- **AND** the system MUST validate the column mapping against the target schema's property definitions
- **AND** unmapped required properties MUST generate a warning with option to set default values

#### Scenario: Define an OData sync source
@e2e exclude no screen exists yet for an `odata` source or its mapping proposal; the Sources type list has no such type
- **GIVEN** the admin creates a sync source of type `odata`
- **WHEN** they configure:
  - URL: `https://services.odata.org/V4/Northwind/Northwind.svc/Products`
  - Authentication: OAuth2 client credentials
  - Select fields: `ProductID,ProductName,UnitPrice`
  - Filter: `$filter=Discontinued eq false`
- **THEN** the system MUST validate the OData endpoint by issuing a `$metadata` request
- **AND** the system MUST auto-generate a field mapping proposal based on the OData entity type

#### Scenario: Define a SOAP/XML sync source
@e2e exclude no screen exists yet for a `soap` source (WSDL, operation, XPath mapping); the Sources type list has no such type
- **GIVEN** the admin creates a sync source of type `soap`
- **WHEN** they configure:
  - WSDL URL: `https://example.gov.nl/services/brp?wsdl`
  - Operation: `ZoekPersoon`
  - Authentication: certificate-based (mTLS)
  - XPath mapping: `//Persoon/BSN -> bsn`, `//Persoon/Naam/Voornaam -> firstName`
- **THEN** the system MUST parse the WSDL to validate the operation exists
- **AND** the XPath mappings MUST be validated against example response data

#### Scenario: Define a sync source for another OpenRegister instance (federation)
@e2e exclude no screen exists yet for an `openregister` federation source; validation calls an external remote instance
- **GIVEN** the admin creates a sync source of type `openregister`
- **WHEN** they configure:
  - URL: `https://other-instance.example.nl/index.php/apps/openregister/api`
  - Authentication: Basic Auth or API token
  - Source register: `publicaties` (remote), Target register: `publicaties` (local)
  - Source schema: `publicatie` (remote), Target schema: `publicatie` (local)
- **THEN** the system MUST validate connectivity by calling the remote instance's API
- **AND** the system MUST implement anti-loop protection (as in OpenCatalogi's `DirectoryService`) to prevent infinite sync cycles between instances

### Requirement: The sync pipeline MUST follow a three-stage pattern (gather, fetch, import) with per-record status tracking
Each sync execution MUST proceed through three sequential stages: (1) **Gather** -- connect to the source and collect a list of record identifiers to process; (2) **Fetch** -- retrieve the full data for each identified record and store raw fetched data; (3) **Import** -- map, validate, and persist each record into the target register/schema. Each record MUST be tracked individually with status: `new`, `changed`, `unchanged`, `error`, `skipped`. The pipeline MUST be implemented as a Nextcloud `QueuedJob` (like `WebhookDeliveryJob` and `HookRetryJob`) to enable background processing and resumability.

#### Scenario: Three-stage sync execution for a REST API source
@e2e exclude a background job (gather, fetch, import against an external REST API) with no screen of its own; asserted by PHPUnit
- **GIVEN** sync source `BAG Adressen` is triggered (manually or by schedule)
- **WHEN** the sync pipeline starts
- **THEN** Stage 1 (Gather): the system MUST query `GET /v2/adressen?page=1&pageSize=100` and paginate through all pages
  - **AND** store each record identifier (e.g., `nummeraanduidingIdentificatie`) in a `sync_records` tracking table
  - **AND** set each record status to `pending`
  - **AND** log: `"Gather complete: 2,450 records identified"`
- **THEN** Stage 2 (Fetch): for each pending record, the system MUST fetch the full record data
  - **AND** store the raw JSON response per record
  - **AND** update record status to `fetched` or `fetch_error`
- **THEN** Stage 3 (Import): for each fetched record, the system MUST:
  - Apply the configured `Mapping` entity's Twig transformation rules (reusing the existing `Mapping` infrastructure from `lib/Db/Mapping.php`)
  - Validate the mapped data against the target schema's JSON Schema definition
  - Create or update the corresponding `ObjectEntity` via `ObjectService::saveObject()`
  - Update record status to `imported`, `import_error`, or `unchanged`

#### Scenario: Resume after failure mid-pipeline
- **GIVEN** a sync execution failed during Stage 2 (Fetch) after fetching 500 of 1,000 records
- **WHEN** the administrator clicks "Resume" or the retry job fires
- **THEN** the system MUST resume from record 501 using the persisted `sync_records` tracking data
- **AND** already-fetched records (1-500) MUST NOT be re-fetched
- **AND** the sync execution log MUST show the original start time and the resume time

#### Scenario: Pipeline handles paginated API responses
@e2e exclude a background job rule (following pagination styles of an external API) with no screen of its own; asserted by PHPUnit
- **GIVEN** a REST API source returns paginated results with `next` link headers or `_links.next`
- **WHEN** the Gather stage runs
- **THEN** the system MUST follow pagination until all pages are exhausted
- **AND** support pagination styles: page-number (`?page=N`), offset-limit (`?offset=N&limit=M`), cursor-based (`?cursor=abc123`), and link-header (`Link: <url>; rel="next"`)
- **AND** respect rate limiting headers (`Retry-After`, `X-RateLimit-Remaining`)

#### Scenario: Pipeline processes records in configurable batch sizes
@e2e exclude a background job rule (batch size and memory release between batches) with no screen of its own; asserted by PHPUnit
- **GIVEN** a sync source with `batchSize: 50` configured
- **WHEN** the Fetch and Import stages process 2,450 records
- **THEN** records MUST be processed in batches of 50 using ReactPHP concurrent promises (as in `ImportService`)
- **AND** memory MUST be managed by clearing processed batch data between batches (following `ImportService::DEFAULT_CHUNK_SIZE` pattern)
- **AND** the system MUST log progress: `"Batch 3/49: 150 records processed"`

### Requirement: The system MUST support incremental sync using last-modified tracking or change tokens
The sync system MUST support delta synchronization to avoid re-fetching and re-processing unchanged records. Incremental sync MUST use source-specific mechanisms: `If-Modified-Since` headers (RFC 7232), `lastModified` query parameters, `deltaToken`/`skiptoken` (OData), or source-provided change feeds. The `Source` entity MUST persist the last successful sync checkpoint (timestamp, token, or cursor) for each source.

#### Scenario: Incremental sync with If-Modified-Since header
@e2e exclude a background job rule (If-Modified-Since sent to an external API, lastSyncDate update) with no screen of its own; asserted by PHPUnit
- **GIVEN** sync source `BAG Adressen` last synced successfully at `2026-03-14T02:00:00Z`
- **WHEN** a new sync starts
- **THEN** the Gather stage MUST send `If-Modified-Since: Sat, 14 Mar 2026 02:00:00 GMT` header
- **AND** the source API returns only 15 modified records (instead of 2,450 total)
- **AND** the sync report MUST show: `"Incremental sync: 15 changed, 2,435 unchanged (not fetched)"`
- **AND** upon completion, `lastSyncDate` MUST be updated to the current execution timestamp

#### Scenario: Incremental sync with source-side change token
@e2e exclude a background job rule (OData delta token persisted and replayed) with no screen of its own; asserted by PHPUnit
- **GIVEN** a sync source supports OData delta tokens
- **WHEN** the source returns `@odata.deltaLink` with token `abc123` at end of sync
- **THEN** the system MUST persist `abc123` as `lastSyncToken` on the Source entity
- **AND** the next Gather stage MUST use `?$deltatoken=abc123` to request only changes since the last sync

#### Scenario: Full resync forced by administrator
- **GIVEN** a sync source with incremental sync enabled and a valid `lastSyncDate`
- **WHEN** the administrator clicks "Full Resync" on the source
- **THEN** the system MUST ignore `lastSyncDate` and `lastSyncToken` for this execution
- **AND** all records MUST be gathered, fetched, and imported from scratch
- **AND** the `lastSyncDate` and `lastSyncToken` MUST be updated upon completion
- **AND** the sync report MUST indicate `"Full resync (manual override)"`

### Requirement: The system MUST support field mapping and transformation via the existing Mapping entity
Each sync source MUST reference a `Mapping` entity (`lib/Db/Mapping.php`) that defines how source fields map to target schema properties. Mappings MUST support Twig templating for value transformation, `unset` rules for removing unwanted fields, `cast` rules for type conversion, and `passThrough` mode for forwarding unmapped fields. This reuses the existing Twig mapping infrastructure rather than creating a parallel system.

#### Scenario: Direct field mapping with Twig templates
@e2e exclude a pure data rule (Twig mapping of a source record to an object) with no screen of its own; asserted by PHPUnit
- **GIVEN** a Mapping entity with rules:
  ```json
  {
    "mapping": {
      "street": "{{ source.openbareRuimteNaam }}",
      "houseNumber": "{{ source.huisnummer }}",
      "postalCode": "{{ source.postcode }}",
      "city": "{{ source.woonplaatsNaam }}"
    }
  }
  ```
- **WHEN** a source record `{"openbareRuimteNaam": "Kerkstraat", "huisnummer": 42, "postcode": "1234AB", "woonplaatsNaam": "Utrecht"}` is imported
- **THEN** the mapped object MUST be: `{"street": "Kerkstraat", "houseNumber": 42, "postalCode": "1234AB", "city": "Utrecht"}`

#### Scenario: Value transformation with Twig expressions
@e2e exclude a pure data rule (Twig expressions in a mapping) with no screen of its own; asserted by PHPUnit
- **GIVEN** a Mapping with transformation rules:
  ```json
  {
    "mapping": {
      "status": "{{ source.statusCode == 'A' ? 'actief' : (source.statusCode == 'I' ? 'inactief' : 'onbekend') }}",
      "fullAddress": "{{ source.straat }} {{ source.huisnummer }}, {{ source.postcode }} {{ source.plaats }}"
    }
  }
  ```
- **WHEN** a record with `statusCode: "A"` and address fields is imported
- **THEN** `status` MUST be `"actief"` and `fullAddress` MUST be the concatenated address string

#### Scenario: Type casting via Mapping cast rules
@e2e exclude a pure data rule (Mapping cast to float, integer, boolean) with no screen of its own; asserted by PHPUnit
- **GIVEN** a Mapping with `"cast": {"price": "float", "quantity": "integer", "isActive": "boolean"}`
- **WHEN** source data contains `{"price": "19.95", "quantity": "100", "isActive": "true"}`
- **THEN** the imported object MUST have `price` as float `19.95`, `quantity` as integer `100`, `isActive` as boolean `true`

#### Scenario: Auto-generate mapping proposal from source schema
- **GIVEN** a sync source of type `rest-api` with a discoverable schema (OpenAPI spec, JSON Schema, or OData metadata)
- **WHEN** the admin creates or edits the sync source
- **THEN** the system MUST offer to auto-generate a `Mapping` entity by matching source field names to target schema property names
- **AND** exact name matches MUST be mapped automatically, while fuzzy matches (e.g., `straatnaam` to `street`) MUST be suggested for manual confirmation

### Requirement: Sync MUST support create, update, and delete operations with configurable strategies
The import stage MUST determine whether each record is new (create), changed (update), or removed (delete) by comparing source data to existing register objects. Record matching MUST use a configurable identity field (external ID, UUID, or composite key). Delete handling MUST be configurable per source: `soft-delete` (set status to `inactive`), `hard-delete` (remove from register), or `ignore` (leave orphaned records).

#### Scenario: Create new objects from sync
@e2e exclude a background job (import creates objects with _sourceId and dispatches ObjectCreatedEvent) with no screen of its own; asserted by PHPUnit
- **GIVEN** 10 source records with external IDs that do not match any existing object's `_sourceId` field
- **WHEN** the Import stage processes these records
- **THEN** 10 new `ObjectEntity` instances MUST be created via `ObjectService::saveObject()`
- **AND** each object MUST store the external ID in metadata field `_sourceId` and source reference in `_syncSourceId`
- **AND** 10 `ObjectCreatedEvent` events MUST be dispatched (per event-driven-architecture spec)

#### Scenario: Update existing objects with change detection
@e2e exclude a background job (content-hash change detection and ObjectUpdatedEvent on import) with no screen of its own; asserted by PHPUnit
- **GIVEN** source record `addr-1` has field `woonplaatsNaam` changed from `"Utrecht"` to `"Amersfoort"` since last sync
- **AND** the register has an object with `_sourceId: "addr-1"`
- **WHEN** the Import stage processes this record
- **THEN** a content hash comparison MUST detect the change
- **AND** the existing object MUST be updated with the new mapped data
- **AND** the audit trail MUST record the update with actor `system/sync/<source-uuid>`
- **AND** an `ObjectUpdatedEvent` MUST be dispatched with both old and new state

#### Scenario: Detect and handle deleted source records (soft-delete)
@e2e exclude a background job rule (soft-delete of records absent from the gather) with no screen of its own; asserted by PHPUnit
- **GIVEN** sync source configured with `deleteStrategy: "soft-delete"`
- **AND** source record `addr-5` existed in the previous sync but is absent from the current Gather results
- **WHEN** the Import stage completes
- **THEN** the object with `_sourceId: "addr-5"` MUST have its `status` set to `inactive`
- **AND** the audit trail MUST record: `"Soft-deleted by sync: source record no longer present"`
- **AND** the sync report MUST list `addr-5` under "Deleted records"

#### Scenario: Skip unchanged records
@e2e exclude a background job rule (identical content hash skips the update and event) with no screen of its own; asserted by PHPUnit
- **GIVEN** source record `addr-2` has identical content hash to the last synced version
- **WHEN** the Import stage processes this record
- **THEN** no update MUST be performed
- **AND** the record status MUST be set to `unchanged`
- **AND** no `ObjectUpdatedEvent` MUST be dispatched
- **AND** the sync report MUST count this record as "unchanged/skipped"

### Requirement: Sync MUST support conflict resolution with configurable strategies
When both the source and local register have modified the same record since the last sync, the system MUST detect the conflict and apply the configured resolution strategy. Strategies MUST include: `source-wins` (overwrite local changes), `local-wins` (keep local changes, skip source update), `newest-wins` (compare timestamps, keep the most recent), and `manual` (flag for administrator review).

#### Scenario: Source-wins conflict resolution
@e2e exclude a background job rule (source-wins overwrites local changes on import) with no screen of its own; asserted by PHPUnit
- **GIVEN** sync source configured with `conflictStrategy: "source-wins"`
- **AND** object `addr-1` was modified locally at `2026-03-18T10:00:00Z` and in the source at `2026-03-18T08:00:00Z`
- **WHEN** the Import stage detects both sides have changed since last sync
- **THEN** the source data MUST overwrite the local changes
- **AND** the audit trail MUST record: `"Conflict resolved: source-wins (local changes overwritten)"`

#### Scenario: Manual conflict resolution queue
@e2e exclude no screen exists yet for a conflict resolution queue in OpenRegister; the review screen belongs to the consuming app
- **GIVEN** sync source configured with `conflictStrategy: "manual"`
- **AND** 3 records have conflicts detected during import
- **WHEN** the Import stage encounters these conflicts
- **THEN** the 3 records MUST be flagged with status `conflict` in the sync tracking table
- **AND** an admin notification MUST be sent via Nextcloud's notification system
- **AND** the admin MUST be able to view a conflict resolution UI showing local vs. source data side-by-side
- **AND** the admin MUST be able to choose per-record: accept source, keep local, or manually merge

#### Scenario: Newest-wins with timestamp comparison
@e2e exclude a pure data rule (newest-wins timestamp comparison) with no screen of its own; asserted by PHPUnit
- **GIVEN** sync source configured with `conflictStrategy: "newest-wins"`
- **AND** local modification at `2026-03-18T14:00:00Z`, source modification at `2026-03-18T16:00:00Z`
- **WHEN** the Import stage detects the conflict
- **THEN** the source version MUST win because `16:00 > 14:00`
- **AND** the audit trail MUST record: `"Conflict resolved: newest-wins (source: 2026-03-18T16:00:00Z > local: 2026-03-18T14:00:00Z)"`

### Requirement: Sync executions MUST produce detailed monitoring reports and maintain execution history
Each sync execution MUST produce a comprehensive execution report and all reports MUST be persisted for historical review. The system MUST expose sync status via the API and the admin UI. This mirrors the pattern already established by `SyncConfigurationsJob` which tracks `synced`, `skipped`, and `failed` counts and updates `lastSyncDate` and status on the `Configuration` entity.

#### Scenario: View sync execution report after completion
- **GIVEN** a sync execution for source `BAG Adressen` has completed
- **WHEN** the admin views the execution report
- **THEN** the report MUST show:
  - Execution ID, source name, source UUID
  - Start time, end time, duration
  - Status: `success`, `partial` (some records failed), or `failed`
  - Sync type: `incremental` or `full`
  - Stage timings: gather duration, fetch duration, import duration
  - Record counts: gathered, fetched, imported, created, updated, unchanged, deleted, errored, skipped
  - Error details: for each failed record, the record identifier, stage of failure, and error message
  - Bytes transferred, API calls made

#### Scenario: View sync execution history with trend analysis
- **GIVEN** source `BAG Adressen` has 30 sync execution reports over the past month
- **WHEN** the admin views the sync history
- **THEN** the system MUST display a chronological list with status icons (green/yellow/red)
- **AND** show trend metrics: average duration, average record count, error rate trend
- **AND** allow filtering by status (`success`, `partial`, `failed`) and date range

#### Scenario: Real-time sync progress monitoring
- **GIVEN** a sync execution is currently running for source `BAG Adressen`
- **WHEN** the admin views the source details
- **THEN** the UI MUST show real-time progress: `"Stage 2/3 (Fetch): 1,200/2,450 records (49%)"`
- **AND** estimated time remaining based on current processing rate
- **AND** a "Cancel" button MUST be available to abort the running sync

#### Scenario: API endpoint for sync status
@e2e exclude an HTTP contract (GET /api/sources/{id}/sync-status for external monitoring) with no screen of its own; asserted by Newman
- **GIVEN** an external monitoring system needs to check sync health
- **WHEN** it calls `GET /api/sources/{id}/sync-status`
- **THEN** the API MUST return: `{"status": "success", "lastSyncDate": "2026-03-19T02:15:00Z", "recordsProcessed": 2450, "nextScheduledRun": "2026-03-20T02:00:00Z"}`

### Requirement: The system MUST handle errors gracefully with partial failure support and automatic retry
Individual record failures during any pipeline stage MUST NOT abort the entire sync execution. Failed records MUST be logged with error details and retried according to a configurable retry policy. The retry mechanism MUST follow the pattern established by `HookRetryJob` (`lib/BackgroundJob/HookRetryJob.php`) which uses Nextcloud's `IJobList` for queued retry jobs with exponential backoff.

#### Scenario: Partial failure during import with continuation
@e2e exclude a background job rule (failed records marked import_error, run ends partial) with no screen of its own; asserted by PHPUnit
- **GIVEN** 2,450 records are being imported
- **AND** records at positions 150, 800, and 2,100 fail schema validation
- **WHEN** the Import stage processes all records
- **THEN** 2,447 records MUST be successfully imported
- **AND** 3 records MUST be marked as `import_error` with validation error details
- **AND** the overall sync status MUST be `partial` (not `failed`)
- **AND** the sync report MUST list the 3 failed records with actionable error messages

#### Scenario: Automatic retry with exponential backoff
@e2e exclude a background job (retry scheduling with exponential backoff) with no screen of its own; asserted by PHPUnit
- **GIVEN** a sync source configured with `retryPolicy: {"maxRetries": 3, "backoffMultiplier": 2, "initialDelay": 60}`
- **AND** a record fails during Fetch due to a transient HTTP 503 error
- **WHEN** the retry policy is applied
- **THEN** retry 1 MUST be scheduled after 60 seconds
- **AND** retry 2 MUST be scheduled after 120 seconds (60 * 2)
- **AND** retry 3 MUST be scheduled after 240 seconds (60 * 2 * 2)
- **AND** if all 3 retries fail, the record MUST be marked as `permanent_error`

#### Scenario: Source API completely unavailable
@e2e exclude a background job against an external system (HTTP 500 from the source fails the run) with no screen of its own; asserted by PHPUnit
- **GIVEN** the source API returns HTTP 500 for all requests during the Gather stage
- **WHEN** the system attempts to start the sync
- **THEN** the sync MUST fail immediately with status `failed` and reason `"Source API unavailable: HTTP 500"`
- **AND** the system MUST NOT attempt Fetch or Import stages
- **AND** the next scheduled sync MUST still run at the configured time

### Requirement: Authentication credentials for external sources MUST be stored securely
Sync source authentication credentials MUST be stored encrypted in the database, never logged in plaintext, and accessible only to administrators. The system MUST support multiple authentication methods: none, API key (header or query parameter), HTTP Basic, OAuth2 (client credentials, authorization code), and mutual TLS (certificate-based).

#### Scenario: Store API key credentials encrypted
@e2e exclude a storage and security property (API key encrypted at rest, masked in the API, never logged) with no screen of its own; no screen exists yet for source credentials
- **GIVEN** the admin configures a sync source with API key authentication
- **WHEN** they enter the API key `sk_live_abc123xyz789`
- **THEN** the key MUST be encrypted using Nextcloud's `ICredentialsManager` or `ICrypto` before database storage
- **AND** the API response for the source MUST mask the key as `sk_live_***789`
- **AND** server logs MUST never contain the plaintext key

#### Scenario: OAuth2 client credentials flow
@e2e exclude an external system (OAuth2 token endpoint, token caching and refresh) with no screen of its own; asserted by PHPUnit
- **GIVEN** a sync source configured with OAuth2 authentication
- **WHEN** the sync pipeline starts
- **THEN** the system MUST first obtain an access token from the configured token endpoint using client credentials
- **AND** cache the access token until expiry (respecting `expires_in`)
- **AND** use the bearer token for all Gather and Fetch API calls
- **AND** automatically refresh the token if a 401 response is received mid-sync

#### Scenario: Credential rotation without sync disruption
@e2e exclude a timing property of a running background sync; no screen exists yet for source credentials
- **GIVEN** an admin updates the API key for sync source `BAG Adressen`
- **WHEN** a sync is currently running with the old key
- **THEN** the running sync MUST complete with the old key
- **AND** the next sync MUST use the new key
- **AND** the credential change MUST be recorded in the audit trail

### Requirement: Imported data MUST be validated against the target schema before persistence
Every record entering the Import stage MUST be validated against the target schema's JSON Schema definition before being persisted. Validation MUST cover: required properties, type constraints, format validators (email, URI, date), enum restrictions, string length limits, and numeric ranges. This reuses the existing schema validation infrastructure in `ObjectService::saveObject()`.

#### Scenario: Valid record passes schema validation
@e2e exclude a server-side validation rule (mapped sync record against the target schema) with no screen of its own; asserted by PHPUnit
- **GIVEN** target schema `nummeraanduiding` requires properties `identificatie` (string, 16 chars), `postcode` (pattern: `^\d{4}[A-Z]{2}$`), and `huisnummer` (integer, min: 1)
- **WHEN** a mapped record `{"identificatie": "0307200000012345", "postcode": "3511AB", "huisnummer": 42}` is validated
- **THEN** validation MUST pass and the record MUST be persisted

#### Scenario: Invalid record fails validation with detailed errors
@e2e exclude a server-side validation rule (sync record marked import_error with validation messages) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same schema requirements
- **WHEN** a mapped record `{"identificatie": "short", "postcode": "invalid", "huisnummer": -1}` is validated
- **THEN** validation MUST fail with errors:
  - `"identificatie: String length 5 is less than minimum 16"`
  - `"postcode: 'invalid' does not match pattern ^\d{4}[A-Z]{2}$"`
  - `"huisnummer: -1 is less than minimum 1"`
- **AND** the record MUST be marked as `import_error` with these validation messages

#### Scenario: Validation mode configurable (strict vs. lenient)
@e2e exclude a server-side validation rule (lenient mode imports with warnings) with no screen of its own; asserted by PHPUnit
- **GIVEN** a sync source with `validationMode: "lenient"`
- **WHEN** a record has a non-required property with an invalid format
- **THEN** the system MUST log a warning but still import the record with the invalid value
- **AND** the sync report MUST flag these as "imported with warnings"

### Requirement: The system MUST maintain a complete sync audit trail integrated with the existing audit system
All sync operations MUST be recorded in the audit trail with the sync source as the actor. Audit entries MUST distinguish sync-originated changes from user-originated changes. The audit trail MUST support tracing any object back to its sync source and the specific sync execution that created or last modified it.

#### Scenario: Audit trail for sync-created objects
- **GIVEN** a sync execution creates 50 new objects
- **WHEN** an administrator views the audit trail for one of these objects
- **THEN** the creation entry MUST show:
  - Actor: `system/sync/bag-adressen` (source UUID)
  - Action: `created`
  - Sync execution ID reference
  - Source record identifier (`_sourceId`)
- **AND** the object's metadata MUST contain `_syncSourceId`, `_sourceId`, `_lastSyncExecutionId`, and `_lastSyncDate`

#### Scenario: Audit trail distinguishes sync vs. manual changes
@e2e exclude a background job against an external source (sync actor recorded on the audit trail) with no screen of its own; asserted by PHPUnit
- **GIVEN** object `addr-1` was created by sync and later manually edited by user `admin`
- **WHEN** the next sync updates `addr-1` (source-wins conflict resolution)
- **THEN** the audit trail MUST show three entries:
  1. Created by `system/sync/bag-adressen` (sync execution #1)
  2. Updated by `admin` (manual edit)
  3. Updated by `system/sync/bag-adressen` (sync execution #2, conflict: source-wins, local changes overwritten)

#### Scenario: Bulk audit trail query for sync execution
@e2e exclude an HTTP contract (GET /api/audit-trail?syncExecutionId= filtering) with no screen of its own; asserted by Newman
- **GIVEN** sync execution #42 processed 2,450 records
- **WHEN** the admin queries `GET /api/audit-trail?syncExecutionId=42`
- **THEN** the API MUST return all audit entries created during that execution
- **AND** support filtering by action (`created`, `updated`, `deleted`) and status (`success`, `error`)

### Requirement: The system MUST support bi-directional sync for federated OpenRegister instances
For sync sources of type `openregister` (instance-to-instance federation), the system MUST support pushing local changes back to the source instance. Bi-directional sync MUST implement anti-loop detection (as in OpenCatalogi's `DirectoryService` which uses broadcast headers to prevent infinite sync cycles) and conflict resolution.

#### Scenario: Push local changes to remote OpenRegister instance
@e2e exclude an external system (outbound push to a remote instance with X-OpenRegister-Sync-Origin) with no screen of its own; asserted by PHPUnit
- **GIVEN** a bi-directional sync source connecting local and remote OpenRegister instances
- **AND** a local object `pub-1` is modified by a local user
- **WHEN** the next outbound sync runs
- **THEN** the system MUST push the updated object to the remote instance via its API
- **AND** the push request MUST include an `X-OpenRegister-Sync-Origin: <local-instance-id>` header
- **AND** the remote instance MUST recognize this header and skip re-syncing the change back (anti-loop)

#### Scenario: Anti-loop protection prevents infinite sync cycles
@e2e exclude an HTTP contract between two instances (X-OpenRegister-Sync-Origin anti-loop) with no screen of its own; asserted by PHPUnit
- **GIVEN** Instance A syncs with Instance B, and Instance B syncs with Instance A
- **WHEN** a record is modified on Instance A and synced to Instance B
- **THEN** Instance B MUST detect the `X-OpenRegister-Sync-Origin` header matching Instance A
- **AND** Instance B MUST NOT re-sync this change back to Instance A
- **AND** the sync log on Instance B MUST record: `"Skipped re-sync to origin instance A"`

#### Scenario: Federation with schema version mismatch
@e2e exclude a background job rule against an external remote instance (schema version mismatch warning) with no screen of its own; asserted by PHPUnit
- **GIVEN** local schema `publicatie` is at version `2.1.0` and remote schema is at version `1.5.0`
- **WHEN** the sync attempts to pull remote records
- **THEN** the system MUST detect the schema version mismatch
- **AND** apply backward-compatible mapping if the major version matches (2.x to 1.x = breaking, warning)
- **AND** log a warning: `"Schema version mismatch: remote 1.5.0, local 2.1.0 — some fields may not map correctly"`

### Requirement: The system MUST support webhook-triggered and event-triggered sync in addition to scheduled sync
Beyond cron-based scheduling, sync MUST be triggerable by inbound webhooks (push-based sync) and by events from the event-driven-architecture. This enables real-time data propagation when sources support webhook notifications. The webhook endpoint MUST validate incoming payloads using HMAC signatures or shared secrets.

#### Scenario: Webhook-triggered sync from external source
@e2e exclude an HTTP contract (HMAC-signed POST /api/sources/{id}/webhook from an external system) with no screen of its own; asserted by PHPUnit
- **GIVEN** sync source `BAG Adressen` has a webhook endpoint registered: `POST /api/sources/{id}/webhook`
- **WHEN** the BAG API sends a webhook notification: `{"event": "record.updated", "id": "0307200000012345"}`
- **THEN** the system MUST validate the webhook signature using the configured HMAC secret
- **AND** trigger a targeted sync for only the changed record (not a full sync)
- **AND** the single record MUST go through the full fetch-and-import pipeline

#### Scenario: Event-triggered sync when related data changes
@e2e exclude a background event listener (ObjectUpdatedEvent triggers a targeted external sync) with no screen of its own; asserted by PHPUnit
- **GIVEN** a workflow is configured to trigger sync source `HR Bedrijven` when a `klant` object's `kvkNummer` is updated
- **WHEN** the `ObjectUpdatedEvent` fires for the klant object with changed `kvkNummer`
- **THEN** the system MUST trigger a targeted sync from the KvK API for the specific company
- **AND** update the related `bedrijf` object in the register with fresh data from the HR API

#### Scenario: Manual one-click sync trigger
@e2e exclude covered in part by tests/Unit/Controller/SourcesControllerHarvestFlowTest.php::testSyncNowOnAFlowSourceStartsTheManualTriggerAndReturnsTheRunId (phpunit: `POST /api/sources/{id}/sync` starts the source's flow through its manual trigger and answers 202 with the run id) and tests/Unit/Service/Sync/SourceHarvestFlowTest.php::testTheGraphIsScheduleAndManualIntoTheHarvestIntoEnd (phpunit: the manual and the schedule trigger feed the same harvest node, so a manual run takes the same pipeline). Not asserted: a `QueuedJob` (the run is a flow run instead) and the redirect to the monitoring view, which is screen behaviour
- **GIVEN** the admin views sync source `BAG Adressen` in the admin UI
- **WHEN** they click the "Sync Now" button
- **THEN** the system MUST immediately queue a sync execution as a `QueuedJob`
- **AND** redirect the admin to the execution monitoring view
- **AND** the manual trigger MUST respect the same pipeline stages and error handling as scheduled syncs

### Requirement: Sync performance MUST be optimized with configurable batch sizes, throttling, and concurrency limits
The sync pipeline MUST provide performance controls to prevent overloading source APIs, the local database, or available memory. Controls MUST include: batch size (records per processing chunk), concurrency limit (parallel fetch/import operations), throttle delay (milliseconds between API calls), maximum records per execution, and timeout per record. These settings follow the patterns established in `ImportService` (`DEFAULT_CHUNK_SIZE = 5`, `MINIMAL_CHUNK_SIZE = 2`, `MAX_CONCURRENT_OPERATIONS`).

#### Scenario: Throttled API access to respect rate limits
@e2e exclude a timing property (throttle delay and rate-limit pause against an external API) with no screen of its own; asserted by PHPUnit
- **GIVEN** sync source configured with `throttleDelay: 200` (milliseconds between API calls)
- **AND** the source API returns `X-RateLimit-Remaining: 10` and `X-RateLimit-Reset: 1679788800`
- **WHEN** the Fetch stage makes API calls
- **THEN** the system MUST wait at least 200ms between consecutive API calls
- **AND** when `X-RateLimit-Remaining` drops below 5, the system MUST pause until the reset time
- **AND** the sync report MUST include total wait time due to throttling

#### Scenario: Memory-bounded batch processing
@e2e exclude a background job rule (batch size, concurrency and memory bound) with no screen of its own; asserted by PHPUnit
- **GIVEN** sync source configured with `batchSize: 25` and `maxConcurrency: 5`
- **WHEN** processing 2,450 records in the Import stage
- **THEN** records MUST be processed in batches of 25
- **AND** within each batch, at most 5 records MUST be processed concurrently using ReactPHP promises
- **AND** each completed batch MUST free its memory before the next batch starts
- **AND** PHP memory usage MUST stay below the configured `memory_limit`

#### Scenario: Maximum records limit prevents runaway syncs
@e2e exclude a background job rule (maxRecordsPerExecution cap and persisted cursor) with no screen of its own; asserted by PHPUnit
- **GIVEN** sync source configured with `maxRecordsPerExecution: 10000`
- **WHEN** the Gather stage identifies 50,000 records
- **THEN** the system MUST process only the first 10,000 records in this execution
- **AND** log: `"Record limit reached: 10,000/50,000. Remaining records will be processed in the next execution."`
- **AND** persist a cursor/offset so the next execution continues from record 10,001

### Requirement: Sync MUST respect multi-tenant organisation isolation
In a multi-tenant OpenRegister deployment, sync sources and their imported data MUST be scoped to the owning organisation. The `Source` entity already has an `organisation` field enforced by `MultiTenancyTrait` in `SourceMapper`. Sync operations MUST inherit this isolation: a source owned by Organisation A MUST only create/update objects visible to Organisation A.

#### Scenario: Sync creates objects within the source's organisation scope
- **GIVEN** sync source `BAG Adressen` belongs to organisation `gemeente-utrecht` (UUID: `org-123`)
- **WHEN** the Import stage creates new objects
- **THEN** all created objects MUST have their `organisation` field set to `org-123`
- **AND** objects MUST be visible only to users who are members of `gemeente-utrecht`
- **AND** the sync execution itself MUST be logged under `gemeente-utrecht`

#### Scenario: Organisation admin can only manage their own sync sources
@e2e exclude an HTTP contract (GET /api/sources scoped per organisation, 403 on syncing another organisation's source) with no screen of its own; asserted by Newman
- **GIVEN** user `admin-utrecht` is an admin of organisation `gemeente-utrecht`
- **AND** user `admin-amsterdam` is an admin of organisation `gemeente-amsterdam`
- **WHEN** `admin-utrecht` lists sync sources via `GET /api/sources`
- **THEN** only sources belonging to `gemeente-utrecht` MUST be returned (enforced by `SourceMapper::applyOrganisationFilter()`)
- **AND** attempting to trigger sync for a source owned by `gemeente-amsterdam` MUST return HTTP 403

#### Scenario: Cross-organisation sync via shared registers
- **GIVEN** a register `landelijke-producten` is shared across organisations
- **AND** a sync source owned by `gemeente-utrecht` imports into this shared register
- **WHEN** objects are created by the sync
- **THEN** objects MUST be visible to all organisations that have access to the shared register
- **AND** the objects MUST still track their sync source origin (`_syncSourceId`) for audit purposes

### Requirement: Scheduled sync MUST use Nextcloud's BackgroundJob infrastructure with configurable intervals
A source WITHOUT a harvest flow MUST keep being scheduled by the `SyncDataJob` TimedJob (following the pattern of `SyncConfigurationsJob`, which runs hourly and checks each configuration's `syncInterval`), so an upgrade stops no existing harvest. `SyncDataJob` MUST skip every source that has a `flowId`; such a source is scheduled only by its flow's schedule trigger (REQ-HAF-005). The job MUST log one warning per run naming the sources still on it. The scheduler MUST handle overlapping executions by skipping a run if the previous execution is still in progress.

#### Scenario: Cron-based scheduling with interval check
@e2e exclude a background job (SyncDataJob interval check queues due sources) with no screen of its own; asserted by PHPUnit
- **GIVEN** sync source `BAG Adressen` configured with `syncInterval: 24` (hours), `syncEnabled: true` and no `flowId`
- **AND** `lastSyncDate` is `2026-03-18T02:00:00Z`
- **WHEN** the `SyncDataJob` TimedJob runs at `2026-03-19T02:00:00Z` (24 hours later)
- **THEN** the system MUST determine the source is due for sync (`hoursPassed >= syncInterval`)
- **AND** queue a sync execution for this source

#### Scenario: Skip execution if previous sync still running
@e2e exclude a background job (SyncDataJob skips a source whose run is still running) with no screen of its own; asserted by PHPUnit
- **GIVEN** sync source `BAG Adressen` has a running sync execution (status: `running`)
- **WHEN** the scheduler checks if a new sync should start
- **THEN** the system MUST skip this source with log: `"Skipping BAG Adressen: previous sync still running (started 2026-03-19T02:00:00Z)"`
- **AND** NOT queue a new execution

#### Scenario: Multiple sources with independent schedules
@e2e exclude a background job (SyncDataJob evaluates each source's own interval) with no screen of its own; asserted by PHPUnit
- **GIVEN** three sync sources:
  - `BAG Adressen`: every 24 hours
  - `KvK Bedrijven`: every 6 hours
  - `Productenlijst CSV`: every 1 hour
- **WHEN** the master `SyncDataJob` runs hourly
- **THEN** each source MUST be independently evaluated against its own `syncInterval` and `lastSyncDate`
- **AND** only due sources MUST be queued for execution

#### Scenario: A source with a flow is left to the flow engine
- **GIVEN** sync source `DCAT feed` has a `flowId` and `syncInterval: 1`
- **WHEN** the `SyncDataJob` TimedJob runs
- **THEN** the job MUST NOT harvest `DCAT feed`
- **AND** the source's harvest MUST run only when its flow's schedule or manual trigger fires
- @e2e exclude {background job selection; covered by a SyncDataJob unit test}

### Requirement: Harvest HTTP calls are time-bounded

Every outbound HTTP request in the harvest/sync pipeline SHALL set a connect
timeout and a read timeout. A slow or unresponsive upstream SHALL fail the fetch
within the timeout and SHALL NOT stall the harvest job indefinitely.

#### Scenario: Dead upstream fails fast
@e2e exclude a timing property (connect and read timeouts against an unresponsive external upstream) with no screen of its own; asserted by PHPUnit

- **WHEN** a harvest source does not respond
- **THEN** the request fails within the configured timeout and the job continues
  or ends cleanly

### Requirement: No per-record refetch when the collection carries bodies

The harvest pipeline SHALL use full item bodies directly when the collection
endpoint already returns them, and SHALL NOT issue a per-id fetch for each such
record.

#### Scenario: Full-body collection avoids N+1
@e2e exclude a background job rule (no per-id fetch when the collection carries full bodies) with no screen of its own; asserted by PHPUnit

- **WHEN** the collection endpoint returns complete item bodies
- **THEN** no additional per-id request is made for those items

### Requirement: Records are fetched with bounded concurrency

The harvest pipeline SHALL fetch records with bounded concurrency rather than one
strictly serial request at a time, while respecting upstream rate limits.

#### Scenario: Many records fetched concurrently within a window
@e2e exclude a timing property (bounded fetch concurrency, Retry-After honoured) with no screen of its own; asserted by PHPUnit

- **WHEN** a source has many records requiring per-id fetches
- **THEN** requests run with bounded concurrency
- **AND** upstream rate-limit signals (e.g. 429/Retry-After) are honoured

### Requirement: An app registers a fetcher for its own source type (REQ-HAF-001)

OpenRegister SHALL dispatch `RegisterSourceFetchersEvent` once, when the fetcher registry is first built, and SHALL register its own `RestApiSourceFetcher` through the same event. A fetcher MUST declare a type, a display name and a JSON Schema for its source config. An app's type MUST be namespaced `<appid>.<protocol>`. A second fetcher for a type already registered SHALL be refused: the registry logs an error naming both classes and keeps the first. `GET /api/sources/types` SHALL list every registered type with its display name, owning app and config schema. Saving a source whose `config` fails its fetcher's schema SHALL be refused with HTTP 422 naming the field.

#### Scenario: an app's fetcher appears in the type list

- **GIVEN** opencatalogi listens for `RegisterSourceFetchersEvent` and registers a fetcher of type `opencatalogi.dcat-jsonld`
- **WHEN** an administrator calls `GET /api/sources/types`
- **THEN** the list MUST hold `rest-api` and `opencatalogi.dcat-jsonld`, each with its display name, owning app and config schema
- @e2e exclude {API-only; covered by a unit test on the registry and the Newman collection}

#### Scenario: a duplicate type is refused, not swapped

- **GIVEN** a fetcher of type `opencatalogi.dcat-jsonld` is registered
- **WHEN** another class registers the same type
- **THEN** the registry MUST keep the first fetcher
- **AND** an error naming both classes MUST be logged
- @e2e exclude {registry-internal; covered by a unit test}

#### Scenario: a source whose fetcher is gone is kept and refused at run time
@e2e exclude a background job rule (run ends failed with fetcher-missing, source kept) with no screen of its own; asserted by PHPUnit

- **GIVEN** a source of type `opencatalogi.dcat-jsonld` and opencatalogi is disabled
- **WHEN** the source's harvest runs
- **THEN** the run MUST end `failed` with reason `fetcher-missing`
- **AND** the source and its sync records MUST remain

### Requirement: A fetcher may return whole items from one document (REQ-HAF-002)

A fetcher that implements `IBatchSourceFetcher` SHALL return a batch of external id to raw payload, a `complete` flag, a checkpoint and per-item errors in one call. The pipeline SHALL NOT issue a per-id fetch for items a batch carries. A batch is `complete` only when the fetcher read the whole source without a failed page and without hitting `maxItemsPerRun`.

#### Scenario: a catalogue document is harvested in one fetch
@e2e exclude a background job rule (batch fetcher, no per-item request) with no screen of its own; asserted by PHPUnit

- **GIVEN** a source of a batch fetcher type whose document holds three items
- **WHEN** the harvest runs
- **THEN** the pipeline MUST make no per-item request
- **AND** three sync records MUST be written for this run

### Requirement: A source carries its app, its config and its acting identity (REQ-HAF-003)

A source SHALL carry `application`, `config`, `runAs`, `schedule`, `flowId` (read only), `identityProperty`, `protectedFields`, `provenance`, `conflictRules` and `maxItemsPerRun` (default 1000, maximum 10000). A source with a `schedule` and no `runAs` SHALL be refused with HTTP 422 naming `runAs`; no identity SHALL be filled in on the caller's behalf. Every new column SHALL be nullable, so an existing source behaves as before until one of them is set.

#### Scenario: a schedule without an acting identity is refused

- **GIVEN** an administrator edits a source
- **WHEN** they save it with `schedule: "0 3 * * *"` and no `runAs`
- **THEN** the save MUST fail with HTTP 422 naming `runAs`
- **AND** no flow MUST be written
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\TriggerNodesTest::testAScheduleTriggerWithoutAnActingIdentityIsRefused

### Requirement: A harvest runs as a node in a flow (REQ-HAF-004)

OpenRegister SHALL provide the flow node `openregister.harvest-source` with one config field, `sourceId`. One firing SHALL load the source, take a per-source lock, run gather, fetch and import under the run's acting identity, update the source's last-sync fields, and emit one item: the run summary (status `success`, `partial`, `failed` or `skipped`; counts for created, updated, unchanged, conflict, shadowed, rejected, tombstoned and errors; `complete`; at most 100 errors with external id and message). A firing that finds the source disabled, its fetcher missing or its mapping missing SHALL end `failed` with that reason. A firing that finds the lock held SHALL end `skipped` with reason `already-running`.

#### Scenario: a manual run records its summary in the run log

- **GIVEN** a source of type `rest-api` with a harvest flow
- **WHEN** an administrator starts the flow's manual trigger
- **THEN** the run log MUST hold the harvest node's output with the counts per outcome
- **AND** the source's `lastSyncDate` and `lastSyncStatus` MUST be updated
- @e2e exclude covered by tests/Unit/Service/Flow/Nodes/HarvestSourceNodeTest.php::testARunHarvestsUnderTheLockAndEmitsTheSummary (phpunit)

#### Scenario: a manual start during a scheduled run is skipped

- **GIVEN** a scheduled harvest of a source is running
- **WHEN** an administrator starts the same source's manual trigger
- **THEN** the second run MUST end `skipped` with reason `already-running`
- **AND** the first run MUST be unaffected
- @e2e exclude {timing-dependent; covered by a unit test holding the lock}

#### Scenario: the harvest writes as the run's identity

- **GIVEN** a source with `runAs: "harvest-bot"` and a target schema `harvest-bot` may write
- **WHEN** the scheduled run imports a new item
- **THEN** the created object's audit entry MUST name `harvest-bot`
- @e2e exclude {acting identity is asserted on the audit trail by an integration test}

### Requirement: A scheduled source has exactly one harvest flow (REQ-HAF-005)

Saving a source with `schedule` and `runAs` SHALL write one flow whose uuid is the source uuid and whose `app` is the source's `application` (or `openregister`). The flow SHALL hold `openregister.trigger-schedule` (cron from `schedule`, `runAs` from `runAs`) and `openregister.trigger-manual`, both into `openregister.harvest-source`, into `end`. A second save SHALL update the same flow. `syncEnabled: false` SHALL disable the flow; deleting the source SHALL delete the flow and keep its sync records. `POST /api/sources/{id}/sync` SHALL start the manual trigger when the source has a flow and return the run id.

#### Scenario: saving twice keeps one flow

- **GIVEN** a source saved with a schedule and `runAs`
- **WHEN** the administrator changes the schedule and saves again
- **THEN** exactly one flow with the source's uuid MUST exist
- **AND** its schedule trigger MUST carry the new cron expression
- @e2e exclude {a save path with no screen of its own; asserted by phpunit:Service\Sync\SourceHarvestFlowTest::testAChangedScheduleOnAPublishedFlowDraftsThenRepublishes (the stored flow keyed by the source uuid is updated with the new cron, nothing inserted) and Service\Sync\SourceHarvestFlowTest::testASecondSaveWithTheSameGraphUpdatesInPlaceAndDisables}

#### Scenario: sync now starts the flow

- **GIVEN** a source with a harvest flow
- **WHEN** an administrator calls `POST /api/sources/{id}/sync`
- **THEN** the response MUST carry the id of a run of that flow
- **AND** no harvest MUST run inline in the request
- @e2e exclude {API-only; covered by the Newman collection}

### Requirement: Collisions are detected by edit time and carry a reason (REQ-HAF-006)

The import stage SHALL treat an item as a collision when no sync record exists and a local object in the target schema already holds the external id in `identityProperty` (reason `pre-existing-claim`), when the linked object's `updated` is later than the record's `lastAppliedAt` (reason `local-edited`), or when the linked object was deleted locally (reason `local-deleted`). Each write the harvest itself makes SHALL set `lastAppliedAt`, so a harvest never collides with itself. The local read SHALL write no audit entry. A record without `lastAppliedAt` SHALL fall back to the content hash comparison once.

#### Scenario: a local edit after the last harvest is a collision
@e2e exclude a pure data rule (local-edited collision by edit time) with no screen of its own; asserted by PHPUnit

- **GIVEN** an item imported on 1 October and the local object edited on 3 October
- **WHEN** the harvest runs on 4 October with a changed upstream payload
- **THEN** the item MUST be a collision with reason `local-edited`

#### Scenario: the harvest's own update is not a collision
@e2e exclude a pure data rule (lastAppliedAt keeps a harvest from colliding with itself) with no screen of its own; asserted by PHPUnit

- **GIVEN** an item the harvest updated on 2 October and no local edit since
- **WHEN** the harvest runs on 4 October with a changed upstream payload
- **THEN** the local object MUST be updated and the record MUST be `imported`

### Requirement: A collision follows the source's strategy, or a decision table (REQ-HAF-007)

A collision SHALL follow `conflictStrategy`: `manual` leaves the local object untouched, keeps the harvested payload and sets status `conflict`; `source-wins` updates the local object (the previous state stays as a version) and sets `imported`; `local-wins` leaves it untouched, keeps the payload and sets `shadowed`; `reject` leaves it untouched, clears the payload, never links and sets `rejected`; `newest-wins` behaves as today. A collision with reason `local-deleted` SHALL be `conflict` whatever the strategy. When the source carries `conflictRules`, the shared decision-table evaluator SHALL pick the strategy per item from `conflictReason`, `externalId` and the mapped payload's top-level fields, and SHALL fall back to `conflictStrategy` when no row matches. A `conflictRules` table that the decision-table validator refuses SHALL fail the source save with HTTP 422.

#### Scenario: a locally deleted object is never recreated
@e2e exclude a pure data rule (local-deleted collision is always conflict) with no screen of its own; asserted by PHPUnit

- **GIVEN** a source with `conflictStrategy: "source-wins"` and an item whose local object was deleted
- **WHEN** the harvest runs with a changed upstream payload
- **THEN** the object MUST NOT be recreated
- **AND** the record MUST be `conflict` with reason `local-deleted`

#### Scenario: a decision table picks reject for one reason
@e2e exclude a pure data rule (conflictRules decision table picks reject per reason) with no screen of its own; asserted by PHPUnit

- **GIVEN** a source with `conflictStrategy: "manual"` and `conflictRules` mapping `pre-existing-claim` to `reject`
- **WHEN** an item collides with reason `pre-existing-claim`
- **THEN** the record MUST be `rejected` with no payload kept
- **AND** an item colliding with reason `local-edited` MUST be `conflict`

### Requirement: Protected fields and provenance are never taken from the source (REQ-HAF-008)

After mapping, the pipeline SHALL drop every property named in `protectedFields` from the payload it writes, on create and on update, and SHALL set the properties named in `provenance` (`externalIdProperty` to the external id, `sourceProperty` to the source uuid) so the mapping cannot override them. A resolution SHALL apply the same rule.

#### Scenario: a harvest never publishes
@e2e exclude a pure data rule (protectedFields dropped and provenance set on import) with no screen of its own; asserted by PHPUnit

- **GIVEN** a source with `protectedFields: ["publicationDate", "depublicationDate", "status"]` and a mapping that writes `status: "published"`
- **WHEN** the harvest creates an object
- **THEN** the object MUST carry no `status` from the harvest
- **AND** its `dct:source` MUST be the item's external id when `provenance.externalIdProperty` is `dct:source`

### Requirement: A conflict is resolved through the API by the person who may edit the record (REQ-HAF-009)

`GET /api/sources/{id}/sync-records?status=conflict` SHALL list conflicts with the harvested payload (`rawData`), the payload after mapping (`mappedData`, see REQ-HAF-012) and the local object uuid, limited for a non-administrator to records whose local object the caller may update. `POST /api/sources/{id}/sync-records/{recordId}/resolve` SHALL take `keep-local` (status `shadowed`), `use-harvested` or `merge` with a per-property choice (status `imported`, `lastAppliedAt` set), or `discard` (status `rejected`). The write SHALL run under the caller's own rights; a caller who may not update the local object SHALL get HTTP 403 and the record SHALL stay `conflict`. Each resolution SHALL append `resolvedBy`, `resolvedAt`, `action`, `fields`, `objectUuid` and `bulk` to the record's `resolutions`. The bulk route SHALL resolve each record on its own and report each outcome; one failure SHALL NOT roll back the others.

#### Scenario: a merge takes one field from each side

- **GIVEN** a `conflict` record whose harvested `title` differs from the local one and whose `description` differs too
- **WHEN** an editor who may update the object resolves it with `merge`, `title: harvested`, `description: local`
- **THEN** the object MUST carry the harvested title and the local description
- **AND** the record MUST be `imported` with a resolution entry naming the editor
- @e2e exclude {API-only in OpenRegister; the review screen and its e2e belong to the consuming app}

#### Scenario: a reader without update rights is refused
@e2e exclude an HTTP contract (403 on POST /api/sources/{id}/sync-records/{recordId}/resolve without update rights) with no screen of its own; asserted by PHPUnit

- **GIVEN** a `conflict` record and a user who may read but not update its object
- **WHEN** that user resolves it with `use-harvested`
- **THEN** the response MUST be HTTP 403
- **AND** the record MUST stay `conflict`

### Requirement: The conflict queue carries the payload after mapping (REQ-HAF-012)

Each record in the response of `GET /api/sources/{id}/sync-records` with status `conflict` SHALL carry `mappedData`: the record's `rawData` run through the source's mapping with the same `MappingService::executeMapping()` call the import uses, with every `protectedFields` property removed and the `provenance` properties set, so `mappedData` is exactly the payload `use-harvested` would write. `mappedData` SHALL be computed when the queue is read, so it follows the source's current mapping. When the mapping fails for a record, that record SHALL carry `mappedData: null` and `mappingError` with the failure message, and SHALL stay in the response. `rawData` SHALL stay in the response unchanged.

#### Scenario: a review screen compares mapped fields with the local object

- **GIVEN** a source whose mapping turns `dct:title` into `title` and whose `protectedFields` holds `status`
- **AND** a `conflict` record whose `rawData` carries `dct:title: "Nieuwe titel"` and `status: "published"`
- **WHEN** an editor who may update the local object reads `GET /api/sources/{id}/sync-records?status=conflict`
- **THEN** that record's `mappedData.title` MUST be `"Nieuwe titel"`
- **AND** `mappedData` MUST carry no `status`
- **AND** its `rawData` MUST still carry `dct:title`
- @e2e exclude {API-only in OpenRegister; the review modal and its e2e belong to opencatalogi}

#### Scenario: a mapping that now fails does not hide the record

- **GIVEN** a `conflict` record and a source mapping edited since so that it fails on that record
- **WHEN** the queue is read
- **THEN** the record MUST be in the response with `mappedData: null` and a `mappingError` message
- @e2e exclude {API-only; covered by a controller test with a failing mapping fixture}

### Requirement: Items missing from a complete fetch are tombstoned, never deleted by default (REQ-HAF-010)

After a run whose fetch was `complete`, every sync record of the source not seen in that run SHALL get `tombstoned: true` and `tombstonedAt`; a record seen again SHALL have both cleared. An external id SHALL count as seen when the batch returns it in `items` OR names it in `errors` (for example a dataset the fetcher refused on validation); an error entry without an external id marks nothing seen. Per-item errors SHALL NOT make a batch incomplete. The sync record of an errored id SHALL keep its last good `rawData`, `contentHash`, `objectUuid` and `lastAppliedAt`, leave its object untouched, and record the error in `errorMessage` with status `fetch_error`; an errored id with no record yet SHALL get a new record with status `fetch_error`, the error and no object. After an incomplete run no record SHALL be tombstoned. `deleteStrategy` SHALL accept `flag` (tombstone only, the default for a source created after this change), `soft-delete` and `ignore`; `hard-delete` SHALL be refused for a source with an `application`.

#### Scenario: an incomplete fetch tombstones nothing

- **GIVEN** a source with ten records and a fetch that fails on its second page
- **WHEN** the run ends
- **THEN** the run MUST be `partial` with `complete: false`
- **AND** no record MUST be tombstoned
- @e2e exclude no screen of its own; asserted by phpunit:Service\Sync\HarvestPipelineServiceTest::testAnIncompleteBatchTombstonesNothing

#### Scenario: an id the fetcher reports in errors is not tombstoned
@e2e exclude a background job rule (an errored id counts as seen and is not tombstoned) with no screen of its own; asserted by PHPUnit

- **GIVEN** a source with sync records for `ds-1`, `ds-2` and `ds-3`
- **AND** a fetch that returns `ds-1` and `ds-2` in `items`, names `ds-3` in `errors` with message `SHACL: dct:title missing`, and reports `complete: true`
- **WHEN** the run ends
- **THEN** the run MUST keep `complete: true`
- **AND** the record for `ds-3` MUST NOT be tombstoned
- **AND** the run summary MUST count one error, naming `ds-3`

#### Scenario: an id neither returned nor in errors is tombstoned after a complete fetch
@e2e exclude a background job rule (unseen ids tombstoned after a complete fetch) with no screen of its own; asserted by PHPUnit

- **GIVEN** a source with sync records for `ds-1`, `ds-2` and `ds-4`
- **AND** a fetch that returns `ds-1` in `items`, names `ds-2` in `errors`, does not mention `ds-4`, and reports `complete: true`
- **WHEN** the run ends
- **THEN** the record for `ds-4` MUST get `tombstoned: true` and `tombstonedAt`
- **AND** the records for `ds-1` and `ds-2` MUST NOT be tombstoned

#### Scenario: the sync record of an errored id keeps its last good data and records the error
@e2e exclude a pure data rule (errored id keeps last good rawData and gets fetch_error) with no screen of its own; asserted by PHPUnit

- **GIVEN** a sync record for `ds-3` with status `imported`, an `objectUuid`, a `contentHash` and the `rawData` of its last good import
- **WHEN** a run's fetch names `ds-3` in `errors` with message `SHACL: dct:title missing`
- **THEN** the record MUST keep its `rawData`, `contentHash`, `objectUuid` and `lastAppliedAt` unchanged
- **AND** the record MUST get status `fetch_error` and `errorMessage` `SHACL: dct:title missing`
- **AND** the linked object MUST NOT be updated or deleted

### Requirement: Harvest HTTP calls pass the outbound guard (REQ-HAF-011)

Every harvest request SHALL go through `HarvestHttpClient`, which applies the shared outbound URL guard (http or https only; no loopback, private, link-local or metadata address, checked on every redirect hop), a 5 s connect and 30 s read timeout, at most 3 attempts with backoff on a 5xx, a 429 (honouring `Retry-After`) or a timeout, and a 50 MB body cap. The guard SHALL be the one `WebhookService` uses, moved to a shared service, with no change to webhook behaviour.

#### Scenario: a redirect to the metadata address is refused
@e2e exclude a security property (HarvestHttpClient refuses a redirect to a metadata address) with no screen of its own; asserted by PHPUnit

- **GIVEN** a source URL that redirects to `http://169.254.169.254/latest/meta-data`
- **WHEN** the fetcher requests it through `HarvestHttpClient`
- **THEN** the request MUST be refused before the redirect is followed
- **AND** the run MUST record the error for that source
