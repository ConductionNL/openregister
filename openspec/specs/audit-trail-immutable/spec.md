---
status: done
---

# audit-trail-immutable Specification

---
status: implemented
---

## Purpose

Implement an immutable audit trail with cryptographic hash chaining for all register operations. Every create, read (of sensitive data), update, and delete MUST be recorded in a tamper-evident log with minimum 10-year retention. The audit trail MUST be independently verifiable and exportable for compliance auditing.

**Tender demand**: 56% of analyzed government tenders require immutable audit trail capabilities.

## Requirements

### Requirement: Every mutation MUST produce an immutable audit trail entry
All create, update, and delete operations on register objects MUST generate an audit trail entry that cannot be modified or deleted.

#### Scenario: Audit entry for object creation
- GIVEN a user `behandelaar-1` creates an object in schema `meldingen`
- THEN an audit trail entry MUST be created with:
  - `id`: auto-incrementing sequence number
  - `timestamp`: server-side UTC timestamp (not client-provided)
  - `user`: `behandelaar-1`
  - `action`: `create`
  - `objectUuid`: the UUID of the created object
  - `schemaUuid`: the UUID of the schema
  - `registerUuid`: the UUID of the register
  - `data`: full snapshot of the created object
  - `hash`: SHA-256 hash of (previous_hash + entry_data)
- @e2e exclude covered by tests/Unit/Db/AuditTrailMapperObjectChangeEntryTest.php::testACreateWritesACreateRowForTheSignedInUser and tests/Unit/Db/AuditTrailMapperObjectChangeEntryTest.php::testACreateRowHoldsTheFullNewState, with the hash from tests/Unit/Service/AuditHashSealRowsTest.php::testSealRowsChainsFromGenesisAndUpdatesOnce (phpunit)

#### Scenario: Audit entry for object update
- GIVEN object `melding-1` with title `Overlast` is updated to title `Geluidsoverlast`
- THEN the audit entry MUST include:
  - `action`: `update`
  - `changed`: `{"title": {"old": "Overlast", "new": "Geluidsoverlast"}}`
  - `hash`: chained from the previous audit entry's hash
- @e2e exclude covered by tests/Unit/Db/AuditTrailMapperObjectChangeEntryTest.php::testAnUpdateRowHoldsOnlyTheChangedFieldWithOldAndNew and tests/Unit/Service/AuditHashSealRowsTest.php::testSealRowsChainsFromGenesisAndUpdatesOnce (phpunit)

#### Scenario: Audit entry for object deletion
- GIVEN object `melding-1` is deleted
- THEN the audit entry MUST include:
  - `action`: `delete`
  - `data`: full snapshot of the object before deletion
- @e2e exclude covered by tests/Unit/Db/AuditTrailMapperObjectChangeEntryTest.php::testADeleteRowKeepsTheValuesBeforeTheDeletion (phpunit)

### Requirement: The AuditTrail entity MUST include hash and previousHash fields
The `AuditTrail` entity MUST be extended with `hash` and `previousHash` string fields for cryptographic chain integrity.

#### Scenario: New audit trail entry includes hash fields in JSON
- **WHEN** an audit trail entry with hash chaining is serialized to JSON
- **THEN** the JSON output MUST include `hash` and `previousHash` string fields
- **AND** both fields MUST be 64-character hexadecimal strings (SHA-256 output)
- @e2e exclude covered by tests/Unit/Db/AuditTrailTest.php::testJsonSerializeExposesSha256HashFields (phpunit)

#### Scenario: Legacy entry without hash fields
- **WHEN** an audit trail entry created before hash chaining is serialized to JSON
- **THEN** the JSON output MUST include `hash` and `previousHash` as null values
- @e2e exclude covered by tests/Unit/Db/AuditTrailTest.php::testJsonSerializeHashFieldsNullWhenNotSet (phpunit)

### Requirement: The audit trail MUST use cryptographic hash chaining
Each audit trail entry MUST include a hash that chains to the previous entry, making any tampering detectable.

#### Scenario: Hash chain integrity
- GIVEN 100 consecutive audit trail entries
- WHEN an auditor verifies the hash chain
- THEN each entry's hash MUST equal SHA-256(previous_entry_hash + current_entry_json)
- AND the first entry's hash MUST use a known genesis hash

#### Scenario: Detect tampered entry
- GIVEN an audit trail where entry #50 has been modified after creation
- WHEN the hash chain is verified
- THEN verification MUST fail at entry #50
- AND the verification report MUST identify the exact entry where the chain broke

### Requirement: Audit trail entries MUST NOT be deletable or modifiable
No user, including administrators, MUST be able to modify or delete audit trail entries through the application.

#### Scenario: Reject audit trail deletion via API
- GIVEN an admin user attempts to DELETE `/api/audit-trails/{id}`
- THEN the system MUST return HTTP 405 Method Not Allowed
- AND the response MUST include `{"error": "Audit trail entries cannot be deleted"}`
- AND the audit entry MUST remain unchanged
- @e2e exclude covered by tests/Unit/Controller/AuditTrailControllerTest.php::testDestroyReturns405 (phpunit)

#### Scenario: Reject audit trail modification via PUT
- GIVEN an admin attempts to PUT `/api/audit-trails/{id}` with modified data
- THEN the system MUST return HTTP 405 Method Not Allowed
- AND the response MUST include `{"error": "Audit trail entries cannot be modified"}`
- @e2e exclude covered by tests/Unit/Controller/AuditTrailControllerTest.php::testUpdateReturns405 (phpunit)

#### Scenario: Reject audit trail modification via PATCH
- GIVEN an admin attempts to PATCH `/api/audit-trails/{id}` with modified data
- THEN the system MUST return HTTP 405 Method Not Allowed
- AND the response MUST include `{"error": "Audit trail entries cannot be modified"}`
- @e2e exclude covered by tests/Unit/Controller/AuditTrailControllerTest.php::testUpdateReturns405 (phpunit; the only modify route is PUT /api/audit-trails/{id}, a PATCH has no route)

### Requirement: The audit trail MUST support minimum 10-year retention
Audit trail entries MUST be retained for at least 10 years, with configurable retention periods per register.

#### Scenario: Configure retention period
- GIVEN a register `archief` requiring 20-year audit retention
- WHEN the admin sets retention to 20 years
- THEN audit entries for this register MUST be retained for 20 years
- AND entries MUST NOT be purged before the configured retention period

#### Scenario: Archive old entries for performance
- GIVEN 5 million audit trail entries spanning 8 years
- WHEN entries older than 2 years are archived
- THEN archived entries MUST remain accessible via a separate archive query endpoint
- AND the hash chain MUST remain verifiable across the archive boundary

### Requirement: The audit trail MUST be exportable for compliance audits
The audit trail MUST support export in formats suitable for external auditors. Every exported row MUST carry its chain fields, so an auditor can check the exported range against the instance's chain verification.

#### Scenario: Export audit trail for date range
- GIVEN an administrator exports the audit trail for a period
- WHEN the export is generated
- THEN the export MUST include every entry inside the period and no entry outside it
- AND every exported row MUST carry a filled `hash` and `previousHash`
- AND the chain over the exported id range MUST be verifiable through `GET /api/audit-trails/verify?from={firstId}&to={lastId}`, because the chain is keyed with a tenant key that stays inside the instance

### Requirement: Sensitive data reads MUST be audited
Read operations on schemas marked as containing sensitive data MUST also produce audit trail entries.

#### Scenario: Log read of personal data
- GIVEN schema `inwoners` is marked as sensitive
- WHEN user `medewerker-1` reads object `inwoner-123`
- THEN an audit entry MUST be created with action `read`
- AND the entry MUST NOT include the full object data (only the object UUID)
- @e2e exclude {the entry is built on the server and no page shows what it leaves out; asserted by tests/Unit/Db/AuditTrailMapperReadEntryTest.php (phpunit) and the 'read with differing data' case of AuditTrailMapperBuildGoldenTest; the read itself is written as in "opening a record writes a read entry"}

