# content-versioning

## MODIFIED Requirements

### Requirement: Version metadata MUST capture comprehensive context

Every version (audit trail entry) MUST record who made the change, when, from which session and IP address, and optionally why. This metadata MUST be sufficient for compliance auditing under WOO, Archiefwet, and GDPR Article 30.

#### Scenario: Optional change reason
- **GIVEN** the user provides a `_reason` field in the update request body
- **WHEN** the object is saved
- **THEN** the audit trail entry's `changed` field MUST include a `_reason` key with the provided text
- **AND** the reason MUST NOT be stored on the object itself
- **AND** the reason MUST be displayed in the version history UI
- @e2e exclude the reason is carried server-side and rendered by two pure helpers; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\AuditTrailChangeReasonTest::testAnUpdateWithAReasonRecordsItInChanged, phpunit:OCA\OpenRegister\Tests\Unit\Service\ChangeReasonTest and jest:src/modals/objectAuditTrail/auditChangeReason.spec.js

#### Scenario: A reason applies only to the write it was given with
- **GIVEN** an update request with `_reason` `Typo in the address`
- **WHEN** that write runs, and a later write in the same request carries no reason
- **THEN** only the first write's audit entry has `changed._reason`
- **AND** a delete, lock or read entry never carries the reason
- @e2e exclude no screen; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ChangeReasonTest::testAnInnerWriteWithoutAReasonDoesNotInheritTheOuterOne and phpunit:OCA\OpenRegister\Tests\Unit\Db\AuditTrailChangeReasonTest::testADeleteDoesNotTakeTheReason

### Requirement: The system MUST support version comparison with visual diffs

Users MUST be able to compare any two versions (draft vs published, any two historical versions) with field-level diffs. The diff MUST identify added, removed, and modified fields with their old and new values. Served by `GET /api/objects/{register}/{schema}/{id}/versions/diff?from=<version>&to=<version>`; a version is `main`, a semantic version, an audit trail id or a draft key.

#### Scenario: Diff for relation changes
- **GIVEN** version `1.0.2` has relation `assignee` pointing to `contact-1` (name: `Jan de Vries`)
- **AND** version `1.0.5` has relation `assignee` pointing to `contact-2` (name: `Piet Jansen`)
- **WHEN** the user requests a diff between `1.0.2` and `1.0.5`
- **THEN** the diff MUST show the relation change with both the reference IDs and a human-readable summary: `{"assignee": {"old": {"id": "contact-1", "display": "Jan de Vries"}, "new": {"id": "contact-2", "display": "Piet Jansen"}}}`
- **AND** a referenced object the reader may not read MUST have `display: null`, so the diff never reveals its name
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\VersionComparisonTest::testARelationChangeIsNamedOnlyWhereTheReaderMayReadIt, and by newman:openregister-version-diff (tests/integration/openregister-version-diff.postman_collection.json, a default run-all.sh domain), requests 'diff: audit trail id against main names the relation change' and 'diff: two semantic versions'

#### Scenario: The diff withholds what the object withholds
- **GIVEN** a property the reader may not read (a read rule the reader fails, a `writeOnly` flag or a lifecycle hidden field) and an explicit-reveal property
- **WHEN** the reader requests a diff between two versions in which both changed
- **THEN** the property the reader may not read MUST be absent from the diff, with neither its old nor its new value, also with `includeUnchanged=true`
- **AND** the explicit-reveal property's old and new values MUST be masked as they are on the object
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\VersionReadFilterTest::testAHiddenAndAWriteOnlyPropertyAreLeftOutOfTheDiff and phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\VersionReadFilterTest::testAnExplicitRevealValueIsMaskedOnBothSides

#### Scenario: A version the reader does not have
- **GIVEN** a draft key the reader may not see, or a version the audit trail does not hold
- **WHEN** the reader requests a diff with it as `from` or `to`
- **THEN** the response MUST be 404 with no field data
- @e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Controller\VersionsControllerTest::testTheDiffOfAMissingVersionOrUnreadableObjectIs404, and by newman:openregister-version-diff, requests 'diff: an audit trail id the object does not have is 404' and 'diff: a draft key the reader does not have is 404'
