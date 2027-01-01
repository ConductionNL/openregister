# enhanced-audit-trail Specification

## Purpose
What the audit trail records and how it stays fast to query. Audit queries, the soft-delete predicate and schema table lookups are index-backed. The trail is written to a configured file sink, a token write names the token, its owner and its consumer, reported content keeps a copy, security-relevant setting changes are announced, a correction is its own act with a reason, edits merge only under an administered window, file metadata is corrected in one form, and a read made on a person's behalf names its cause.

## Requirements

### Requirement: Audit-trail queries are index-backed

Queries against the audit trail filtered by `register`/`schema` SHALL be
supported by a database index (covering statistics and history listings). The
append-only audit table SHALL NOT require a full table scan for
register/schema-scoped reads.

#### Scenario: Register-scoped audit stats use an index

- **WHEN** a register-detail view or dashboard requests audit statistics filtered
  by register (and schema)
- **THEN** the query uses a composite index on `(register, schema)` and does not
  full-scan the audit table
- @e2e exclude {no screen: the index is a schema migration on openregister_audit_trails (Version1Date20261129070000) and a query plan has no UI; asserted by Version1Date20261129070000Test::testItAddsTheCoveringIndex}

### Requirement: The universal soft-delete list predicate is index-backed on all supported databases

The common list predicate `_deleted IS NULL AND _owner = ?` SHALL be supported by
an index on every supported database platform, not only PostgreSQL.

#### Scenario: MySQL/MariaDB list query is indexed

- **WHEN** a list/search query runs on a MySQL/MariaDB install
- **THEN** the `(_deleted, _owner)` predicate is served by a composite index
- @e2e exclude {no screen: the index is DDL issued by MagicTableIndexer on MySQL/MariaDB and an index or query plan has no UI; asserted by MagicTableIndexerCreateTest::testMySqlGetsTheDeletedOwnerIndexAndNoPostgresOnlyIndexes}

### Requirement: Schema-scoped table resolution does not scan the whole catalog

Resolving the magic tables for a schema SHALL filter candidate tables in the
catalog query, not list every table in the database and discard non-matches in
PHP.

#### Scenario: findBySchema filters in the query

- **WHEN** objects are fetched by schema
- **THEN** the `information_schema` lookup is filtered to candidate tables for that
  schema
- @e2e exclude {no screen: the catalog query is SQL built in MagicStatisticsHandler::getRegisterSchemaPairsForSchema for MagicMapper::findBySchemaListed and has no UI; asserted by MagicStatisticsHandlerGoldenTest::testSchemaPairsAreFilteredInTheCatalogQuery and MagicMapperFindBySchemaTest::testListsEveryTableOfTheSchemaWithThePageAndFilter}

### Requirement: The audit trail is written to a configured file sink (REQ-ATS-001)

In addition to the database, audit entries SHALL be written to a
structured file in a configured location and a documented format. The file
SHALL be append-only from the application's side. A failure to write to
the sink SHALL itself be recorded as an audit entry and SHALL be reported
on the operations console.

#### Scenario: the security operations centre can read the trail

- **GIVEN** a configured file sink
- **WHEN** an auditable act happens
- **THEN** an entry appears in the database and a line in the file
- @e2e exclude {no screen: the file line is written by AuditSink to a server-side path the SOC reads, not any page; asserted by AuditTrailMapperSinkShippingTest::testAConfiguredSinkReceivesTheWrittenRow and AuditSinkTest::testAnAuditedActAppearsAsALineInTheFile}

#### Scenario: a broken sink is loud

- **GIVEN** a sink location that cannot be written
- **WHEN** an auditable act happens
- **THEN** the database entry is written, a failure entry is recorded, and the console reports it
- @e2e exclude covered by tests/Unit/Service/Audit/AuditSinkTest.php::testABrokenSinkIsLoudOnceAndCountsTheRest (phpunit; an unwritable sink location records one failure entry for the first miss, counts every unshipped entry and marks the sink unhealthy)

### Requirement: A write made with a token names the token, its owner and its consumer (REQ-ATS-002)

An audit entry for a write made with an API token SHALL name the token,
the principal who owns it and the consumer it belongs to, beside the
before and after values the entry already carries. Request and response
payloads SHALL NOT be stored.

