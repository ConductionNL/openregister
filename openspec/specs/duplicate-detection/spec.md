# duplicate-detection Specification

## Purpose
Find records in one register and schema that describe the same thing. A schema declares how its objects are matched, OpenRegister scores pairs of stored objects against those rules, a form can check a candidate against the stored objects before it saves, and the schema decides what a strong match does at create: warn, or block unless an allowed group overrides it.

## Requirements

### Requirement: Declarative duplicate detection over a register/schema
OpenRegister SHALL provide a DI-resolvable service `DuplicateDetectionService` exposing
`findDuplicates(register, schema, matchRules?, threshold?)` that returns scored
duplicate-candidate pairs for objects in a given register and schema. Each returned pair
SHALL carry `objectA`, `objectB`, a `score` in `[0,1]`, and a `matchedOn` list of the fields
that matched strongly. The candidate set SHALL be loaded through the object query path so that
it is RBAC- and tenant-scoped under the calling user's session, and SHALL be bounded by a
maximum candidate cap. Match rules SHALL be declared via a schema annotation
`x-openregister-dedup` (registered in `Schema::ANNOTATION_VOCABULARY`, shape-validated at
import with a malformed annotation degrading to a non-fatal warning) and used when the caller
omits `matchRules`; a caller MAY pass `matchRules` to override them ad hoc. Each match rule
declares a `field`, a `method` of `exact` (byte-identical), `normalized` (case/whitespace/
accent-folded equality), or `levenshtein` (`1 - editDistance/maxLen`), and an optional numeric
`weight` (default 1). A rule's (and a blocking key's) `field` MAY be a dotted path (e.g.
`goldenRecord.email`) to address a value nested under the object payload's top level; resolution
SHALL traverse each dot-separated segment in order and yield `null` (never throw) as soon as any
segment is missing or its container is not an array, and a plain, dot-free key SHALL resolve
identically to a direct top-level read. The pair score SHALL be the weight-normalised mean of
per-rule similarities; a pair SHALL be reported only when its score is at or above the effective
`threshold` (the caller's value, else the annotation's, else `0.85`). The annotation MAY
declare `blockingKeys`; when present, only objects sharing an equal normalised composite
blocking token SHALL be compared, so detection does not degrade to an all-pairs scan; blocking
keys are resolved through the same dot-path-aware accessor as match-rule fields. The
similarity primitives MUST be pure and null-safe (non-scalar or absent operands yield `0.0`),
and the service MUST be empty-safe (fewer than two candidates, or no usable rules, returns an
empty result).

#### Scenario: Near-duplicate pair is flagged
- **WHEN** `findDuplicates` runs over a schema with match rules on `email` (`exact`) and `name` (`normalized`) and two objects share the same email and case-insensitively-equal names
- **THEN** the result MUST contain exactly one pair for those two objects
- **AND** the pair's `score` MUST meet the threshold and `matchedOn` MUST include `email` and `name`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Search\Service\Quality\DuplicateDetectionServiceTest::testFindsNearDuplicatePair

#### Scenario: Below-threshold pairs are excluded
- **WHEN** two objects differ on every match field so their weighted score is below the threshold
- **THEN** the result MUST NOT contain that pair
- @e2e exclude a scoring rule with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Quality\DuplicateDetectionServiceGoldenTest::testGolden (the candidate-check cases record which pairs reach the cut-off; seen red with the cut-off ignored)

#### Scenario: Fewer than two candidates returns empty
- **WHEN** the register/schema contains zero or one object
- **THEN** the result MUST be empty
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Search\Service\Quality\DuplicateDetectionServiceTest::testEmptyWhenTheSchemaHoldsNoObjects (zero objects) and ::testEmptyWhenFewerThanTwoObjects (one object)