### Requirement: Audit-Trail Access, Export, and Administrative Deletion Surface
The service MUST expose audit-trail retrieval scoped to a single object with register/schema membership validation that still succeeds when the register or schema has been soft-deleted, MUST count and list entries with the same filters/pagination, and MUST export entries in CSV, JSON, XML, and TXT formats. Deletion of audit entries, single or in bulk, MUST be refused: `DELETE /api/audit-trails/{id}`, the bulk deletion and clearing the trail answer 405, for administrators too, as the requirement "Audit trail entries MUST NOT be deletable or modifiable" asks.

`LogService::getLogs()` and `LogService::count()` MUST resolve the object across all sources including soft-deleted objects, MUST validate the object belongs to the requested register/schema by comparing stored IDs while tolerating a soft-deleted (unresolvable) register or schema, and MUST restrict results to the object's UUID. `LogService::exportLogs()` MUST emit `{ content, filename, contentType }` for each of the `csv`, `json`, `xml`, and `txt` formats and MUST reject an unsupported format with `InvalidArgumentException`. Removing audit content is only possible through a destruction scope that declares `auditContent`.

#### Scenario: Audit trail readable after register soft-delete
- **GIVEN** an object whose register has been soft-deleted
- **WHEN** the object-scoped log retrieval runs
- **THEN** the object's audit entries MUST still be returned, scoped by the object UUID
- @e2e exclude a service read path with no screen of its own; asserted by phpunit:Service\LogServiceTest::testGetLogsAllowsAccessWhenRegisterSchemaDeleted

#### Scenario: Export rejects an unsupported format
- **GIVEN** an export request for an unknown format
- **WHEN** the export runs
- **THEN** an `InvalidArgumentException` MUST be raised
- @e2e exclude covered by tests/Unit/Service/LogServiceTest.php::testExportLogsUnsupportedFormat (phpunit)

#### Scenario: Bulk deletion is refused
- **GIVEN** an administrator selects several audit entries, by ids or by a filter
- **WHEN** the bulk deletion or the clear-all request runs
- **THEN** the system MUST answer 405 with `{"error": "Audit trail entries cannot be deleted"}`
- **AND** every selected entry MUST remain unchanged
- @e2e exclude covered by tests/Unit/Controller/AuditTrailControllerTest.php::testDestroyMultipleAlwaysReturns405Immutable and ::testClearAllIsRefusedWith405 (phpunit)

### Requirement: File-attachment audit events MUST persist via the same hash-chained AuditTrail entity (REQ-IMMU-001)

File-attachment lifecycle events (bulk downloads as ZIP archives, and namespaced single-file actions such as `file.renamed`, `file.locked`, `file.version_restored`) MUST produce `AuditTrail` rows persisted via `AuditTrailMapper::insert`, so they inherit the same hash-chain integrity, immutability, and verification guarantees as object mutations. File-event audit rows MUST be keyed to the parent `ObjectEntity` (object id, objectUuid, register, schema) so they surface in the same audit timeline as object updates. Audit-logging failures MUST NOT break the underlying file operation — the audit write is best-effort and any exception MUST be swallowed and logged at warning level.

#### Scenario: Bulk download produces a single audit row for the ZIP
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit

- **GIVEN** an authenticated user downloads files `[42, 43, 44]` from object `obj-uuid-1` as a single ZIP archive named `bundle.zip`
- **WHEN** `FileAuditHandler::logBulkDownload($object, [42,43,44], ['a.pdf','b.pdf','c.pdf'], 'bundle.zip', 3200)` is called
- **THEN** exactly ONE `AuditTrail` row MUST be persisted (not three)
- **AND** the row's `action` MUST equal `file.bulk_downloaded`
- **AND** the row's `changed` payload MUST include `fileIds: [42,43,44]`, `fileNames: ['a.pdf','b.pdf','c.pdf']`, `fileCount: 3`, `zipName: 'bundle.zip'`, `totalBytes: 3200`
- **AND** the row MUST inherit the active hash-chain via `AuditTrailMapper::insert`

#### Scenario: Anonymous bulk download is attributed by IP

- **GIVEN** an anonymous (no session) bulk-download request from remote address `203.0.113.7`
- **WHEN** `FileAuditHandler::logBulkDownload` is called with no active user session
- **THEN** the persisted row's `user` MUST equal `Anonymous`
- **AND** the row's `userName` MUST contain the remote address (e.g. `Anonymous (203.0.113.7)`)
- @e2e exclude covered by tests/Unit/Service/File/FileAuditHandlerBulkDownloadGoldenTest.php::testAnAnonymousDownloadIsAttributedToTheRemoteAddress (phpunit)

#### Scenario: Namespaced file action produces an audit row
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit

- **GIVEN** a file `42` attached to object `obj-uuid-1` is renamed
- **WHEN** `FileAuditHandler::logFileAction($object, 42, 'file.renamed', ['newName' => 'report-final.pdf'])` is called
- **THEN** an `AuditTrail` row MUST be persisted with `action: 'file.renamed'`
- **AND** the row's `changed` payload MUST include `fileId: 42` and `data: {newName: 'report-final.pdf'}`
- **AND** the row MUST be keyed to the parent object (object id, objectUuid, register, schema columns set from the `ObjectEntity`)

#### Scenario: Audit-write failure does not break the file operation

- **GIVEN** the database is unavailable mid-request
- **WHEN** `FileAuditHandler::logFileAction` or `logBulkDownload` is called
- **THEN** the method MUST return `null` (not throw)
- **AND** the failure MUST be logged via `LoggerInterface::warning`
- @e2e exclude covered by tests/Unit/Service/File/FileAuditHandlerFileActionGoldenTest.php::testAFailingWriteAnswersNullAndWarnsWithTheAction and tests/Unit/Service/File/FileAuditHandlerBulkDownloadGoldenTest.php::testAFailingWriteAnswersNullInsteadOfThrowing (phpunit)

#### Notes

- File-action audit rows currently set `expires` to `+30 days`. This is shorter than the spec's 10-year retention REQ; either the retention REQ does not apply uniformly to file events, or the 30-day default is incorrect. Flagged as a follow-up clarification, not a retrofit blocker.
- The bulk-download `size` field is hardcoded to `14` (matching the default in `AuditTrailMapper::createAuditTrail`). This is observed behavior, not a calculated payload size.

### Requirement: The audit trail has no clear-all (REQ-IMMU-002)