#### Scenario: which integration changed this field

- **GIVEN** a field changed by a call made with a supplier's token
- **WHEN** the entry is read
- **THEN** it names the token, its owner, the consumer, and the value before and after
- @e2e exclude covered by tests/Unit/Service/Audit/TokenAttributionTest.php::testTheEntryNamesTheTokenItsOwnerAndItsConsumer (phpunit)

#### Scenario: no payload copy

- **GIVEN** the same call carrying a body
- **WHEN** the entry is read
- **THEN** no request or response body is present
- @e2e exclude covered by tests/Unit/Service/Audit/TokenAttributionTest.php::testNoRequestOrResponseBodyIsStored (phpunit)

### Requirement: Reported content keeps a copy that removal does not destroy (REQ-ATS-003)

When content is reported for review, the system SHALL copy it at the
moment the report is filed. The copy SHALL be readable only by the
reviewers, SHALL carry its own retention, and a later removal of the
content SHALL name the copy.

#### Scenario: deleting the content does not delete the evidence

- **GIVEN** reported content that is then removed
- **WHEN** a reviewer opens the report
- **THEN** the copy is readable and the removal record names it
- @e2e exclude {no screen: ContentReportService copies and removal notes have no reviewer page in src/; asserted by ContentReportServiceTest::testARemovalIsNotedAndNamesTheCopy and ContentReportServiceTest::testAReviewerCanReadTheCopy}

#### Scenario: the copy is not generally readable

- **GIVEN** the same copy
- **WHEN** a user who is not a reviewer asks for it
- **THEN** it is refused
- @e2e exclude covered by tests/Unit/Service/Audit/ContentReportServiceTest.php::testTheCopyIsNotGenerallyReadable (phpunit)

### Requirement: A security-relevant setting change is announced (REQ-ATS-004)

A setting MAY be marked security relevant. When such a setting changes,
the administrators SHALL be notified, naming the setting, the actor and
the old and new values where neither is a secret. A secret value SHALL be
announced as changed without being quoted.

#### Scenario: the beheerteam hears about it

- **GIVEN** a setting marked security relevant
- **WHEN** it changes
- **THEN** the administrators are notified with the setting, the actor and both values
- @e2e exclude audit behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Audit\SecuritySettingAnnouncerTest::testTheAdministratorsHearWhenAccessControlIsSwitchedOff

#### Scenario: a secret is announced without being shown

- **GIVEN** a security-relevant setting holding a credential
- **WHEN** it changes
- **THEN** the notification says it changed and quotes neither value
- @e2e exclude audit behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Audit\SecuritySettingAnnouncerTest::testASecretIsAnnouncedWithoutEitherValue

### Requirement: A correction is its own act, with a required reason (REQ-RGC-003)

Correcting a core value after the fact SHALL require a correction right
and a reason, and SHALL be recorded as a correction rather than as an
ordinary update. The audit entry SHALL carry the reason and both values. A
principal without the correction right SHALL be refused, naming the right.

#### Scenario: a mis-registered case is corrected, not edited

