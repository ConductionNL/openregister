# gdpr-data-subject-rights Specification

## Purpose
How the instance handles a data subject's request under the GDPR. A request is an object with a status lifecycle and a legal deadline, served by an RBAC and tenant scoped service whose fulfilment is audited. Erasure honours legal holds, is previewed with counts and runs only from an approved preview through the recorded destruction, and a data subject can take a machine readable export of their own data.

## Requirements

### Requirement: Data-subject-request object model with status lifecycle
OpenRegister SHALL provide a generic `dataSubjectRequest` object model
(shippable as an OR register + schema) capturing a data-subject request under
GDPR / AVG. The object SHALL carry: a `subjectId` (the subject identifier value,
e.g. email or another identifier), an optional `subjectType`, a `type` drawn
from the GDPR rights taxonomy (`access` = art-15, `rectification` = art-16,
`erasure` = art-17, `restriction` = art-18, `portability` = art-20, `objection`
= art-21), a `status`, a `receivedAt`, and the deadline fields `dueAt` /
`extendedUntil`. The `status` field SHALL be governed by an
`x-openregister-lifecycle` annotation with initial state `received`, working
states `verifying` and `in-progress`, and final states `fulfilled`, `refused`,
`closed`. The model SHALL be jurisdiction-neutral: it SHALL NOT mandate any
Dutch-specific field (no BSN, no AP complaint reference, no FG/DPO naming).

#### Scenario: A new data-subject request starts in the received state
- **GIVEN** the `dataSubjectRequest` schema is installed
- **WHEN** a request is created with a `subjectId`, a `type` of `access`, and a `receivedAt`
- **THEN** its `status` MUST be `received`
- **AND** its `dueAt` MUST equal `receivedAt` plus one month
- @e2e exclude covered by tests/Unit/Settings/DsarDeadlineTrackingCalculationsTest.php::testANewDataSubjectRequestStartsInTheReceivedState and tests/Unit/Controller/DsarCaseControllerActionsTest.php::testCreateStampsTheBaseDeadlineOneMonthAfterReceipt (phpunit)

#### Scenario: The lifecycle annotation governs allowed status transitions
- **GIVEN** a `dataSubjectRequest` in status `received`
- **WHEN** the lifecycle transition `startVerifying` is applied
- **THEN** the status MUST move to `verifying`
- **AND** a transition from a final state (`fulfilled`/`refused`/`closed`) MUST be rejected by the lifecycle engine

### Requirement: EU art-12 legal-deadline computation
OpenRegister SHALL provide a pure, dependency-free deadline helper implementing
the EU GDPR art-12(3) timing: the base response deadline is one month from the
date the request was received; the deadline MAY be extended **once** by a
further two months when a reason is supplied; and a deadline is overdue when the
reference time is at or after the (possibly extended) deadline. The helper SHALL
be deterministic and unit-testable without a database or Nextcloud runtime.

#### Scenario: Base deadline is one month from receipt
- **GIVEN** a request received on a given date
- **WHEN** the due date is computed
- **THEN** the due date MUST be exactly one month after the received date
- @e2e exclude service behaviour with no screen of its own (deadline maths, subject discovery, erasure and audit chain run in PHP and over the API); asserted by DataSubjectDeadlineTest::testComputeDueAtAddsOneMonth (the Cases tab shows the stamped deadline: gdpr-dsr-cases-deadline.spec.ts)

#### Scenario: A single extension adds two months
- **GIVEN** a request with a computed base due date and an extension reason
- **WHEN** the deadline is extended
- **THEN** the extended deadline MUST be exactly two months after the base due date
- **AND** a second extension attempt MUST be rejected (the deadline may be extended only once)
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Gdpr\DataSubjectDeadlineTest::testExtendAddsTwoMonthsToBaseDueDate and phpunit:Service\Gdpr\DataSubjectDeadlineTest::testASecondExtensionIsRefused

