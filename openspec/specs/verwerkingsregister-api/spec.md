---
status: done
---

# verwerkingsregister-api Specification

---
status: implemented
---

## Purpose

GDPR Art 30 processing register API for querying processing activities, generating data subject access reports (inzageverzoek), and exporting the verwerkingsregister. Enables compliance auditing for Dutch government organisations.

## Requirements

### Requirement: The system MUST provide a verwerkingsregister (processing register) API
A dedicated API endpoint MUST return an overview of all processing activities recorded in the audit trail, grouped by processing activity ID.

#### Scenario: List all processing activities
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** a GET request is made to `/api/audit-trails/verwerkingsregister`
- **THEN** the system MUST return a JSON array of distinct processing activities
- **AND** each entry MUST include `processingActivityId`, `processingActivityUrl`, `organisationId`, `organisationIdType`, `confidentiality`, and `retentionPeriod`
- **AND** each entry MUST include `entryCount` (number of audit entries for this activity)
- **AND** each entry MUST include `firstSeen` and `lastSeen` timestamps

#### Scenario: Filter verwerkingsregister by organisation
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** a GET request is made to `/api/audit-trails/verwerkingsregister?organisationId=00000001234567890000`
- **THEN** the system MUST return only processing activities for that organisation

#### Scenario: Empty verwerkingsregister
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** no audit trail entries have a `processingActivityId` set
- **THEN** the endpoint MUST return an empty JSON array `[]`

### Requirement: The system MUST support subject-identifier audit-trail lookup (Art 15 AVG — Dutch: inzageverzoek)
An API endpoint MUST allow querying all audit trail entries related to a specific data subject, identified by a search term in the `changed` field. `AuditTrailController::subjectAuditTrail` (renamed from `inzageverzoek` by the `verwerkingsregister-i18n` change) is reachable at `GET /api/audit-trails/subject-lookup` (renamed from `/api/audit-trails/inzageverzoek`). This endpoint is distinct in purpose from the `DsarController::access` endpoint (`GET /api/avg/access`) — this one searches audit-trail entries by identifier; `DsarController::access` searches the PII entity index for objects referencing a subject.

#### Scenario: Query audit entries for a data subject
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** a GET request is made to `/api/audit-trails/subject-lookup?identifier=123456789`
- **THEN** the system MUST search all audit trail entries where the `changed` JSON field contains the identifier
- **AND** return a JSON response with all matching entries grouped by schema
- **AND** each group MUST include the schema UUID, schema name (if available), and the list of matching entries

#### Scenario: Subject lookup with no matching entries
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** a GET request is made to `/api/audit-trails/subject-lookup?identifier=nonexistent`
- **THEN** the system MUST return `{"results": [], "totalEntries": 0}`

#### Scenario: Subject lookup requires identifier parameter
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** a GET request is made to `/api/audit-trails/subject-lookup` without an `identifier` parameter
- **THEN** the system MUST return HTTP 400 with `{"error": "identifier parameter is required"}`

