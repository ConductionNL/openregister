## ADDED Requirements

### Requirement: The processing purpose report is a report template
OpenRegister MUST ship the report template `processing-purpose-report`. It MUST count the audit trail entries the signed-in user may read per purpose, and an entry without a declared purpose MUST be counted under the key `null`, not left out. The template MUST be offered to the `admin` group only. OpenRegister MUST NOT serve a purpose report from code of its own.

#### Scenario: The template gives the same figures
- **WHEN** the template renders over a fixture of entries written under purposes `brp` and `hr`, and some under none
- **THEN** the groups are `brp`, `hr` and `null` with the counts the retired `countByPurpose` gave for that fixture
- @e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportAuditTrailPurposeTest::testEntriesAreCountedPerPurposeAndTheUnattributedUnderNull}

#### Scenario: Every entry is in one group
- **WHEN** the template renders a total and the groups per purpose over the same period
- **THEN** the groups add up to the total
- @e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportAuditTrailPurposeTest::testTheTotalOfThePurposeGroupsIsEveryEntryOfThePeriod}

#### Scenario: The app's own purpose report code is gone
- **WHEN** the routes are listed
- **THEN** `/api/avg/purposes/report` is not among them
- @e2e exclude {a removed route; asserted by the route table snapshot in phpunit:Architecture}