`DELETE /api/audit-trails/clear-all` (route `auditTrail#clearAll`) SHALL answer HTTP 405 with `{error: 'Audit trail entries cannot be deleted'}` for every caller, admin included, and SHALL delete nothing, the same as `auditTrail#destroy` and `auditTrail#destroyMultiple`. `AuditTrailMapper` SHALL NOT offer a public method that empties the table. The search trail keeps its own clear-all. Removing audit content is only possible through a destruction scope that declares `auditContent`, which leaves its own evidence row. Decision (#1774, 8 Dec 2026): no clear-all on the audit trail.

#### Scenario: An admin cannot clear the audit trail
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** an authenticated admin user
- **WHEN** the admin issues `DELETE /api/audit-trails/clear-all`
- **THEN** the response MUST be HTTP 405 with `{error: 'Audit trail entries cannot be deleted'}`
- **AND** no audit row MUST be deleted

#### Scenario: The settings statistics offer no clear action for audit trails

- **WHEN** an admin opens the statistics section of the settings page
- **THEN** the audit trails row MUST NOT offer a clear action, while the search trails row keeps its own
- @e2e tests/e2e/ci/audit-trail-admin-page-ui.spec.ts

### Requirement: The audit trail is readable within a caller's own scope

The system SHALL offer a scoped audit list, separate from the admin-only
instance-wide index, that returns audit entries only for objects the calling
user may read. Readability SHALL be decided by the read path of the object GET,
`ObjectService::find()` with RBAC and multitenancy on, reached through the reader
path of one object's history, so that a grant, a schema rule, a register rule,
a draft and the organisation boundary all mean here what they mean on the
object. Each entry SHALL carry only what that object's history gives the same
caller: the properties the caller may not see are removed from `changed`, the
doelbinding guard of the object GET applies, a free-text search SHALL match the
redacted entries and not the stored change set, and filters on `changed`,
`session`, `request` and `ip_address` SHALL be ignored. An anonymous caller SHALL receive
nothing. An entry whose object cannot be resolved, or whose schema cannot be
resolved, SHALL be absent rather than present, so that every failure to decide
hides a row instead of showing it. The scoped list SHALL be cursor paginated,
SHALL NOT count the table, and SHALL bound the number of rows it inspects per
request. The page SHALL NOT say how many rows were inspected, and the cursor it
hands out SHALL be sealed, because the raw-trail offset it holds counts rows the
caller may not read. The cursor SHALL be sealed together with the caller and a
hash of the filters and search it was walked under, and SHALL resume a walk only
under that same caller, filters and search; no client-chosen offset SHALL be
accepted, so every walk without such a cursor starts at the top of the trail.
The scope SHALL hash only the filter columns the trail query applies, so the
cursor parameter itself and any column the query drops do not change it. A walk
whose caller, filters or search cannot be encoded SHALL have no scope: it is
handed no cursor and no cursor resumes it.
The doelbinding guard SHALL be decided once per register
and schema within a request, so a list over many objects of a purpose-bound
schema records one refusal, not one per object.
Deciding whether the caller may read an entry's object SHALL NOT write a `read`
entry on the audit trail: the list shows history entries, not the object, and
a list that logged its own access checks would grow the trail it walks
(coordinator decision 6 Dec 2026, option (a)). The access check itself is the
object GET's read path, unchanged.

#### Scenario: listing the scoped audit trail writes no read entries

- **GIVEN** a caller who may read the objects behind a page of scoped audit entries
- **WHEN** the caller lists the scoped audit trail
- **THEN** each object is checked through the object GET's read path with RBAC and multitenancy on, with its `read` audit entry switched off, so the trail holds as many rows after the call as before it
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Audit\ReadableAuditTrailListerTest::testEachObjectIsReadOnceByWhereItWasLocated and Service\Object\ObjectReadAccessReadableAtTest::testOnlyTheUnloggedReaderSwitchesTheReadEntryOff (audit off, RBAC and multitenancy on)

#### Scenario: an unreadable object's entries leave no count in the page

- **GIVEN** a caller filtering the scoped list on an object they may not read
- **WHEN** that object has entries, and when it has none
- **THEN** both pages are identical: no rows, no count of inspected rows, and the same cursor
- @e2e exclude covered by tests/Unit/Service/Audit/ReadableAuditTrailListerTest.php::testAnUnreadableObjectsEntriesLeaveNoCountInThePage (phpunit)

#### Scenario: the cursor carries no offset

- **GIVEN** a page that filled before the trail was exhausted
- **WHEN** the caller reads `nextCursor`
- **THEN** it is a sealed token that holds no number, it resumes after the rows already walked, and a token the list did not hand out starts at the top
- @e2e exclude backend read-path behaviour of the scoped audit list, no screen of its own; asserted by phpunit:Service\Audit\ReadableAuditTrailListerTest::testTheNextCursorIsSealed and Service\Audit\ReadableAuditTrailListerTest::testAForgedCursorStartsAtTheTop and Service\Audit\ReadableAuditTrailListerTest::testTheCursorAdvancesPastFilteredRows

#### Scenario: a cursor or an offset cannot be steered

- **GIVEN** a cursor handed out under one filter, and a caller sending a plain offset
- **WHEN** the cursor is sent back under another filter, search or caller, or the plain offset is sent as the cursor or as `offset`
- **THEN** the walk starts at the top of the trail, so neither tells where in the raw trail the caller's rows lie
- @e2e exclude backend read-path behaviour of the scoped audit list, no screen of its own; asserted by phpunit:Service\Audit\ReadableAuditTrailListerTest::testAPlainOffsetStartsAtTheTop and Service\Audit\ReadableAuditTrailListerTest::testACursorDoesNotResumeAnotherCallersWalk and Service\Audit\ReadableAuditTrailListerTest::testACursorDoesNotResumeAnotherSearch

#### Scenario: a purpose-bound schema is refused once a request

- **GIVEN** a list that walks several objects of a schema that asks for a purpose, and no purpose named
- **WHEN** the caller lists the scoped audit trail
- **THEN** one refusal entry is recorded and every object of that schema stays absent
- @e2e exclude backend read-path behaviour of the scoped audit list, no screen of its own; asserted by phpunit:Service\Audit\ReadableAuditTrailListerTest::testAPurposeBoundSchemaIsRefusedOnceAPage

#### Scenario: a handler sees only the entries of objects they may read

- **GIVEN** a trail with entries on an object the caller may read and entries on an object they may not
- **WHEN** the caller lists the scoped audit trail
- **THEN** only the entries of the readable object are returned
- @e2e exclude backend read-path behaviour of the scoped audit list, no screen of its own; asserted by phpunit:Service\Audit\ReadableAuditTrailListerTest::testAnUnreadableObjectsEntryIsAbsent

#### Scenario: an entry on another organisation's object is not shown

- **GIVEN** an audit entry on an object of an organisation the caller is not active in, in a schema whose read rule admits the caller
- **WHEN** the caller lists the scoped audit trail
- **THEN** that entry is absent, because the object GET refuses that object to the caller
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Audit\ReadableAuditTrailListerTest::testAnUnreadableObjectsEntryIsAbsent and Service\Object\ObjectReadAccessReadableAtTest::testOnlyTheUnloggedReaderSwitchesTheReadEntryOff (the check runs with multitenancy on)

#### Scenario: a property the caller may not see is not in a scoped row

- **GIVEN** an audit entry on a readable object whose change set holds a property behind a read rule the caller does not meet
- **WHEN** the caller lists the scoped audit trail, with or without a search for that property's value
- **THEN** the row carries no value of that property, and a search for it finds nothing
- @e2e exclude backend read-path behaviour of the scoped audit list, no screen of its own; asserted by phpunit:Service\Audit\ReadableAuditTrailListerTest::testAPropertyHiddenFromTheCallerIsNotInTheChangeSet

#### Scenario: an anonymous caller is told nothing

- **GIVEN** a trail with entries
- **WHEN** an anonymous caller lists the scoped audit trail
- **THEN** no entries are returned and no query for candidates is made
- @e2e exclude {asserted in tests/Unit/Service/Audit/ReadableAuditTrailListerTest.php::testAnonymousCallerGetsNothingAndAsksTheMapperNothing}

#### Scenario: an entry whose object is gone is not shown

- **GIVEN** an audit entry whose object no longer resolves
- **WHEN** a non-admin lists the scoped audit trail
- **THEN** that entry is absent
- @e2e exclude backend read-path behaviour of the scoped audit list, no screen of its own; asserted by phpunit:Service\Audit\ReadableAuditTrailListerTest::testAnEntryWhoseObjectIsGoneIsAbsent

### Requirement: The scoped audit list withholds the instance-recon fields

The scoped audit list SHALL NOT return the `session`, `request` and
`ipAddress` of an entry. Those fields describe the instance rather than the
object, and the admin-only index remains the only surface that carries them.

#### Scenario: a scoped row carries the change but not the session

- **GIVEN** an audit entry with a session, a request id and an IP address on a readable object
- **WHEN** a non-admin lists the scoped audit trail
- **THEN** the row carries its action, actor and changes, and carries no `session`, `request` or `ipAddress`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Audit\ReadableAuditTrailListerTest::testTheScopedRowWithholdsSessionRequestAndIp

### Requirement: The history of one object is readable by whoever may read that object

The per-object history, `GET /api/objects/{register}/{schema}/{id}/audit-trails`
and its older sibling `GET /api/objects/{register}/{schema}/{id}/logs` (the same
answer, for the same caller, through the same redaction),
SHALL be readable by a non-admin caller if and only if that caller may read the
object itself (decision 14 Oct 2026). Readability SHALL be decided by the read
path of the object GET, `ObjectService::find()` with RBAC and multitenancy on,
so that a grant, a schema rule, a register rule, a draft, a deleted object and
an organisation boundary mean here what they mean on the object. When that read
is refused the history SHALL answer 404, the answer the object GET gives, so the
route does not confirm that an object exists to somebody who may not see it.
The doelbinding guard of the object GET SHALL apply to the history as well. An
anonymous caller SHALL receive 401. An administrator SHALL read the history as
before. The instance-wide and register-wide listings (`GET /api/audit-trails`,
`GET /api/audit-trails/{id}`, `GET /api/audit-trails/statistics`,
`GET /api/audit-trails/export`) SHALL stay admin-only. Every other surface that
shows one object's entries, such as the audit-trail integration leaf
(`GET /api/objects/{register}/{schema}/{id}/integrations/audit-trail`) and the
merged activity feed, SHALL read them through this reader path, for every caller.

#### Scenario: the integration leaf shows the history as the reader path gives it

- **GIVEN** a caller who may read an object, and an entry on it whose change set holds a property behind a read rule the caller does not meet, with a session and an IP address
- **WHEN** they list the object's audit-trail integration leaf
- **THEN** the entry carries no value of that property and no `session`, `request` or `ipAddress`
- **AND** a caller who may not read the object, or whose read the doelbinding guard refuses, gets no entries
- @e2e exclude covered by tests/Unit/Service/Integration/AuditTrailProviderReaderPathTest.php::testAReaderGetsTheEntryWithoutTheHiddenPropertyOrTheSession (phpunit)

#### Scenario: a reader of the object gets its history

- **GIVEN** a case handler who may read a case object, and audit entries on that object
- **WHEN** they request the object's audit trail
- **THEN** the response is 200 with the object's entries
- **AND** the entries are read by the uuid of the object the read check resolved
- @e2e exclude covered by tests/Unit/Controller/AuditTrailObjectHistoryForReadersTest.php::testAReaderOfTheObjectGetsItsHistory (phpunit)

#### Scenario: a caller who may not read the object gets 404

- **GIVEN** a non-admin user for whom the object read is refused
- **WHEN** they request the object's audit trail
- **THEN** the response is 404 and no audit entry is read
- @e2e exclude an API answer asserted on the controller; asserted by phpunit:Controller\AuditTrailObjectHistoryForReadersTest::testAUserWhoMayNotReadTheObjectGets404AndNoEntryIsRead

#### Scenario: an administrator reads the history as before

- **GIVEN** an administrator
- **WHEN** they request an object's audit trail
- **THEN** the entries are returned unfiltered, with their session, request and IP address, and the reader path is not used
- @e2e exclude covered by tests/Unit/Controller/AuditTrailObjectHistoryForReadersTest.php::testAnAdministratorReadsTheHistoryAsBefore (phpunit)

#### Scenario: the instance-wide listings stay admin-only

- **GIVEN** a non-admin user who is not in the auditor group
- **WHEN** they request the instance-wide audit trail, one entry by id, the statistics or the export
- **THEN** the response is 403
- @e2e exclude admin API gates with no screen of their own; asserted by phpunit:Controller\AuditTrailControllerTest::testIndexReturns403WhenNonAdmin, Controller\AuditTrailControllerTest::testShowReturns403WhenNonAdmin, Controller\AuditTrailControllerTest::testStatisticsReturns403WhenNonAdmin and Controller\AuditTrailAccessGoldenTest::testANonAdministratorMayNotExportNorReadASubjectTrail

### Requirement: An administrator can name one auditor group that reads the instance-wide trails

An administrator SHALL be able to name one Nextcloud group, stored as the app
config key `auditor_group` and set through `PUT /api/settings/auditor-group`
(`{group}`, an empty string clears it; admin-only, `GET` the same url reads it),
whose members read the instance-wide audit and search trails without being
administrators: a privacy officer reviewing the processing register (AVG Art 30)
or a security analyst reading search patterns. The reads it opens are, on the
audit trail, `index`, `show`, `statistics`, `integrity`, `verify`,
`processingActivities` and `subjectAuditTrail`, and on the search trail `index`,
`show`, `panels`, `statistics`, `popularTerms`, `activity`, `registerSchemaStats`
and `userAgentStats`. Export, cleanup and every delete SHALL stay admin-only. With
no group set, which is where every instance starts, these reads SHALL answer as
before: administrators only, 401 for an anonymous caller, 403 for anyone else.
A group that does not exist, or the admin group itself, SHALL be refused with 400.
Decision (#2001, 8 Dec 2026): one admin-set auditor group.

#### Scenario: an auditor reads the instance-wide audit trail

- **GIVEN** an administrator has set the auditor group to `auditors`
- **AND** a non-admin user in `auditors`
- **WHEN** they request the instance-wide audit trail, the processing register or the search trail statistics
- **THEN** the response is 200
- @e2e exclude covered by tests/Unit/Controller/AuditorGroupAccessTest.php::testAnAuditorReadsTheInstanceWideAuditTrail and tests/Unit/Controller/AuditorGroupAccessTest.php::testAnAuditorReadsTheProcessingRegister and tests/Unit/Controller/AuditorGroupAccessTest.php::testAnAuditorReadsTheSearchTrailStatistics (phpunit)

#### Scenario: an auditor cannot export or delete

- **GIVEN** a member of the auditor group who is not an administrator
- **WHEN** they request the audit-trail export or the search-trail clear-all
- **THEN** the response is 403
- @e2e exclude covered by tests/Unit/Controller/AuditorGroupAccessTest.php::testAnAuditorCannotExportTheAuditTrail and tests/Unit/Controller/AuditorGroupAccessTest.php::testAnAuditorCannotClearTheSearchTrail (phpunit)

#### Scenario: without an auditor group only administrators read

- **GIVEN** no auditor group is set
- **WHEN** a non-admin user requests the instance-wide audit trail
- **THEN** the response is 403
- @e2e exclude covered by tests/Unit/Controller/AuditorGroupAccessTest.php::testWithoutAnAuditorGroupOnlyAdministratorsRead (phpunit)

#### Scenario: an unknown group cannot be named

- **WHEN** an administrator sets the auditor group to a group that does not exist, or to `admin`
- **THEN** the response is 400 and the stored group is unchanged
- @e2e exclude covered by tests/Unit/Service/Audit/AuditorGroupTest.php::testTheEndpointStoresReadsAndRefusesWithoutChangingTheStoredGroup and ::testTheAdminGroupIsRefused (phpunit)

### Requirement: An object's history withholds from its reader what the object withholds

When a non-admin reads an object's history, every entry SHALL be stripped of
`session`, `request` and `ipAddress`, and its `changed` payload SHALL NOT carry
the old or new value of a property the caller may not see on the object. A
property is withheld when the render path withholds it from this caller:
`writeOnly` (top-level or a declared nested path), a property `authorization.read`
rule the caller does not satisfy, or a field hidden by the object's lifecycle
state. The `@self` copies of a withheld property (its keys in the relations
mirror, and the name, description, summary or image field the schema copies
from it) SHALL be withheld with it. A free-text search SHALL match the payload
the reader is given, and a reader SHALL NOT filter or sort on `changed`,
`session`, `request` or `ip_address`, so that neither can tell them whether a
withheld property ever held a value.

#### Scenario: a property hidden from the reader is absent from the history

- **GIVEN** a schema whose `interneAantekening` property may be read only by the group `redactie`, and an update entry that changed `interneAantekening` and `titel`
- **WHEN** a reader of the object outside `redactie` requests its history
- **THEN** the entry's `changed` carries `titel` and does not carry `interneAantekening`
- **AND** the relations mirror under `@self` carries no key of `interneAantekening`
- @e2e exclude an API answer asserted on the controller; asserted by phpunit:Controller\AuditTrailObjectHistoryForReadersTest::testPropertiesHiddenFromTheReaderAreFilteredFromEveryEntry

#### Scenario: a write-only value never reaches the reader

- **GIVEN** a schema with a `writeOnly` property `apiToken`, and an entry that changed it
- **WHEN** a reader of the object requests its history
- **THEN** the entry's `changed` does not carry `apiToken`
- @e2e exclude an API answer asserted on the controller; asserted by phpunit:Controller\AuditTrailObjectHistoryForReadersTest::testPropertiesHiddenFromTheReaderAreFilteredFromEveryEntry

#### Scenario: a search cannot find a withheld value

- **GIVEN** an entry whose only match for a search term is the old value of a property hidden from the reader
- **WHEN** the reader searches the object's history for that term
- **THEN** the entry is not returned and the total is 0
- @e2e exclude backend read-path behaviour of the scoped audit list, no screen of its own; asserted by phpunit:Service\Audit\ReadableAuditTrailListerTest::testASearchCannotFindAWithheldValue

### Requirement: An app counts and lists the audit actions it writes under its own prefix

An app that writes its own audit rows, such as portaliq's proof records (`portaliq.login`, `portaliq.download`), SHALL be able to count them per action without loading the rows, and an administrator SHALL be able to list every action of one prefix at once. `AuditTrailMapper::countByActionPrefix($prefix)` MUST answer the lifetime row count per full action for the actions that start with the prefix, in one grouped query. The list filter `action=<prefix>.*` MUST answer every row whose action starts with the prefix. The prefix MUST match literally: `_` and `%` are not wildcards. An exact `action` filter MUST keep filtering exactly. Source: DECISIONS row 5 (portaliq audit trail move).

#### Scenario: counts per action of one prefix

- **GIVEN** audit rows `portaliq.login` (twice), `portaliq.logout`, `portaliq.download`, `create` and `portal_q.login`
- **WHEN** `countByActionPrefix('portaliq.')` is called
- **THEN** it answers `portaliq.login` 2, `portaliq.logout` 1 and `portaliq.download` 1, and nothing else
- @e2e exclude {mapper-level contract for sibling apps, asserted in tests/Unit/Db/AuditTrailActionPrefixTest.php}

#### Scenario: the admin list filters on an action prefix

- **GIVEN** the same rows
- **WHEN** the audit trail is listed with `action=portaliq.*`
- **THEN** it answers the four `portaliq.` rows only

### Requirement: The audit history of one object is read through an index

The audit trail table SHALL carry an index on `(object_uuid, created)`, so a read of one object's history (the history tab, revert, `AuditTrailMapper::findChangesForObject()`) is an index lookup and not a scan of the whole table.

#### Scenario: an upgrade adds the index once

- **GIVEN** an instance whose `openregister_audit_trails` has no index on `object_uuid`
- **WHEN** the app is upgraded
- **THEN** the table has the index `or_audit_obj_uuid_created` on `object_uuid`, `created`, and a second run of the migration adds nothing
- @e2e exclude {schema change, asserted in tests/Unit/Migration/Version1Date20261003090000Test.php; the query plan was measured on the dev instance (planninq live pass, 3 Oct 2026)}

### Requirement: Every user-facing read of an object is logged as a read

`GetObject::find()` (`lib/Service/Object/GetObject.php`) SHALL write an audit trail entry with action `read` for every object it returns, on any schema, sensitive or not, while the instance setting `auditTrailsEnabled` is on (default on, `lib/Service/Settings/ConfigurationSettingsHandler.php:327`). The entry SHALL be written through `ReadHistoryService::registerAuditRead()` (`lib/Service/Interaction/ReadHistoryService.php`), the one read registration, which reads the setting and falls back to on when it cannot be read. The entry MUST name the reader and the object and MUST NOT carry a field diff (`AuditTrailMapper::buildAuditTrail()` treats `read` as a no-new-state action). A caller that loads an object as part of another operation MUST be able to skip the entry: `find()` takes `$_audit` (default `true`), passed through by `ObjectService::find()`, and `findSilent()` never logs. The scoped audit list's access check is such a caller (`ObjectReadAccess::readableUnlogged()`): it shows history entries, not the object. Read entries MUST NOT be throttled or merged: each audited read is its own row, and features built on reads (the `_recent` lens) collapse repeats at query time. The audit statistics and chart count `read` beside create, update and delete, so `/audit-trails` shows who viewed a record.

#### Scenario: opening a record writes a read entry

- **GIVEN** audit trails are enabled and user `medewerker-1` may read object `inwoner-123`
- **WHEN** `medewerker-1` opens the object through `GET /api/objects/{register}/{schema}/inwoner-123`
- **THEN** the audit trail MUST hold a new entry with action `read`, user `medewerker-1` and object `inwoner-123`
- **AND** the entry MUST carry no changed fields
- @e2e exclude {read logging is a backend side effect; asserted by reading /api/audit-trails after a GET, no page renders the write}

#### Scenario: an internal load skips the entry

- **GIVEN** audit trails are enabled
- **WHEN** a flow node invocation loads its subject object only to check the boundary, calling `find()` with `_audit: false` (`lib/Controller/FlowNodeRunController.php:402`)
- **THEN** no `read` entry MUST be written for that load
- @e2e exclude {internal call path with no page; covered by ReadHistoryServiceTest and ReadRegistrationWiringTest}

#### Scenario: the instance setting switches read logging off

- **GIVEN** the retention setting `auditTrailsEnabled` is `false`
- **WHEN** any user opens an object
- **THEN** no `read` entry MUST be written
- @e2e exclude {instance setting read on the server; no page renders the absence of an entry}

#### Scenario: opening the same record twice writes two entries

- **GIVEN** audit trails are enabled
- **WHEN** a user opens the same object twice within one minute
- **THEN** the audit trail MUST hold two `read` entries
- @e2e exclude covered by tests/Unit/Db/AuditTrailMapperDeferredReadTest.php::testOpeningTheSameObjectTwiceWritesTwoRows (phpunit)

### Requirement: Sortable headers on OpenRegister's own lists sort

A header the schemas list or the audit trail list marks sortable SHALL sort
the list when clicked, both ways, and SHALL show that state (`aria-sort`).
The schemas list SHALL keep newest first until a header is chosen. The audit
trail list SHALL sort on the server by the action, timestamp, object,
register, user and schema columns, and SHALL keep the chosen sort while
paging.

#### Scenario: Sort schemas by title

- GIVEN the schemas "Zaak", "adres" and "Besluit"
- WHEN the administrator clicks the Title header
- THEN the list reads "adres", "Besluit", "Zaak"
- AND a second click reverses it
- @e2e tests/e2e/ci/schemas-list-sort-by-title-ui.spec.ts

#### Scenario: Sort the audit trail by user and page on

- GIVEN the audit trail sorted by User ascending
- WHEN the administrator opens page 2
- THEN the request asks for `sort=user_name&order=ASC`
- @e2e tests/e2e/ci/audit-trail-admin-page-ui.spec.ts

### Requirement: Read entries are shown only to the groups named for them

A `read` audit entry SHALL be given to a non-admin caller of an object's
history or of the readable feed only when the caller is in one of the groups
the setting `audit.readEventsVisibleTo` lists. An administrator SHALL always be
given read entries. With no group named, no non-admin caller SHALL be given
them. Without a user, with an unreadable setting or when the group lookup
fails, read entries SHALL NOT be given. An object's history SHALL answer
`readEventsVisible` saying whether its caller is given read entries, and its
`total` SHALL count only the entries the caller is given.

#### Scenario: a handler outside the named groups
- GIVEN `audit.readEventsVisibleTo` is `["dossiq-sensitive"]` and a case whose history holds a read and an update
- WHEN a handler who may read the case but is not in `dossiq-sensitive` reads its history
- THEN the history holds only the update, `total` is 1 and `readEventsVisible` is false
- @e2e exclude an API answer asserted on the controller; asserted by phpunit:Controller\AuditTrailObjectHistoryForReadersTest::testAReaderOutsideTheNamedGroupsDoesNotSeeWhoReadTheObject

#### Scenario: a member of a named group
- GIVEN the same setting and case
- WHEN Pieter, in `dossiq-sensitive`, reads the history
- THEN it holds the read and the update and `readEventsVisible` is true
- @e2e exclude an API answer asserted on the controller; asserted by phpunit:Controller\AuditTrailObjectHistoryForReadersTest::testAMemberOfANamedGroupSeesWhoReadTheObject

#### Scenario: an administrator
- GIVEN no group is named
- WHEN an administrator reads the history
- THEN read entries are given and `readEventsVisible` is true
- @e2e exclude an API answer asserted on the controller; asserted by phpunit:Controller\AuditTrailObjectHistoryForReadersTest::testAnAdministratorReadsTheHistoryAsBefore

### Requirement: The audit totals per register and schema are read through an index

The audit trail SHALL carry an index on (register, schema, size), so that the
totals of every register and schema (row count and summed size) are read from
the index alone, without visiting the rows.

#### Scenario: the dashboard reads its audit totals
- **GIVEN** an audit trail with 27,000 rows
- **WHEN** the totals per register and schema are read
- **THEN** the read SHALL be answered from the index
- @e2e exclude {an index has no screen; covered by Version1Date20261129070000Test and the live EXPLAIN in the PR}

#### Scenario: the upgrade runs twice
- **GIVEN** the index exists
- **WHEN** the migration runs again
- **THEN** nothing SHALL change
- @e2e exclude {a migration has no screen; asserted by phpunit:Migration\Version1Date20261129070000Test::testASecondRunChangesNothing}

### Requirement: A read entry names the access rule that let the reader see the object

Every `read` audit entry written by `ReadHistoryService::registerAuditRead()` SHALL carry a `ruleDigest` and a `ruleVersion`. `ruleDigest` SHALL be the 64-character hex SHA-256 of the canonical JSON of the schema authorization rule that granted the read: the first rule in the schema's `read` list the reader matched, with its `group` and `match` conditions as declared, not as resolved for this reader. `ruleVersion` SHALL be the schema's version at the time of the read. When no rule mediated the read (an administrator, the object's owner, or a schema without read rules), `ruleDigest` and `ruleVersion` SHALL be `null`. The digest SHALL be computed by one helper, so the same rule gives the same digest on every read path that writes a read entry, and a different rule gives a different digest.

#### Scenario: A read under a row-level rule records that rule
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** schema `melding` has the read rule `{ "group": "behandelaars", "match": { "afdeling": "$activeDepartment" } }`
- **AND** user `alice` is in group `behandelaars` and her department matches melding `m-123`
- **WHEN** `alice` opens `m-123` through `GET /api/objects/{register}/melding/m-123`
- **THEN** the new `read` entry carries `ruleDigest` equal to the SHA-256 of that rule's canonical JSON
- **AND** `ruleVersion` equal to the schema's current version

#### Scenario: The digest does not depend on the reader
- **GIVEN** the rule above and users `alice` and `bob` in different departments
- **WHEN** each opens a melding of their own department
- **THEN** both `read` entries carry the same `ruleDigest`
- @e2e exclude covered by tests/Unit/Service/Audit/ReadRuleResolverTest.php::testTheDigestDoesNotDependOnTheReader (phpunit)

#### Scenario: Different rules give different digests
- **GIVEN** schemas `melding` and `dossier` with different read rules
- **WHEN** one user opens an object of each
- **THEN** the two `read` entries carry different `ruleDigest` values
- @e2e exclude covered by tests/Unit/Service/Audit/ReadRuleResolverTest.php::testDifferentRulesGiveDifferentDigests (phpunit)

#### Scenario: A read no rule mediated records no digest
- **GIVEN** an administrator opens a melding
- **WHEN** the `read` entry is written
- **THEN** its `ruleDigest` and `ruleVersion` are `null`
- @e2e exclude covered by tests/Unit/Service/Audit/ReadRuleResolverTest.php::testAnAdministratorsReadNamesNoRule (phpunit)

#### Scenario: An auditor proves which rule was in force
- **GIVEN** a `read` entry with `ruleDigest` D and `ruleVersion` V
- **AND** the schema's read rule has changed since
- **WHEN** an auditor takes the schema at version V and computes the digest of the rule that matched
- **THEN** the result equals D
- @e2e exclude an audit property with no screen of its own; asserted by phpunit:Db\AuditTrailReadRuleEntryTest::testABuiltReadEntryCarriesTheRuleDigestAndVersion (a read entry stores ruleDigest and ruleVersion) and phpunit:Service\Audit\RuleDigestTest::testKeyOrderDoesNotChangeTheDigest with testAChangedRuleChangesTheDigest (recomputing the digest of the same rule gives the same value, a changed rule a different one)

### Requirement: The rule digest is part of the hash chain

`ruleDigest` and `ruleVersion` SHALL enter the canonical JSON that the audit hash chain hashes, in the chain's key order, when they are present. When an entry has neither field, they SHALL be left out of the canonical JSON entirely, so an entry written before this requirement hashes exactly as it did and the chain still verifies end to end.

#### Scenario: A chain across old and new entries verifies
- **GIVEN** a chain whose early entries were written before the two columns existed and whose later entries carry a `ruleDigest`
- **WHEN** `GET /api/audit-trails/verify` is called
- **THEN** the chain verifies as valid end to end
- @e2e exclude verification endpoint with no page of its own; covered by a chain verification test

#### Scenario: Tampering with a digest breaks the chain
- **GIVEN** a sealed `read` entry with a `ruleDigest`
- **WHEN** its `ruleDigest` is changed directly in the database
- **THEN** chain verification fails at that entry
- @e2e exclude covered by tests/Unit/Service/AuditHashReadRuleChainTest.php::testTamperingWithASealedRuleBreaksTheChainAtThatEntry (phpunit)

### Requirement: The readable audit list can be narrowed to one register

`GET /api/audit-trails/readable` SHALL accept `register`, a register id, and
SHALL then list only entries of that register. A `register` that is not a whole
number SHALL be ignored. The filter SHALL NOT widen what the caller may read.

#### Scenario: An app lists its own register's entries

- **GIVEN** entries in registers 5 and 6 the caller may read
- **WHEN** the caller asks for `/api/audit-trails/readable?register=5`
- **THEN** the trail is queried with register 5 only
- @e2e exclude covered by tests/Unit/Controller/ReadableAuditTrailRegisterFilterTest.php::testARegisterIdNarrowsTheQuery (phpunit)

#### Scenario: A register that is not an id is ignored

- **GIVEN** the readable audit list
- **WHEN** the caller passes `register=humaniq`
- **THEN** the list is the same as without the parameter
- @e2e exclude covered by tests/Unit/Controller/ReadableAuditTrailRegisterFilterTest.php::testARegisterThatIsNotAnIdIsIgnored (phpunit)

### Requirement: An emergency grant records its reason and every read made under it (REQ-GSR-006)

Taking an emergency self-granted access SHALL write an audit entry naming
the principal, the record, the verbs granted, the duration and the reason
the principal supplied, on the hash-chained trail where it cannot be edited
afterwards. Every read and write performed under that grant SHALL be audited
as made under it, naming the grant. The entries SHALL survive the expiry of
the grant.

#### Scenario: the reason cannot be edited later

- **GIVEN** an emergency grant taken with a reason
- **WHEN** the audit trail is verified
- **THEN** the entry holding the reason is part of the chain
- @e2e exclude covered by tests/Unit/Db/AuditTrailRegisterEventTest.php::testAnEmergencyGrantReasonIsSealedInTheChainAndCannotBeEditedLater (phpunit)

#### Scenario: what was looked at is on the record

- **GIVEN** a handler reading a record under an emergency grant
- **WHEN** the record's audit trail is read
- **THEN** the read is recorded as made under that grant
- @e2e exclude covered by tests/Unit/Service/Rbac/BreakGlassServiceTest.php::testAUseIsAuditedAsMadeUnderTheGrant (phpunit)

#### Scenario: the trail outlives the grant

- **GIVEN** an expired emergency grant
- **WHEN** the record's audit trail is read
- **THEN** the grant, its reason and the reads made under it are still there
- @e2e exclude {time-dependent, covered by unit tests with a clock fixture}

### Requirement: A history read can leave out actions and actors in the query

The audit trail list SHALL accept `field[notIn]` on an allowlisted column and leave out, before paging, the rows whose
column is one of the named values, compared case-insensitively. A plain list value SHALL keep only the rows whose
column is one of the values. Any other operator SHALL be refused, never read as no filter.

#### Scenario: A busy object's history without reads and System

- **GIVEN** an object with 2,538 `read` rows, 67 `update` rows by `System` and one `file.downloaded` row by fatma.kaya
- **WHEN** a reader asks `/api/objects/{register}/{schema}/{id}/audit-trails?limit=10&action[notIn]=read&user[notIn]=System`
- **THEN** the first page holds the `file.downloaded` row
- **AND** `total` counts only the rows that are left
- @e2e exclude covered by tests/Unit/Db/AuditTrailNotInFilterTest.php::testTheExclusionsApplyBeforeTheLimit (phpunit; on a real SQLite table, action[notIn] and user[notIn] apply before the limit, so the first page holds what is left) and tests/Unit/Db/AuditTrailNotInFilterTest.php::testTheTotalCountsOnlyTheRowsThatAreLeft (phpunit; countTrail answers only the remaining rows)

#### Scenario: An unknown operator

- **WHEN** a caller asks `action[like]=read`
- **THEN** the list is refused rather than answered unfiltered
- @e2e exclude covered by tests/Unit/Db/AuditTrailNotInFilterTest.php::testAnUnknownOperatorIsRefused (phpunit)

### Requirement: An instance-wide audit list with filters

The system SHALL expose a cursor-paginated list over the whole audit trail
with filters on actor, period, action, register, schema and object, and
full-text on the change summary. A non-admin SHALL see only entries of
objects they may read; an admin SHALL see every entry, including those of
deleted objects. The query SHALL be index-backed and SHALL NOT count the
whole table on page load.

#### Scenario: an admin filters by actor and period

- **GIVEN** an admin and a trail with entries by user A yesterday and by user B today
- **WHEN** they list with actor A and a period of the last two days
- **THEN** only A's entries are returned, newest first
- @e2e tests/e2e/ci/audit-log-page.spec.ts

#### Scenario: a handler sees only readable objects' entries

- **GIVEN** a user with read scope on register `cases` only and entries on objects in `cases` and `hr`
- **WHEN** they list the audit trail
- **THEN** the `hr` entries are absent
- @e2e exclude {the RBAC join is covered by unit tests on the mapper}

### Requirement: The filtered audit list exports with its hash chain

The system SHALL export the filtered list as CSV or JSON through the
compliance export path so that `hash` and `previousHash` are present on
every row, and SHALL run the export as a background job with a notification
when the result exceeds 10,000 rows.

#### Scenario: an export carries the chain fields

- **GIVEN** a filtered list of twelve entries
- **WHEN** the admin exports it as CSV
- **THEN** the file has twelve rows and the columns `hash` and `previousHash` are filled on each
- @e2e tests/e2e/ci/audit-log-page.spec.ts

### Requirement: The audit list is a leaf surface

A consuming app SHALL be able to place the instance-wide list through its
manifest and write no list code: a `logs` page over the list's URL that sends
its filters to it, pages by cursor and offers the filtered export.

#### Scenario: a manifest places the audit page

- **GIVEN** a consuming app whose manifest declares a `logs` page with `source` `/apps/openregister/api/audit-trails`, `sourceFilters`, `cursorPagination`, `exportUrl` and `exportFormats`
- **WHEN** a user opens that page
- **THEN** the instance-wide audit list renders with its filter bar and export buttons
- @e2e exclude OpenRegister ships no app manifest with this `logs` page, so no page here can be opened on a stack; the wiring is proven on both sides of the URL. The page side by nextcloud-vue tests/components/CnLogsPageSourceQuery.spec.js (it declares exactly this config: `sourceFilters`, `cursorPagination`, `exportUrl` `/apps/openregister/api/audit-trails/export` and `exportFormats`): "sends the filters, the first cursor and the page size to the URL", "walks forward by nextCursor and back to the cursor before it", "starts over from the first page when a filter changes" and "draws one export button per format and saves the file the URL returns". The route side by tests/Unit/Controller/AuditTrailControllerTest.php::testIndexSuccess, testIndexFiltersOnRegisterSchemaAndPeriod, testIndexWithACursorPagesByKeysetOverTheFilters and testAFilteredExportAnswersTheSelectedRows (phpunit)

### Requirement: Schema and register edits write a sealed audit row

Every create, update and delete of a schema or a register SHALL write one audit trail row through the sealing insert path, on the same hash chain as object changes. The row SHALL carry the action (`schema.created`, `schema.updated`, `schema.deleted`, `register.created`, `register.updated` or `register.deleted`), the entity's id, uuid and organisation, the acting user or `system`, and the cause and run of the write. An update row SHALL list each changed field as a path with its old and new value, diffing schema properties per property and keyword, and SHALL skip fields the server derives. A save that changes nothing SHALL write no row.

#### Scenario: an administrator sees a narrowed property

- **GIVEN** schema `melding` with property `omschrijving` of `maxLength` 200
- **WHEN** a functional administrator changes `maxLength` to 80 in the schema editor
- **THEN** the audit trail holds a row with action `schema.updated`, the administrator as user, and a field entry with path `properties.omschrijving.maxLength`, old 200 and new 80
- **AND** `GET /api/audit-trails/verify` still reports the chain as valid
- @e2e exclude covered by tests/Unit/Service/Audit/EntityEditAuditorTest.php::testANarrowedMaxLengthIsOnePathWithBothValues (phpunit)

#### Scenario: an import names itself as the cause

- **GIVEN** an app update that imports a new version of schema `zaak` through a configuration import
- **WHEN** the import changes the schema's `required` list
- **THEN** the row has action `schema.updated`, cause `import` and the import's run id
- @e2e exclude covered by tests/Unit/Listener/EntityEditAuditListenerTest.php::testAnImportThatChangesRequiredNamesItselfAsTheCause (phpunit)

#### Scenario: deleting a register leaves a row

- **GIVEN** register `archief-oud` with three schemas
- **WHEN** a functional administrator deletes it
- **THEN** a row with action `register.deleted` names its slug, title and version and carries the sha256 of its definition

### Requirement: An edit audit row never carries a credential or a bulk copy

An entity edit row SHALL record a changed value under a key named `password`, `secret`, `token`, `apiKey`, `clientSecret` or `privateKey`, at any depth, as changed with both values masked. It SHALL store a value whose JSON exceeds 2,048 bytes as its sha256 and length. A failure to write the row SHALL be logged at error level and SHALL NOT fail the edit.

#### Scenario: a rotated hook secret is recorded without its value

- **GIVEN** schema `zaak` with a hook whose configuration has `clientSecret`
- **WHEN** a functional administrator replaces the secret
- **THEN** the row lists path `hooks.0.configuration.clientSecret` as changed
- **AND** neither the old nor the new value appears in the row
- @e2e exclude covered by tests/Unit/Service/Audit/EntityEditAuditorTest.php::testARotatedHookSecretIsRecordedWithoutItsValue (phpunit)

### Requirement: Administrators read an entity's change history

`GET /api/schemas/{id}/changes` and `GET /api/registers/{id}/changes` SHALL return that entity's edit rows, newest first, paginated with `_page` and `_limit` up to 100. Both SHALL be administrator-only. The schema detail page SHALL show them in a "Changes" tab and the register detail page in a "Changes" section, to administrators only.

#### Scenario: an administrator opens the changes tab

- **GIVEN** schema `melding` edited three times
- **WHEN** a functional administrator opens the schema detail page and chooses the "Changes" tab
- **THEN** the page lists three entries, newest first, each with who, when, cause and the changed paths with old and new values
- @e2e tests/e2e/ci/audit-trail-admin-page-ui.spec.ts

#### Scenario: a caseworker cannot read the change history
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a signed-in caseworker who is not an administrator
- **WHEN** they call `GET /api/schemas/12/changes`
- **THEN** the response is 403
- **AND** the schema detail page shows them no "Changes" tab

### Requirement: Organisation edits write a sealed audit row (REQ-HSA-010)

Every create, update and delete of an OpenRegister `Organisation` SHALL write one audit trail row through the sealing insert path, with action `organisation.created`, `organisation.updated` or `organisation.deleted`, the organisation's uuid, the acting user or `system`, the cause and run, and for an update each changed field as a path with old and new value. The same masking and size cap as schema rows SHALL apply. A save that changes nothing SHALL write no row.

#### Scenario: a renamed organisation is recorded with who and when
- **GIVEN** organisation `Gemeente Voorbeeld` and a functional administrator
- **WHEN** the administrator renames it to `Gemeente Voorbeeld-Noord` on the organisation page
- **THEN** the audit trail holds a row with action `organisation.updated`, the administrator as user, the moment, and a field entry with path `name`, the old and the new name
- **AND** the administrative view on the audit log page lists that row

#### Scenario: an organisation created by a repair step names its cause
<!-- @e2e exclude Covered by PHPUnit EntityEditAuditListenerTest::testAnOrganisationCreatedByRepairNamesItsCause with the real OrganisationCreatedEvent. -->

- **GIVEN** a repair step that creates the default organisation
- **WHEN** it runs
- **THEN** a row with action `organisation.created`, user `system` and cause `migration` is written

### Requirement: The one trail separates administrative from domain history (REQ-HSA-011)

Every audit row SHALL carry `category` `domain` or `administrative`. Rows for schema, register, organisation and settings actions SHALL be `administrative`; object writes SHALL be `domain`. The migration SHALL backfill the category of existing rows by action. The category SHALL NOT be an input of the row hash, so the chain verifies before and after the backfill. `GET /api/audit-trails` SHALL accept `category` and SHALL default to `domain`. Administrative rows SHALL be readable only with the administrator right, also through any per-object trail endpoint. Administrative rows SHALL get `retentionPeriod` from the setting `audit.administrativeRetention` (default `P10Y`), and domain rows keep the existing retention.

#### Scenario: an auditor reads the administrative change log apart from record history
- **GIVEN** one schema edit, one organisation rename and five object updates
- **WHEN** an administrator opens the audit log page and chooses "Administrative changes"
- **THEN** exactly the schema and organisation rows are listed
- **AND** the default view lists the five object updates and neither administrative row
- @e2e tests/e2e/ci/audit-trail-admin-page-ui.spec.ts

#### Scenario: an object reader does not see administrative rows
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a caseworker who may read objects of schema `melding`, and an administrative row for that schema
- **WHEN** the caseworker calls `GET /api/audit-trails?category=administrative` or reads the schema's object trail
- **THEN** the first returns 403 and the second contains no administrative row

#### Scenario: the backfill does not break the seal
<!-- @e2e exclude Migration; covered by PHPUnit AuditCategoryBackfillTest::testTheChainVerifiesAfterBackfill. -->

- **GIVEN** a sealed chain of mixed rows written before the migration
- **WHEN** the migration backfills `category`
- **THEN** `GET /api/audit-trails/verify` reports the chain valid

#### Scenario: administrative rows keep their own retention

- **GIVEN** `audit.administrativeRetention` set to `P20Y` and the domain retention at `P7Y`
- **WHEN** a schema edit and an object update are written
- **THEN** the schema row expires twenty years on and the object row seven
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Audit\AuditCategoryRetentionTest::testAdministrativeRowsTakeTheirOwnRetention

### Requirement: Append-only schema-write refusals MUST return a structured 405 envelope
The system MUST raise `AppendOnlyException` carrying HTTP code 405 and a machine-readable response body when an UPDATE or DELETE is attempted on an object whose schema is declared `appendOnly: true` (used for audit logs, xAPI statements, compliance attestations where past-record immutability is required). The body MUST let audit-log clients distinguish an "append-only refusal" from a lock (423) or a not-found (404) without parsing the human-readable message.

This is distinct from the audit-trail *API endpoint* 405 (see "Audit trail
entries MUST NOT be deletable or modifiable"), which returns a prose-only
`{"error": "..."}` body; the append-only schema-write refusal carries a stable
error *code* plus schema/operation context.

#### Scenario: toResponseBody envelope shape

- GIVEN an `AppendOnlyException` constructed with
  `schemaIdentifier = "xapi-statements"` and `operation = "delete"`
- WHEN `toResponseBody()` is called
- THEN it MUST return exactly the keys `error`, `message`, `schema`, `operation`
- AND `error` MUST be the canonical code `"SCHEMA_APPEND_ONLY"`
- AND `schema` MUST be `"xapi-statements"`
- AND `operation` MUST be `"delete"`
- @e2e exclude covered by tests/Unit/Exception/AppendOnlyExceptionTest.php::testTheResponseBodyHasExactlyItsFourKeys (phpunit)

#### Scenario: HTTP code and default operation

- GIVEN an `AppendOnlyException` constructed with only a `schemaIdentifier`
- WHEN the exception is inspected
- THEN `getCode()` MUST be `405`
- AND `getOperation()` MUST default to `"update"`
- AND `getMessage()` MUST be
  `"SCHEMA_APPEND_ONLY: Schema \"<schema>\" is append-only; <operation> operations are not permitted."`
- @e2e exclude covered by tests/Unit/Exception/AppendOnlyExceptionTest.php::testTheCodeIs405AndTheOperationDefaultsToUpdate (phpunit)

#### Scenario: Getters expose constructor args

- GIVEN an `AppendOnlyException` constructed with
  `schemaIdentifier = "attestations"` and `operation = "update"`
- WHEN `getSchemaIdentifier()` and `getOperation()` are called
- THEN they MUST return `"attestations"` and `"update"` unchanged
- @e2e exclude covered by tests/Unit/Exception/AppendOnlyExceptionTest.php::testTheGettersReturnTheConstructorArguments (phpunit)

## Current Implementation Status
- **Implemented:**
  - `AuditTrail` entity (`lib/Db/AuditTrail.php`) with fields: uuid, schema, register, object, objectUuid, registerUuid, schemaUuid, action, changed, user, userName, created, organisation, session, request, ipAddress, size, hash, previousHash
  - `AuditTrailMapper` (`lib/Db/AuditTrailMapper.php`) with `createAuditTrail()` method recording create/update/delete actions with user context, session, IP address, and changed fields
  - `AuditHandler` (`lib/Service/Object/AuditHandler.php`) orchestrating audit trail creation during object operations
  - Referential integrity actions logged with specific action types: `referential_integrity.cascade_delete`, `referential_integrity.set_null`, `referential_integrity.set_default`, `referential_integrity.restrict_blocked` (in `ReferentialIntegrityService`)
  - `RevertHandler` (`lib/Service/Object/RevertHandler.php`) uses audit trail for object reversion
  - AuditTrail controller for listing/viewing entries
  - Cryptographic hash chaining: `AuditHashService` computes SHA-256 hashes, `AuditTrailMapper.insert()` chains hashes automatically
  - Immutability enforcement: PUT/DELETE on audit trail API endpoints return HTTP 405
  - Hash chain verification endpoint: `GET /api/audit-trails/verify`
  - Export functionality: `GET /api/audit-trails/export` (JSON/CSV)
- **NOT implemented:**
  - 10-year retention configuration (no retention period settings per register)
  - Archive mechanism for old entries (no partitioning or separate archive table)
  - Sensitive data read auditing (no `read` action logging; only mutations are recorded)
- **Partial:**
  - The existing AuditTrail records most of the required metadata including hash chaining and immutability guarantees

## Standards & References
- **GDPR Article 30** — Processing records requirement
- **NEN 2082** — Records management (audit trail requirements)
- **Archiefwet 1995** — Dutch archival law (long-term retention)
- **BIO (Baseline Informatiebeveiliging Overheid)** — Government information security baseline (logging requirements)
- **RFC 6962** — Certificate Transparency (hash chain model reference)
- **W3C PROV-O** — Provenance ontology (for audit trail semantics)
- **Common Criteria (ISO 15408)** — Security audit logging requirements

## Nextcloud Integration Analysis

- **Status**: Implemented in OpenRegister
- **Existing Implementation**: `AuditTrail` entity with comprehensive fields including hash and previousHash for chain integrity. `AuditTrailMapper` with `createAuditTrail()` recording all mutations and automatic hash chain computation on insert. `AuditHashService` for SHA-256 hash computation and chain verification. `AuditHandler` orchestrates audit trail creation. `AuditTrailController` for listing/viewing/exporting/verification/verwerkingsregister/inzageverzoek. `RevertHandler` uses audit trail for object reversion. Referential integrity actions logged with specific action types.
- **Nextcloud Core Integration**: The `AuditTrail` entity extends NC's `Entity` base class, `AuditTrailMapper` extends `QBMapper`. Events fired via `IEventDispatcher`. Should implement `IProvider` for NC's Activity app stream to surface audit entries in the NC activity feed. Consider integrating with NC's `ILogger` for system-level audit logging.
- **Recommendation**: Mark as implemented. Consider implementing `IProvider` for the Activity app to surface audit entries in NC's activity stream. 10-year retention and sensitive data read auditing are documented as not-yet-implemented enhancements.
