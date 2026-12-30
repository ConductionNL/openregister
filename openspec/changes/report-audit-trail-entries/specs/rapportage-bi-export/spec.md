## ADDED Requirements

### Requirement: A report template can list audit trail entries
A template with data source `auditTrail` MAY carry a section of type `entries`. It MUST list each audit trail entry the rendering user may read in the period, one row each, newest first and then the later id first, with the columns the section names from `created`, `action`, `objectUuid`, `objectName`, `user`, `userName` and `changed`. Another column MUST be refused with 400, `ipAddress` included: the scoped audit list withholds an entry's address, session and request from every reader, so the entry list cannot show them. A section over stored objects that asks for an entry list MUST be refused with 400.

#### Scenario: An entry list section on the audit trail
@e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportAuditTrailCountsTest::testAnEntriesSectionListsTheReadableEntriesNewestFirst and ReportAuditTrailEntriesTest}
- GIVEN audit trail entries in a period
- WHEN a template with data source `auditTrail` renders a section of type `entries` with columns `created`, `action`, `objectUuid`, `objectName`, `user` and `changed`
- THEN each readable entry in the period is one row, newest first and then the later id first, the changed column names the changed fields joined by `, `, and every writer renders the rows as a table

#### Scenario: Rights
@e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportAuditTrailCountsTest::testAnEntriesSectionListsTheReadableEntriesNewestFirst (the clerk reads only the entries of objects the clerk may read)}
- GIVEN a user who may not read some objects
- WHEN the user renders the entry list
- THEN entries about those objects are not listed

#### Scenario: A column the trail cannot answer is refused
@e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportAuditTrailCountsTest::testAnEntriesColumnTheTrailDoesNotCarryIsRefusedBeforeTheTrailIsRead}
- GIVEN an entry list with a column the readable audit list does not carry, such as `ipAddress`
- WHEN it renders
- THEN the render is refused with 400 naming the column

### Requirement: A grouped section can keep its largest groups
A `grouped` section over the audit trail MAY carry `limit`, a positive integer. It MUST then show only that many groups, the largest first, then by key. Another value of `limit` MUST be refused with 400.

#### Scenario: A grouped section keeps its largest groups
@e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportAuditTrailCountsTest::testAGroupedSectionWithALimitKeepsItsLargestGroups and testALimitOnATieKeepsTheFirstKeyAndAMalformedLimitIsRefused}
- GIVEN a grouped section with `limit: 10`
- WHEN it renders
- THEN it shows the ten largest groups, ordered by count, largest first, then by key