### Requirement: The instance-wide audit reads are admin-only
The audit reads that answer about the whole trail, whichever register, schema or organisation an entry belongs to, SHALL be answered to members of the Nextcloud `admin` group only: the subject lookup (`GET /api/audit-trails/subject-lookup`), and the processing activity overview (`GET /api/audit-trails/processing-activities`). The purpose report is the report template `processing-purpose-report`, offered to the `admin` group. The subject lookup and the processing activity overview are also answered to members of the one auditor group an administrator may name (audit-trail-immutable, #2001); with none named, administrators only. A signed-in non-admin SHALL receive HTTP 403 and an anonymous caller HTTP 401, before the trail is read. The `logs` statistics of a schema or register (`@self.stats` on the schema and register reads, and `GET /api/schemas/{id}/stats`) count the trail the same way, so a non-admin or anonymous caller SHALL be given `{"total": 0, "size": 0}` there and the trail SHALL NOT be counted. A non-admin reads the entries of the objects they may read through the scoped audit list.

#### Scenario: a non-admin cannot search the whole trail for a subject
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a signed-in user who is not in the `admin` group or the auditor group
- **WHEN** they request `/api/audit-trails/subject-lookup?identifier=123456789`
- **THEN** the response is HTTP 403 and the trail is not searched

#### Scenario: a non-admin cannot count the trail
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a signed-in user who is not in the `admin` group
- **WHEN** they request the processing activity overview
- **THEN** the response is HTTP 403 and the trail is not counted

#### Scenario: a non-admin is not given the trail count of a schema or register
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a signed-in non-admin or anonymous caller
- **WHEN** they read a schema or register with `_extend=@self.stats`, or a schema's stats
- **THEN** `logs` is `{"total": 0, "size": 0}` and the trail is not counted, while an administrator is given the counts

### Requirement: The system MUST support audit trail export
An API endpoint MUST allow exporting audit trail entries in JSON or CSV format for external compliance auditing.

#### Scenario: Export audit trail as JSON
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** a GET request is made to `/api/audit-trails/export?format=json`
- **THEN** the system MUST return all audit trail entries as a JSON array
- **AND** the response MUST include Content-Disposition header for file download

#### Scenario: Export audit trail as CSV
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** a GET request is made to `/api/audit-trails/export?format=csv`
- **THEN** the system MUST return all audit trail entries as CSV
- **AND** the first row MUST contain column headers
- **AND** the `changed` field MUST be serialized as a JSON string within the CSV cell

#### Scenario: Export with date range filter
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** a GET request is made to `/api/audit-trails/export?format=json&from=2025-01-01&to=2025-12-31`
- **THEN** the system MUST return only entries with `created` timestamps within the specified range

#### Scenario: Export defaults to JSON
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** a GET request is made to `/api/audit-trails/export` without a `format` parameter
- **THEN** the system MUST default to JSON format

### Requirement: The system MUST provide a CRUD REST surface over the dedicated verwerkingsactiviteiten catalog

Beyond the audit-trail-derived read views, the system MUST expose `VerwerkingsactiviteitenController` as a REST CRUD surface over the dedicated `oc_openregister_verwerkingsactiviteiten` table (distinct from the audit-trail aggregation), reachable under `/api/avg/processing-activities`. `index` MUST list activities with optional `status` and `organisation` query filters, returning `{count, results}`. `show` MUST resolve a path identifier that may be a numeric id, a uuid, or a short readable code, returning HTTP 404 when nothing matches. `create` and `update` MUST hydrate the string fields (`code`, `name`, `description`, `purpose`, `legalBasis`, `retentionPeriod`, `technicalMeasures`, `organisationalMeasures`, `organisationId`, `status`) and array fields (`dataSubjectCategories`, `personalDataCategories`, `recipients`, `internationalTransfers`, `controller`, `dpoContactDetails`) from the payload, returning HTTP 201 on create and HTTP 422 on `InvalidArgumentException`. `destroy` MUST NOT hard-delete — it MUST set `status = 'archived'` and persist, returning HTTP 204, because audit-trail rows reference activities by uuid as a soft foreign key. Create, update, and destroy MUST be restricted to members of the Nextcloud `admin` group (HTTP 403 otherwise); list and show MUST be available to any authenticated user, within their active organisation: a non-admin MUST be given only the activities whose `organisationId` is their active organisation, an `organisation` query parameter MUST NOT widen that, an activity without an `organisationId` MUST NOT be given to a non-admin, and a non-admin without an active organisation MUST be given an empty list and HTTP 404 on show; a member of the `admin` group MUST be given every activity. The accountability report is scoped as its own requirement states.

#### Scenario: List with status filter
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** `GET /api/avg/processing-activities?status=published` is requested
- **THEN** `index` MUST return `{count, results}` containing only activities with `status = published`
- **AND** each result MUST be the activity's `jsonSerialize()` form

#### Scenario: Resolve by id, uuid, or code
- **GIVEN** an activity exists with a uuid and a readable code
- **WHEN** `show` is called with the numeric id, the uuid, or the code
- **THEN** each form MUST resolve to the same activity
- **AND** an unmatched identifier MUST return HTTP 404 with `{error, identifier}`
- @e2e exclude an HTTP route with no screen of its own; asserted by phpunit:Controller\VerwerkingsactiviteitenControllerA24GoldenTest::testShowResolvesTheSameActivityByIdUuidOrCode (id 3, its uuid and its code answer the same activity; an unmatched code answers 404 with error and identifier) and Db\VerwerkingsactiviteitMapperMigratedTest::testInsertAndLookups (resolveReference finds the stored activity by its code and by its uuid on a real table)

#### Scenario: A non-admin sees their active organisation's activities only
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** activities of organisations `A` and `B`, and a non-admin member of both whose active organisation is `A`
- **WHEN** they list the activities, or read one of `B` by id, uuid or code
- **THEN** the list holds only the activities of `A`, and the read of `B`'s activity is HTTP 404

#### Scenario: A non-admin without an active organisation sees no activity
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a non-admin with no active organisation
- **WHEN** they list the activities or read one
- **THEN** the list is `{count: 0, results: []}` and the read is HTTP 404

#### Scenario: Writes are admin-gated
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a non-admin authenticated user
- **WHEN** they call `create`, `update`, or `destroy`
- **THEN** the response MUST be HTTP 403 with `{error}` before any persistence
- **AND** an admin performing `create` with valid fields MUST receive HTTP 201 with the persisted activity

#### Scenario: Delete soft-archives instead of removing
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** an existing activity referenced by audit-trail rows
- **WHEN** an admin calls `destroy`
- **THEN** the activity's `status` MUST be set to `archived` and persisted
- **AND** the row MUST remain resolvable by uuid
- **AND** the response MUST be HTTP 204

### Requirement: The system MUST provide an Art 30 §4 accountability report aggregating audit events per processing activity

`VerwerkingsactiviteitenController::verantwoording` MUST return an accountability report suitable for AP supervisory review, reachable under `/api/avg/accountability`: every verwerkingsactiviteit joined with the count of audit-trail rows attributed to it via `processing_activity_id`, broken down per `action`. The aggregation MUST query `openregister_audit_trails` grouped by `processing_activity_id` and `action`, scoped to the activities' uuids. The response MUST be `{count, activities}` where each activity entry is its serialized form plus an `activity` block `{totalEvents, byAction}`. Activities with no audit rows MUST report `{totalEvents: 0, byAction: []}`. A query failure during aggregation MUST degrade to empty counts rather than failing the whole report.

The report MUST answer within the caller's organisation. Audit rows carry no reliable organisation, so the scope MUST be taken from the activities: a non-admin caller MUST be given only the activities whose `organisationId` is their active organisation, and audit rows MUST be counted only for those activities. An activity without an `organisationId` MUST NOT be given to a non-admin. A non-admin without an active organisation MUST be given `{count: 0, activities: []}` and no audit row MUST be counted. A member of the `admin` group MUST be given every activity and its counts. An anonymous caller MUST receive HTTP 401.

#### Scenario: A non-admin gets their active organisation's activities
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** activities of organisations `A` and `B`, and a non-admin member of both whose active organisation is `A`
- **WHEN** they request the accountability report
- **THEN** the report lists only the activities of `A`, and the audit rows are counted for those activities only

#### Scenario: A non-admin without an active organisation gets nothing
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a non-admin with no active organisation
- **WHEN** they request the accountability report
- **THEN** the response is `{count: 0, activities: []}` and no audit row is counted

#### Scenario: An administrator gets every activity
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a member of the `admin` group
- **WHEN** they request the accountability report
- **THEN** every activity is listed with its counts, as before

#### Scenario: Report aggregates audit counts per action
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** activity `A` (uuid `u1`) has 3 `create`, 2 `update`, and 5 `read` audit rows
- **WHEN** the accountability report is requested
- **THEN** the entry for `A` MUST include `activity.byAction = {create: 3, update: 2, read: 5}`
- **AND** `activity.totalEvents` MUST equal 10

#### Scenario: Activity with no audit rows
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** activity `B` has no audit-trail rows referencing it
- **WHEN** the accountability report is requested
- **THEN** the entry for `B` MUST include `activity = {totalEvents: 0, byAction: []}`

#### Scenario: Aggregation failure degrades gracefully
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** the audit-trail aggregation query throws
- **WHEN** the accountability report is requested
- **THEN** every activity MUST report `{totalEvents: 0, byAction: []}` and the report MUST still return HTTP 200

### Requirement: A registry query carries an administered purpose bound to the processing register (REQ-ATS-005)

A query to a registry source SHALL carry a purpose chosen from an
administered list, and each purpose SHALL be bound to an entry in the
processing activity register. A query with no purpose, or with a purpose
that is not bound, SHALL be refused. The purpose SHALL be recorded on the
audit entry for that query.

#### Scenario: a person search names its grondslag
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** an administered purpose bound to a processing activity
- **WHEN** a BRP query is made under it
- **THEN** the query runs and the audit entry names the purpose

#### Scenario: an unbound purpose is refused
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a purpose that names no processing activity
- **WHEN** a query is made under it
- **THEN** the query is refused, naming the purpose

#### Scenario: a search by ids that names no table is refused like the table read
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a schema that asks for a purpose, and a request on `/api/objects` with `_ids`, alone or beside only `register` or only `schema`
- **WHEN** one of the ids is a row of that schema that the caller may read, and the request declares no usable purpose
- **THEN** the read is refused with 403 `PURPOSE_REFUSED`, as `GET /api/objects/{register}/{schema}` refuses it
- **AND** an id of a row there that the caller may not read answers as an id that matches no row
- **AND** ids that only hit tables without the annotation answer as before

#### Scenario: a text search that names no table leaves out the tables it may not read
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a schema that asks for a purpose
- **WHEN** `/api/objects?_search=` runs without a usable declared purpose
- **THEN** the search answers 200 with the matches of the other tables, and none of that schema
- **AND** with a usable declared purpose the rows of that schema are in the answer

#### Scenario: a relation search that names no table leaves out the tables it may not read
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a schema that asks for a purpose
- **WHEN** `/api/objects?_relations_contains=` runs without a usable declared purpose
- **THEN** the search answers 200 with the referring rows of the other tables, and none of that schema
- **AND** with a usable declared purpose the referring rows of that schema are in the answer

#### Scenario: every route that answers one schema's object data carries the purpose check
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a schema that asks for doelbinding and a request without a usable purpose
- **WHEN** the caller reads it through `show`, `index`, `objects`, `contracts`, `uses`, `used`, `referenced-by`, `geo-features`, `export`, `files/download`, `logs` or `audit-trails`
- **THEN** each route refuses with the same 403 purpose refusal, before any object data is read
- **AND** `geojson`, `wfs` and `geo-search` read through `index` and so return no rows
- **AND** an administrator's read of one object's `logs` or `audit-trails` is refused too, as the object GET refuses an administrator
- **AND** write routes and `POST /api/objects/counts` (numbers only, no object data) are not purpose-bound (#3976)

#### Scenario: queries are countable per purpose
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a month of queries under three purposes
- **WHEN** the audit trail is read by purpose
- **THEN** each purpose carries its own count