#### Scenario: A handler extends a case's deadline once
- **GIVEN** a data-subject-request case with a `dueAt` and no `extendedUntil`, and a handler who may act on it
- **WHEN** the handler sends `POST /api/gdpr/cases/{id}/extend` with a `reason` (the Cases tab's "Extend deadline by two months" action)
- **THEN** the case MUST record `extendedUntil` = `dueAt` + two months and `extensionReason` = the reason
- **AND** a request without a reason, or on a case without a readable `dueAt`, MUST be refused with 400 and change nothing
- **AND** a second extension MUST be refused with 409, and the Cases tab MUST show the extension reason and no further extend action

#### Scenario: Overdue detection
- **GIVEN** a request whose due date is in the past relative to a reference time
- **WHEN** overdue status is evaluated
- **THEN** it MUST report overdue
- **AND** a request whose due date is in the future MUST report not-overdue
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Gdpr\DataSubjectDeadlineTest::testIsOverdueWhenReferenceIsPastDeadline and phpunit:Service\Gdpr\DataSubjectDeadlineTest::testIsNotOverdueWhenDeadlineInFuture

### Requirement: Consumable RBAC + tenant scoped data-subject-request service
OpenRegister SHALL expose a `DataSubjectRequestService` that any app can resolve
via dependency injection to fulfil data-subject rights on behalf of an
authenticated (non-admin) handler. Unlike the admin-only `DsarService`, this
service SHALL apply RBAC and tenant (organisation) scoping to all discovery and
fulfilment so a caller only ever reaches objects it is authorised to read or
mutate. The service SHALL reuse the existing `GdprEntity` PII index
(`openregister_entities` ⋈ `openregister_entity_relations`) for cross-register
discovery and SHALL attribute its writes to the configured DSAR
processing-activity so the immutable audit trail records them.

#### Scenario: findSubjectData returns a subject's objects across registers, RBAC-scoped
- **GIVEN** a data subject whose personal data is indexed in objects across two registers
- **WHEN** `findSubjectData()` is called for that subject with RBAC scoping enabled
- **THEN** it MUST return the subject's objects from both registers that the caller is authorised to read
- **AND** objects the caller is not authorised to read MUST NOT be returned
- @e2e exclude service behaviour with no screen of its own (deadline maths, subject discovery, erasure and audit chain run in PHP and over the API); asserted by DataSubjectRequestServiceTest::testFindSubjectDataIsRbacScopedAcrossRegisters

#### Scenario: An access export assembles the subject's data into a portable bundle
- **GIVEN** a data subject with indexed objects
- **WHEN** `assembleAccessExport()` is called for that subject (art-15 / art-20)
- **THEN** it MUST return a bundle containing the subject's discovered objects in a portable, serialisable shape
- **AND** the bundle MUST record which PII attributes triggered each object's inclusion
- @e2e exclude service behaviour with no screen of its own (deadline maths, subject discovery, erasure and audit chain run in PHP and over the API); asserted by DataSubjectRequestServiceTest::testAssembleAccessExportBuildsBundle

### Requirement: Erasure honours legal hold and is mode-parameterised
The service's `erase()` operation (art-17) SHALL accept an erasure **mode**
parameter selecting between field-level pseudonymisation and whole-object
soft-delete, because consuming apps differ on the correct erasure behaviour; the
mode SHALL NOT be hard-coded. Erasure SHALL respect retention: any object under
an active legal hold (`RetentionService::hasActiveLegalHold()`) or in an
immutable archival status (`vernietigd` / `overgebracht`) SHALL NOT be erased and
SHALL be reported back to the caller as withheld (`held`) rather than silently
skipped or falsely reported as erased. Erasure SHALL support a dry-run that
reports what would be erased and what is held without mutating anything.

#### Scenario: Erasure skips an object under legal hold and reports it as held
- **GIVEN** a subject with two matching objects, one of which has an active legal hold
- **WHEN** `erase()` runs (not a dry run)
- **THEN** the object without a hold MUST be erased
- **AND** the object under legal hold MUST NOT be erased
- **AND** the held object MUST be reported in the result as `held` (withheld due to retention), not as `erased`
- @e2e exclude service behaviour with no screen of its own (deadline maths, subject discovery, erasure and audit chain run in PHP and over the API); asserted by DataSubjectRequestServiceTest::testEraseRespectsLegalHold

#### Scenario: Erase mode is selectable
- **GIVEN** a subject with a matching object
- **WHEN** `erase()` is called with mode `whole-object`
- **THEN** the object MUST be soft-deleted (its `deleted` metadata set)
- **AND WHEN** `erase()` is called with mode `pseudonymise`
- **THEN** the subject's matching field values MUST be pseudonymised in place rather than the whole object soft-deleted
- @e2e exclude service behaviour with no screen of its own (deadline maths, subject discovery, erasure and audit chain run in PHP and over the API); asserted by DataSubjectRequestServiceTest::testEraseModesBehaveDifferently

### Requirement: Immutable audit of request fulfilment
OpenRegister SHALL capture all fulfilment writes performed by
`DataSubjectRequestService` (rectify, erase, restriction, objection) and all
lifecycle transitions of the `dataSubjectRequest` object in its existing
immutable, hash-chained audit trail (`AuditTrailMapper` + `AuditHashService`),
attributed to the configured DSAR processing activity, so the handling of a
data-subject request is independently verifiable after the fact.

#### Scenario: A fulfilment write produces an attributed audit row
- **GIVEN** the DSAR processing activity is configured
- **WHEN** the service rectifies or erases an object for a subject
- **THEN** the object write MUST carry the DSAR processing-activity attribution so the audit trail records it under that activity
- @e2e exclude service behaviour with no screen of its own (deadline maths, subject discovery, erasure and audit chain run in PHP and over the API); asserted by DataSubjectRequestServiceTest::testRectifyAttributesDsarProcessingActivity

### Requirement: An erasure is previewed with counts before it runs (REQ-DSR-001)

Before an erasure runs, the system SHALL report how many objects, files,
timeline entries and party records it would touch, split into what would
be erased, what would be pseudonymised, and what is protected by a legal
hold or a retention period. The preview SHALL write nothing. An item whose
hold cannot be resolved SHALL be counted as protected and named.

#### Scenario: the gemeente can answer the subject honestly

- **GIVEN** a data subject present on twelve objects, four of them under retention
- **WHEN** the erasure is previewed
- **THEN** eight are reported as erasable, four as protected, and nothing is written
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Gdpr\Erasure\ErasurePreviewServiceTest::testTheGemeenteCanAnswerTheSubjectHonestly

#### Scenario: an unresolvable hold is protected, not erased

- **GIVEN** an object whose retention cannot be resolved
- **WHEN** the preview runs
- **THEN** it is counted as protected and named
- @e2e exclude covered by tests/Unit/Service/Gdpr/Erasure/ErasurePreviewServiceTest.php::testAnUnresolvableHoldIsProtectedNotErased (phpunit)

### Requirement: An erasure runs from an approved preview through the recorded destruction (REQ-DSR-002)

An erasure SHALL run only from an approved preview, and everything it
destroys SHALL go through the recorded destruction of the delete window.
The destruction record SHALL name the data subject request that caused it.
The audit of the erasure SHALL survive the erasure.

#### Scenario: one destruction path, one record

- **GIVEN** an approved erasure preview
- **WHEN** it runs
- **THEN** each destroyed item has a destruction record naming the request
- @e2e exclude covered by tests/Unit/Service/Gdpr/Erasure/ErasureRunnerTest.php::testOneDestructionPathOneRecord (phpunit)

#### Scenario: an unapproved erasure does not run

- **GIVEN** a preview that has not been approved
- **WHEN** the erasure is started
- **THEN** it is refused and nothing is written
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Gdpr\Erasure\ErasurePreviewStoreTest::testAnUnapprovedErasureDoesNotRun

### Requirement: A data subject takes their own machine readable export (REQ-DSR-003)

A data subject, or a handler acting for them, SHALL be able to take
everything the instance holds about that subject in a machine readable
form. The export SHALL be produced as a background job, delivered as a
file carrying its own expiry, and recorded on the audit trail with the
requester and the subject.

#### Scenario: article 20 is answered without a database export

- **GIVEN** a data subject present in several registers
- **WHEN** their own export is requested
- **THEN** a machine readable file is produced holding what the instance holds about them

#### Scenario: the file does not live forever

- **GIVEN** a delivered subject export past its expiry
- **WHEN** the link is used
- **THEN** it is refused
- @e2e exclude {expiry over time, covered by unit tests with a clock fixture}

### Requirement: The archival anonymisation runs through the pseudonymise primitive (REQ-AAO-005)

An archival anonymisation SHALL execute through the existing erasure
primitive's field-level pseudonymisation path, driven by the schema's
declared anonymisation profile rather than by a request parameter. There
SHALL be one implementation that removes, replaces, pseudonymises and
generalises property values, used by both the data subject's erasure and the
archival outcome, so the two cannot treat the same property differently.

#### Scenario: one implementation, two callers

- **GIVEN** a schema with an anonymisation profile
- **WHEN** the same property is anonymised once through an erasure and once through the archival pass
- **THEN** the resulting value is identical

#### Scenario: the profile drives it, not the request

- **GIVEN** an archival anonymisation request naming properties outside the profile
- **WHEN** it runs
- **THEN** only the profile's properties are treated
- @e2e exclude archival planning with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Archival\AnonymisationProfileDrivesTest::testOnlyTheProfilesPropertiesAreTreated (a property list riding in the payload and the annotation is ignored, only the profile's naam and postcode change; seen red with the service removing the properties the request named)

### Requirement: The trail keeps the act and loses the values (REQ-AAO-006)

Anonymising SHALL remove the anonymised property values from the stored
diffs of the audit trail, SHALL write an entry naming the act, its actor or
pass, the decision that authorised it and the properties affected, and SHALL
re-seal the hash chain over the result. The chain SHALL verify afterwards,
and the removal SHALL itself be visible as an act on the chain. No other
audit entry SHALL be altered.

#### Scenario: the chain still verifies

- **GIVEN** a record whose audit diffs held the anonymised values
- **WHEN** it is anonymised and the chain is verified
- **THEN** the verification passes
- @e2e exclude service behaviour with no screen of its own (deadline maths, subject discovery, erasure and audit chain run in PHP and over the API); asserted by AuditTrailAnonymisationTargetTest::testTheChainVerifiesAfterTheResealAndTheActIsOnIt

#### Scenario: the removal is itself on the record

- **GIVEN** the same record
- **WHEN** its audit trail is read
- **THEN** an entry names the anonymisation, its authorisation and the properties affected
- @e2e exclude service behaviour with no screen of its own (deadline maths, subject discovery, erasure and audit chain run in PHP and over the API); asserted by AuditTrailAnonymisationTargetTest::testTheChainVerifiesAfterTheResealAndTheActIsOnIt (the act entry, its actor and object)

#### Scenario: unrelated entries are untouched

- **GIVEN** the same record with audit entries about other properties
- **WHEN** it is anonymised
- **THEN** those entries are unchanged
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Archival\AuditTrailAnonymisationTargetTest::testUnrelatedEntriesAreUnchanged

### Requirement: Discovery also finds records through schema-declared subject id fields

`DataSubjectRequestService` discovery (subject data, the access export and erasure) SHALL, besides the PII entity index, find every object whose value in a field its schema declares under `x-openregister-processing.subjectIdFields` equals the subject id, matched exactly. When a type is given, it SHALL search only the fields declared under that type. A list-valued field SHALL match when it contains the id.

#### Scenario: a learner's enrolments are in the access export

- **GIVEN** a schema `inschrijving` with `x-openregister-processing.subjectIdFields: {"learnerId": "learnerId"}` and three enrolments whose `learnerId` is `5b1c…`, none of them with a detected entity
- **WHEN** `assembleAccessExport("5b1c…", "learnerId")` is called by a handler who may read them
- **THEN** the bundle contains the three enrolments
- **AND** each records `subjectFields` with type `learnerId` and field `learnerId` as the reason for inclusion
- @e2e exclude {service consumed by apps; task 2.1 adds the unit test, task 2.3 the Newman case}

#### Scenario: no fuzzy match on an id

- **GIVEN** an enrolment whose `learnerId` is `5b1c-aaaa`
- **WHEN** discovery runs for `5b1c` in `ilike` mode
- **THEN** that enrolment is not returned through its declared field
- @e2e exclude covered by tests/Unit/Service/Gdpr/DataSubjectRequestServiceDeclaredFieldsTest.php::testNoFuzzyMatchOnAnId (phpunit)

### Requirement: Each discovered object records what included it

Results from the entity index and from the declared subject id fields SHALL be merged per object, so an object found by both is listed once, and each object SHALL record what included it: its detected entities, its declared subject fields, or both.

#### Scenario: an object found by both sources is listed once with both reasons

- **GIVEN** an enrolment whose `learnerId` is the subject id and whose text holds a detected entity of the same subject
- **WHEN** the subject's data is discovered
- **THEN** the enrolment is listed once
- **AND** it carries both `gdprEntities` and `subjectFields`
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Gdpr\DataSubjectRequestServiceDeclaredFieldsTest::testAnObjectFoundByBothSourcesCarriesBothReasons

### Requirement: Declared-field results are scoped and held like entity-index results

RBAC, tenant scoping and legal holds SHALL apply to objects found through a declared subject id field exactly as to objects from the entity index.

#### Scenario: an erasure reaches records keyed on the id

- **GIVEN** the same enrolments, one of them under a legal hold
- **WHEN** `erase()` runs for the subject in pseudonymise mode
- **THEN** the two enrolments without a hold are pseudonymised through the audited write path
- **AND** the held one is reported as held and left unchanged
- @e2e exclude covered by tests/Unit/Service/Gdpr/DataSubjectRequestServiceDeclaredFieldsTest.php::testAnErasureReachesRecordsKeyedOnTheId (phpunit)

#### Scenario: a record the handler may not read stays out

- **GIVEN** an enrolment keyed on the subject in an organisation the handler does not belong to
- **WHEN** the handler requests the subject's data
- **THEN** that enrolment is not returned
- @e2e exclude covered by tests/Unit/Service/Gdpr/DataSubjectRequestServiceDeclaredFieldsTest.php::testARecordTheHandlerMayNotReadStaysOut (phpunit)

### Requirement: Discovery also finds drafts that carry the subject id

A draft holds half-filled form input, and its creation listeners are held until it leaves draft (openregister#4633), so the entity index never sees it. The declared-field discovery SHALL therefore ask every search for drafts too (`_drafts: any`), so an access or erasure request also finds a draft whose schema-declared subject id field holds the subject. RBAC and tenant scoping SHALL apply unchanged: a draft the handler may not read stays out, as any other record (openregister#4708, Ruben's decision of 8 December 2026: a draft-aware pass plus audit redaction).

#### Scenario: a draft enrolment keyed on the subject is found

- **GIVEN** a schema that declares `learnerId` as a subject id field, and a draft enrolment whose `learnerId` is the subject
- **WHEN** the handler requests the subject's data
- **THEN** the declared-field search asks for drafts too and the draft enrolment is among the hits
- @e2e exclude discovery runs in PHP and over the API, no screen of its own; asserted by phpunit:Service\Gdpr\DataSubjectRequestServiceDeclaredFieldsTest::testADraftEnrolmentKeyedOnTheSubjectIsFound

### Requirement: A data-subject request also finds the subject in drafts

The entity index is filled by the detector when an object is created or updated, and a draft holds those listeners until it leaves draft, so a name or an e-mail address typed into a half-filled form is never indexed. Discovery SHALL therefore also read the drafts of every register and schema, and only the drafts (`_drafts: true`, the list lens's drafts-alone value; RBAC and tenant scoping as for every other source) and keep each draft that holds the subject in a text value at any depth. Under the `exact` match mode the subject SHALL stand as a whole word (no letter or digit right before or after it, case-insensitive); under `ilike` any case-insensitive substring SHALL match. The text values that hold the subject SHALL be returned as the hit's matched values with category `draft`, so an erasure scrubs exactly those (openregister#4708).

#### Scenario: an address typed into a draft note is found

- **GIVEN** a draft whose `note` reads `Bel jan@example.nl terug`, and no index entry for it
- **WHEN** the handler requests the data of `jan@example.nl`
- **THEN** the draft is among the hits with that note as a matched value of category `draft`
- @e2e exclude covered by tests/Unit/Service/Gdpr/Subject/SubjectDraftTextIndexTest.php::testEveryTablesDraftsAreReadScopedAndTheHoldingValuesReturned (phpunit)

#### Scenario: an exact request does not match part of a word

- **GIVEN** drafts named `Janssen` and `Jan de Vries`
- **WHEN** the handler requests `jan` in `exact` mode
- **THEN** only `Jan de Vries` is returned; in `ilike` mode both are
- @e2e exclude discovery runs in PHP and over the API, no screen of its own; asserted by phpunit:Service\Gdpr\Subject\SubjectDraftTextIndexTest::testExactIsAWholeWordAndIlikeASubstring

#### Scenario: a published record that mentions the subject is not a draft hit

- **GIVEN** a published object whose free-text `note` mentions the subject, and no index entry for it
- **WHEN** the handler previews an erasure for that subject
- **THEN** the draft pass does not read that object and it is not among the hits, so a whole-object erasure does not destroy it
- @e2e exclude discovery runs in PHP and over the API, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Gdpr\Subject\SubjectDraftTextIndexTest::testTheSearchAsksTheLensForDraftsAlone (every table search asks the list lens for drafts alone, so a published row is never read or text-scanned; seen red with the `_drafts` filter dropped from the search)

### Requirement: A removed draft leaves no values in the audit trail

A draft is removed for good and no tombstone of unsent input is kept (form-destination), but its saves wrote audit entries holding what was typed. When a draft is removed, every property of every stored diff of that draft SHALL be redacted through the archival anonymisation primitive (the redaction marker on both sides), one `archival.anonymise` entry SHALL record the act under the removing user or job with decision `draft.removed`, and the hash chain SHALL be re-sealed from the first rewritten row. This SHALL run before the `draft.removed` entry is written, so that entry keeps its facts. A failure SHALL NOT bring the draft back: it is logged with the draft's uuid and the error class only (openregister#4708).

#### Scenario: a typed and cleared value goes too

- **GIVEN** a draft whose create entry holds `phone: 0612345678` and whose later update cleared it
- **WHEN** the draft is removed
- **THEN** both entries carry the redaction marker for `phone` and `name`, an `archival.anonymise` entry names the remover, and the chain is re-sealed
- @e2e exclude {audit chain internals; pinned by DraftTrailRedactionTest::testEveryValueOfEveryEntryIsRedactedAndTheActNamesTheUser}

### Requirement: A carried-out erasure is announced to the apps

When an erasure request that is not a dry run has been carried out through the erase endpoint, the system SHALL dispatch `DataSubjectErasedEvent` with the trimmed subject, the type filter, the erase mode and the erasure summary, so that an app that keeps personal data outside OpenRegister can erase the same subject. A dry run, and a request whose subject is empty after trimming, SHALL dispatch nothing (openregister#20891).

#### Scenario: A carried-out erasure is announced

- **GIVEN** a data-subject erasure request that is not a dry run
- **WHEN** the erase endpoint has carried it out
- **THEN** a `DataSubjectErasedEvent` is dispatched with the subject, the type filter, the erase mode and the summary
- @e2e exclude covered by DataSubjectRequestControllerRectifyEraseTest::testARealEraseDispatchesTheErasedEventWithTheSummary (phpunit)

#### Scenario: A dry run announces nothing

- **GIVEN** a dry-run erasure request
- **WHEN** it is answered
- **THEN** no event is dispatched
- @e2e exclude covered by DataSubjectRequestControllerRectifyEraseTest::testADryRunEraseDispatchesNoEvent (phpunit)

#### Scenario: A blank subject announces nothing

- **GIVEN** an erasure request whose subject is only whitespace
- **WHEN** it reaches the erase endpoint
- **THEN** it is refused as a missing subject, nothing is erased and no event is dispatched
- @e2e exclude covered by DataSubjectRequestControllerRectifyEraseTest::testEraseRejectsAWhitespaceSubjectWith422AndAnnouncesNothing (phpunit)