- **GIVEN** a principal holding the correction right
- **WHEN** they correct a core value with a reason
- **THEN** the value changes and the audit entry is a correction carrying the reason and both values
- @e2e exclude a correction is a service and API write with no screen of its own; asserted by phpunit:Service\Object\CorrectionServiceBehaviourTest::testTheSavesUnsealedEntryIsRelabelled (the save's entry becomes action `correction` and its changed block carries the old and new value of each field next to the reason, right and actor) and Controller\CorrectionsControllerTest::testACorrectionReturnsTheRecordAndItsEntry (a principal with the right gets 200 with the corrected record)

#### Scenario: no reason, no correction

- **GIVEN** the same principal
- **WHEN** they correct a value with no reason
- **THEN** it is refused, naming the requirement
- @e2e exclude a refusal of the correction service and API with no screen of its own; asserted by phpunit:Service\Object\CorrectionServiceBehaviourTest::testABlankReasonOrNoCorrectableValueIsRefused (a blank or missing reason is refused with "A correction needs a reason" before the object is read) and Controller\CorrectionsControllerTest::testNoReasonIsRefusedWithFourHundred (400 with an error naming the reason)

#### Scenario: an auditor can separate corrections from updates

- **GIVEN** a record with four updates and one correction
- **WHEN** the trail is filtered to corrections
- **THEN** one entry is returned
- @e2e exclude a filter of the audit-trail list query; asserted by phpunit:Db\AuditTrailActionPrefixTest::testTheTrailFilteredToCorrectionsListsOnlyTheCorrection (four updates and one correction in the table; the trail filtered to `correction` answers only that entry)

### Requirement: Consecutive edits merge only under an administered window (REQ-RGC-004)

The system SHALL default to recording every edit separately. An
administrator MAY set an aggregation window within which consecutive edits
by one actor on one object are recorded as a single entry, and that entry
SHALL name how many edits it covers.

#### Scenario: order is not merged away by default

- **GIVEN** no aggregation window
- **WHEN** one actor makes two edits a minute apart
- **THEN** two entries are recorded, in order
- @e2e exclude a write-path rule of the audit mapper with no screen of its own; asserted by phpunit:Db\AuditTrailMapperWritePathGoldenTest::testOutcomesMatchGolden, case `merge: no window configured` (two updates by one actor with no window leave two rows, ids 1 then 2, each with its own change)

#### Scenario: a set window says what it merged

- **GIVEN** a window of five minutes
- **WHEN** one actor makes three edits inside it
- **THEN** one entry is recorded, naming three edits
- @e2e exclude a write-path rule of the audit mapper with no screen of its own; asserted by phpunit:Db\AuditTrailMapperWritePathGoldenTest::testOutcomesMatchGolden, case `merge: window merges three updates` (three updates inside the window leave one row whose change records `aggregation.edits` 3), with the cases outside the window (`previous too old`, `different actor`, `previous sealed`) kept as separate rows

### Requirement: A record's file metadata is corrected in one form (REQ-RGC-005)

Every file on an object, with its name and its description, SHALL be
editable and savable together in one act. One audit entry SHALL be written
per file actually changed, and a file left unchanged SHALL write none.

#### Scenario: tidying a dossier before it goes out

- **GIVEN** an object with six files, three of them badly named
- **WHEN** the three are renamed and saved together
- **THEN** all three are renamed and three audit entries are written
- @e2e exclude the one-entry-per-changed-file rule is the server's: the form only sends its rows to PUT .../files/metadata; asserted by phpunit:Files\Service\File\FileMetadataFormHandlerTest::testThreeRenamesWriteThreeEntries (six files, three renamed: three renames, three audit entries, the other three reported unchanged)

#### Scenario: nothing changed, nothing recorded

- **GIVEN** the same form saved with no edits
- **THEN** no audit entry is written
- @e2e exclude the rule is the server's, as for the scenario above; asserted by phpunit:Files\Service\File\FileMetadataFormHandlerTest::testSavingWithNoEditsWritesNothing (a save with no edits renames nothing and writes no audit entry)

### Requirement: A read made on a person's behalf names its cause as a lookup

The audit cause vocabulary SHALL include `lookup`: a read the code made while serving a person, which is not the person opening the object. A `read` row written inside a lookup SHALL carry cause `lookup` and SHALL otherwise be the same row it was before: same action, same actor, same hash chain, same retention. A lookup SHALL only replace the cause `person`; inside an import, a rule, a migration, a scheduled job or a cascade, the row SHALL keep that cause and its run. Like every cause, `lookup` SHALL be derived on the server and SHALL NOT be settable by a client.

<!-- @e2e exclude behaviour with no screen of its own; asserts the lookup cause; the actor is the unchanged request user; asserted by phpunit:Service\WriteCauseTest::testALookupForAPersonIsCausedLookup -->
#### Scenario: a guard reads an object for a person

- **GIVEN** a user acting directly
- **WHEN** a permission guard reads object A inside a lookup
- **THEN** the audit trail holds a `read` row for A with cause `lookup` and the user as actor
- @e2e exclude a cause the server derives on a stored row, with no screen of its own; asserted by phpunit:Db\AuditTrailLookupReadCauseTest::testAGuardsReadInsideALookupIsStoredWithCauseLookupAndTheUser (a read recorded inside a lookup is stored as action `read` for A with cause `lookup` and alice as user) and Service\Object\ObjectUpdateRightsTest::testAsksUpdateOnTheObjectsSchemaWithOwnerAndObject (the update guard reads the object inside a lookup)

#### Scenario: a lookup inside a scheduled job

- **GIVEN** a scheduled job running with cause `scheduled` and run `job-7`
- **WHEN** it reads object A inside a lookup
- **THEN** the `read` row for A carries cause `scheduled` and run `job-7`
- @e2e exclude covered by tests/Unit/Service/WriteCauseTest.php::testALookupInsideAScheduledJobKeepsTheJob (phpunit)

#### Scenario: filtering out lookups

- **GIVEN** an audit trail with `read` rows of cause `person` and `lookup`
- **WHEN** an auditor filters the audit trail on cause `person`
- **THEN** only the reads people made directly are returned
- @e2e exclude {the cause filter is the existing REQ-RCN-001 filter; `lookup` is one more value in it}

### Requirement: Changes to authorisation rules, API tokens and record types are on the audit trail

The audit trail SHALL hold an entry for every administrator action that changes who may do what, not only for changes to records. Creating, changing or deleting a schema or a register, changing a schema's authorisation rules, and creating or revoking an API token SHALL each write one entry naming the actor, the moment, the item changed and what changed. A token value or other secret SHALL never be written to the entry.

#### Scenario: A changed authorisation rule is traceable
- **GIVEN** a schema `meldingen` whose read rule lists the group `behandelaars`
- **WHEN** an administrator adds the group `stagiairs` to that rule
- **THEN** the audit trail holds an entry naming the administrator, `meldingen`, and the rule before and after
- @e2e exclude an audit row written by a listener on the schema update, with no screen of its own; asserted by phpunit:Listener\SchemaAuthorizationAuditListenerTest::testAWidenedReadRuleIsTraceable (adding `stagiairs` to the read rule of `meldingen` writes one `schema.authorization.updated` row naming the administrator, the schema and the rule before and after)

#### Scenario: A revoked token is traceable without its value
- **GIVEN** an API token `koppeling-gis` owned by user `jan`
- **WHEN** an administrator revokes it
- **THEN** the audit trail holds an entry naming the administrator, `koppeling-gis` and `jan`
- **AND** the entry holds no token value

#### Scenario: A deleted record type is traceable
- **GIVEN** a schema `oude-meldingen` without objects
- **WHEN** an administrator deletes it
- **THEN** the audit trail holds an entry naming the administrator and `oude-meldingen`
- @e2e exclude an audit row written when a schema is deleted, with no screen of its own; asserted by phpunit:Service\Audit\EntityEditAuditorTest::testADeletedSchemaIsRecordedWithItsAdministratorAndSlug (deleting `oude-meldingen` writes one `schema.deleted` row naming the administrator and the slug)

### Requirement: Every audit entry names the cause of the write (REQ-RCN-001)

Every audit entry SHALL carry a cause drawn from a closed vocabulary: a
person acting directly, a scheduled job, an import, a migration, a rule, or
a cascade from another write. The cause SHALL be derived on the server from
the acting context and SHALL NOT be settable by a client; a cause supplied
in a request SHALL be ignored and the attempt SHALL be recorded. Where the
cause is a run or another write, the entry SHALL name it, so the entry
points at the import, the job, the rule or the originating write that
produced it. The audit read and the audit export SHALL filter on cause and
on the named run.

<!-- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Db\AuditTrailImportCauseFilterTest::testTheLoadsEntriesAreReturnedAndNoOthers -->
#### Scenario: eight hundred records changed by one load

- **GIVEN** an import that updated eight hundred objects
- **WHEN** the audit trail is filtered on cause `import` for that run
- **THEN** the eight hundred entries are returned and no others

<!-- @e2e exclude behaviour with no screen of its own; asserts cause and originating run on the frame every cascaded audit row is built from; asserted by phpunit:Service\WriteCauseTest::testEveryCascadedWriteNamesTheOriginatingWrite -->
#### Scenario: a cascade names the write that caused it

- **GIVEN** a delete that cascades to five referenced objects
- **WHEN** the audit entry of one of the five is read
- **THEN** its cause is `cascade` and it names the originating write
- @e2e exclude behaviour with no screen of its own (the cause and run on an audit row); asserted by phpunit:Service\Object\ReferentialIntegrityArchivalCascadeTest::testACascadeWritesUnderCauseCascadeNamingTheRootWrite

#### Scenario: a client cannot claim to be a migration

- **GIVEN** a request carrying a cause field
- **WHEN** the object is written
- **THEN** the entry's cause is the one derived from the acting context
- **AND** the attempt to supply a cause is recorded
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\AuditTrailClientSuppliedCauseTest::testAClientSuppliedCauseIsIgnoredAndRecorded

#### Scenario: a create carrying a cause marks the created object only

- **GIVEN** a create request carrying a cause field, with a nested object that cascades
- **WHEN** the objects are written
- **THEN** the audit entry of the created object records the attempt
- **AND** the audit entry of the nested object does not
- @e2e exclude audit behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Db\AuditTrailClientSuppliedCauseTest::testACreateCarriesTheMarkerToo and phpunit:Db\AuditTrailClientSuppliedCauseTest::testAnotherObjectsRowCarriesNoMarker

### Requirement: The cause survives deferred work (REQ-RCN-002)

A write made by a background job on behalf of an earlier act SHALL carry the
cause and the actor of that act, not the system. The cause SHALL travel with
the acting context that deferred listeners already forward to their jobs.

#### Scenario: a projection written overnight still names its origin

- **GIVEN** a save that defers a projection to a background job
- **WHEN** the job writes and the audit entry is read
- **THEN** it names the original actor and the cause of the save that deferred it
- @e2e exclude audit behaviour asserted in unit tests, no screen of its own; asserted by phpunit:BackgroundJob\DeferredProjectionAuditOriginTest::testAProjectionWrittenLaterNamesTheActorAndTheCauseOfTheSaveThatDeferredIt

#### Scenario: a scheduled job with no earlier act reads as scheduled

- **GIVEN** a nightly retention pass with no originating user act
- **WHEN** its writes are audited
- **THEN** the cause is `scheduled job` and names the job
- @e2e exclude {background job, covered by unit tests}

### Requirement: The audit trail page browses, filters and exports entries (REQ-ADS-001)

OpenRegister SHALL offer an audit trail page listing entries newest first with the action, the object, the register and schema, the user and the time, paginated server-side. A sidebar SHALL filter the list by register, schema, action, user and a date range, and SHALL offer to show only entries with changes. An export action SHALL download the entries that match the current filters, in CSV, JSON, XML or TXT, through `GET /api/audit-trails/export`. Opening an entry SHALL show its full record including the changed values before and after. The page and the export SHALL return only entries the caller may read.

#### Scenario: An administrator filters on one object's changes
- **GIVEN** the audit trail page with entries for several schemas
- **WHEN** the administrator picks schema `melding`, action update and a date range in the sidebar
- **THEN** only update entries for `melding` in that range are listed

#### Scenario: The export follows the filters
- **GIVEN** the same filters set
- **WHEN** the administrator exports as CSV
- **THEN** the file holds exactly the filtered entries

#### Scenario: An entry shows what changed
- **GIVEN** an update entry where `status` went from `nieuw` to `in behandeling`
- **WHEN** the administrator opens the entry
- **THEN** the old and the new value of `status` are shown

### Requirement: The audit-trail list counts its total without reading the rows

The total of `GET /api/audit-trails` (without a cursor) SHALL be counted by the
database with the same filters as the listed page, without reading or hydrating
the matching rows. The total SHALL equal the number of rows the unbounded list
with those filters returns.

#### Scenario: a long trail
- **GIVEN** an audit trail of 4,028 rows
- **WHEN** an administrator reads `GET /api/audit-trails?_limit=50`
- **THEN** the answer SHALL hold 50 rows and `total` 4,028 (for the category asked)
- **AND** no more than the 50 listed rows SHALL be read from the database
- @e2e exclude {rows read have no screen; covered by AuditTrailCountTrailTest and the live comparison}
