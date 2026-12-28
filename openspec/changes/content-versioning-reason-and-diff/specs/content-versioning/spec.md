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