#### Scenario: Match rules fall back to the schema annotation
- **WHEN** `findDuplicates` is called with `matchRules` omitted and the schema declares `x-openregister-dedup` match rules
- **THEN** the declared rules MUST be used to score candidates
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Search\Service\Quality\DuplicateDetectionServiceTest::testRulesFromAnnotationWhenNoneSupplied (no caller rules: the schema's email rule pairs two objects whose names differ in case, score 1.0)

#### Scenario: Blocking keys restrict comparison
- **WHEN** the annotation declares a blocking key and two otherwise-matching objects have different blocking-key values
- **THEN** those two objects MUST NOT be compared and MUST NOT appear as a pair
- @e2e exclude a scoring rule with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Quality\DuplicateDetectionServiceGoldenTest::testGolden (the sweep cases with blocking keys record the pairs; seen red with every object put in one bucket)

#### Scenario: No usable rules returns empty
- **WHEN** neither the caller nor the schema annotation provides any well-formed match rule
- **THEN** the result MUST be empty
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Search\Service\Quality\DuplicateDetectionServiceTest::testNoRulesAnywhereReturnsEmpty

#### Scenario: Candidate loading is access-scoped
- **WHEN** the candidate set is loaded for detection
- **THEN** it MUST be retrieved through the RBAC- and tenant-scoped object query path under the calling user's session
- @e2e exclude server-side candidate read with no screen of its own; PHPUnit DuplicateDetectionServiceGoldenTest records every candidate read as ObjectService::findAll with no _rbac or _multitenancy override, the session-scoped query path; what a steward may not read never reaches the duplicates page

#### Scenario: Match rule resolves a nested dot-path field
- **WHEN** a match rule declares `field: "goldenRecord.email"` (`exact`) and two objects share the same value at `object.goldenRecord.email`, with different top-level `email` values (or none at all)
- **THEN** the two objects MUST be compared on the nested value and MUST be flagged as a pair when the score meets the threshold
- **AND** `matchedOn` MUST include `"goldenRecord.email"`
- @e2e exclude pure field resolution with no screen of its own; PHPUnit DuplicateDetectionServiceTest::testNestedDotPathMatchRuleFindsDuplicate

#### Scenario: Blocking key resolves a nested dot-path field
- **WHEN** the annotation declares `blockingKeys: ["goldenRecord.postalCode"]` and two objects share an equal value at `object.goldenRecord.postalCode`
- **THEN** the two objects MUST land in the same blocking bucket and be eligible for comparison
- @e2e exclude pure field resolution with no screen of its own; PHPUnit DuplicateDetectionServiceTest::testNestedDotPathBlockingKeyPartitionsCandidates (the page-level blocking result is the e2e of 'Blocking keys restrict comparison')

#### Scenario: Missing segment in a nested path resolves to null, not an error
- **WHEN** a match rule declares `field: "goldenRecord.email"` and an object's payload has no `goldenRecord` key at all (or `goldenRecord` is not an array)
- **THEN** the resolved value for that object MUST be `null`
- **AND** the comparison MUST proceed without throwing, scoring that field `0.0` similarity for the pair
- @e2e exclude pure field resolution with no screen of its own; PHPUnit DuplicateDetectionServiceTest::testMissingNestedSegmentResolvesToNullWithoutThrowing

#### Scenario: Plain top-level field resolution is unchanged
- **WHEN** a match rule or blocking key declares a plain, dot-free field name (e.g. `"email"`)
- **THEN** resolution MUST behave exactly as a direct top-level array read, with no change in outcome from prior behaviour
- @e2e exclude pure field resolution with no screen of its own; PHPUnit DuplicateDetectionServiceTest::testPlainTopLevelFieldBackwardCompatUnaffected (top-level fields are what duplicate-candidates-page.spec.ts pairs on)

### Requirement: A candidate can be checked against the stored objects before it is saved

`POST /api/objects/{register}/{schema}/dedup-check` SHALL score an unsaved
candidate body against the schema's stored objects with the declared rules,
RBAC- and tenant-scoped and bounded by the candidate cap, SHALL return the
matches with score, matched rules and matched fields, and SHALL save
nothing.

#### Scenario: an intake form is warned

- **GIVEN** a schema with dedup rules on `requester` and `subject` and one stored object matching both
- **WHEN** a candidate with the same values is checked
- **THEN** the stored object is returned with a strong score and both fields named
- @e2e exclude {proposal only; the dossiq change duplicate-warning-at-intake adds the form e2e}

### Requirement: A schema declares what a strong match does at create

`x-openregister-dedup` MAY declare `onCreate` (`warn` by default or
`block`) and `overrideGroups`. With `block`, a create whose candidate
strongly matches a stored object SHALL be refused with 409 and the matches,
unless the caller is in an override group and sends `_dedupOverride=true`,
in which case the create SHALL succeed and SHALL be audited with the matched
objects.

#### Scenario: a blocked create is refused

- **GIVEN** `onCreate: "block"` and a strongly matching stored object
- **WHEN** a user outside the override groups creates the candidate
- **THEN** the response is 409 listing the match and nothing is saved
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Quality\DedupCreatePolicyTest::testBlockRefusesAndNamesTheMatch

#### Scenario: an override is on record

- **GIVEN** the same schema and a user in an override group
- **WHEN** the user creates with `_dedupOverride=true`
- **THEN** the object is saved and its audit trail holds a `dedup.overridden` entry naming the matched object
- @e2e exclude covered by tests/Unit/Search/Service/Quality/DedupCreatePolicyTest.php::testOverrideInsideTheGroupPassesAndReturnsTheMatches and tests/Unit/Search/Service/Quality/DedupCreatePolicyTest.php::testOverrideIsOnTheAuditTrail (phpunit)

### Requirement: A reviewed pair is recorded as not a duplicate and stops being offered (REQ-DMD-003)

Two objects SHALL be recordable as reviewed and not the same. The record
SHALL carry both uuids in a canonical order, the actor, a reason, the moment
and a fingerprint of the property values that were compared. The duplicate
scorer SHALL exclude a pair whose fingerprint still matches its dismissal,
and SHALL offer the pair again once the fingerprint differs. A dismissal
SHALL be reversible by a caller in the declared group, and both the
dismissal and its reversal SHALL be on the audit trail.

#### Scenario: the same false pair is not offered twice

- **GIVEN** two objects the scorer pairs, dismissed as not a duplicate
- **WHEN** the candidate list is read again with neither object changed
- **THEN** the pair is absent from the list
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Quality\DuplicateDismissalExclusionTest::testADismissedPairIsNotOffered

#### Scenario: a changed record is offered again

- **GIVEN** the same dismissed pair
- **WHEN** one of the two objects changes a compared property and the candidate list is read
- **THEN** the pair is offered again
- @e2e exclude covered by tests/Unit/Service/Quality/DuplicateDismissalExclusionTest.php::testAChangedRecordIsOfferedAgain (phpunit)

#### Scenario: a dismissal names who made it

- **GIVEN** a dismissed pair
- **WHEN** an administrator reads the dismissal
- **THEN** it names the actor, the reason and the moment
- @e2e exclude no screen reads a dismissal back (the duplicates page has no dismissal list); PHPUnit DismissedPairStoreTest::testDismissalNamesWhoWhyAndWhen asserts actor, reason and moment on the stored row

### Requirement: A nominated property warns when its value already exists (REQ-DMD-004)

A property MAY carry `x-openregister-unique-hint`, validated at schema save
against the properties the schema declares. A create or an update whose
value for that property already exists on another object of the same schema
SHALL return a warning naming the objects that hold it, RBAC- and
tenant-scoped and bounded by the same candidate cap as the duplicate check.
The write SHALL still succeed: the hint is an alert, not a constraint. A
schema that requires a refusal declares `onCreate: "block"`, which is a
different declaration and keeps its meaning.

#### Scenario: a second case on the same KvK number is noticed at once

- **GIVEN** a schema nominating `kvkNumber` and an existing object holding `69599084`
- **WHEN** a second object is saved with the same value
- **THEN** the save succeeds and the response warns, naming the existing object
- @e2e exclude the warning is an API response field no OpenRegister screen renders (the leaf app's intake form shows it); PHPUnit UniqueHintCheckerTest::testASecondRecordOnTheSameValueWarns and ObjectsControllerUniqueHintWarningsTest::testADuplicateIsAWarningNotARefusal; an API check is Newman's job

#### Scenario: the warning fires on an update too

- **GIVEN** the same schema and an existing object holding the value
- **WHEN** another object is updated to that value
- **THEN** the response warns, naming the existing object
- @e2e exclude the warning is an API response field no OpenRegister screen renders; PHPUnit UniqueHintCheckerTest::testTheWarningFiresOnAnUpdate; an API check is Newman's job

#### Scenario: a hint on an undeclared property is refused at schema save

- **GIVEN** a schema nominating a property it does not declare
- **WHEN** the schema is saved
- **THEN** the save fails with HTTP 422 naming the property
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Search\Service\Quality\UniqueHintAnnotationValidatorTest::testUndeclaredPropertyIsRefusedByName

#### Scenario: the warning respects what the caller may see

- **GIVEN** an existing object holding the value that the caller may not read
- **WHEN** the caller saves an object with the same value
- **THEN** the response reports that a match exists without naming the object
- @e2e exclude needs a second user and an object they may not read, which the test stack does not seed; asserted by phpunit:Service\Quality\UniqueHintCheckerTest::testAnUnreadableHolderIsReportedWithoutBeingNamed (one warning, not visible, no matches named)

### Requirement: Every extracted file carries a text signature (REQ-NDT-001)

When `TextExtractionService` stores a file's text chunks it SHALL store a 128-value MinHash signature over word 5-shingles of the normalised text (lower-cased, whitespace folded, punctuation stripped), the shingle count and the text's SHA-256. Under 50 shingles there is no signature and the file is `tooShort`. A re-extraction SHALL replace the signature and deleting the chunks SHALL delete it. The same text SHALL give the same signature on every instance.

#### Scenario: a re-extracted file gets a fresh signature

- **GIVEN** a file with a stored signature
- **WHEN** its text changes and it is re-extracted
- **THEN** exactly one signature is stored for it and it matches the new text
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Quality\TextSignatureExtractionTest::testReExtractionReplacesTheSignature

#### Scenario: a cover note is not signed

- **GIVEN** a file whose text has 20 words
- **WHEN** it is extracted
- **THEN** no signature is stored and the file is reported as `tooShort` in any grouping
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Quality\TextSignatureTest::testAShortTextIsNotSigned and Search\Service\Quality\TextGroupsTest::testThreeCopiesFormOneGroup

### Requirement: Near-identical documents are grouped by their text (REQ-NDT-002)

`GET /api/files/near-duplicates` SHALL take one scope (`objectIds`, `folderId` or `fileIds`, at most 5000 files, else 400), drop unreadable files before comparing, and return `groups[{representative, members[{fileId, similarity, identicalText}]}]` and `notCompared[{fileId, reason}]` (`noText`, `tooShort`, `notExtracted`). Pairs SHALL come from banding (32 bands of 4 rows), grouped at or above `duplicates.textThreshold` (default 0.9, 0.5 to 1). The earliest created file represents a group.

#### Scenario: a forwarded mail, its reply and its print are grouped
- **GIVEN** three files on one object: `mail.eml`, `fw-mail.eml` that adds a forward header, and `mail.pdf` printed from the first, plus an unrelated `besluit.pdf`
- **WHEN** a reviewer asks for near duplicates of that object
- **THEN** one group holds the three mail files with `mail.eml` as representative and a similarity of at least 0.9 for each
- **AND** `besluit.pdf` is in no group
- @e2e exclude GET /api/files/near-duplicates has no screen of its own; PHPUnit NearDuplicateEndpointTest::testReadableNearIdenticalFilesOfAnObjectAreGrouped, TextGroupsTest::testThreeCopiesFormOneGroup and TextGroupsTest::testTheEarliestFileRepresents; an API check is Newman's job

#### Scenario: a file the caller may not read is not revealed

- **GIVEN** two near-identical files, one in an object the caller may not read
- **WHEN** the caller asks with both file ids
- **THEN** no group is returned and the unreadable file appears nowhere in the response
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Controller\NearDuplicateEndpointTest::testAnUnreadableFileIsLeftOutBeforeComparing

#### Scenario: a scan without text is said not compared

- **GIVEN** a scanned PDF with no extracted text
- **WHEN** it is in the scope
- **THEN** it is listed under `notCompared` with reason `noText`, not silently absent
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Controller\NearDuplicateEndpointTest::testAFileWithoutTextIsNamedNotCompared

### Requirement: A schema can declare text similarity as a match rule (REQ-NDT-003)

`x-openregister-dedup` SHALL accept a match rule with `method: text` and no `field`, which compares two objects by the highest signature similarity between their attached files. `findDuplicates()` SHALL score such a rule like any other rule, and the existing duplicates review SHALL list the resulting pairs with `matchedOn` containing `text`.

#### Scenario: the duplicates review shows a text duplicate

- **GIVEN** a schema whose dedup annotation holds `{method: text}` and two objects whose attached PDFs are near-identical
- **WHEN** an officer opens the duplicates review for that schema
- **THEN** the pair is listed with `matchedOn` `["text"]`
- @e2e exclude the pair needs extracted text signatures of near-identical PDFs, which the e2e stack does not seed; asserted through the review's own endpoint by phpunit:OCA\OpenRegister\Tests\Unit\Service\Quality\DuplicateTextRuleTest::testTwoObjectsWithNearIdenticalFilesArePaired (DuplicateController::index lists the pair with matchedOn ["text"])
