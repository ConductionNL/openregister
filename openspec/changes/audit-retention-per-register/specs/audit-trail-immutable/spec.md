## MODIFIED Requirements

### Requirement: The audit trail MUST support minimum 10-year retention
Audit trail entries MUST be retained for at least 10 years, with configurable retention periods per register. A register sets its period as `auditRetention` in its configuration, an ISO 8601 duration; a shorter or unreadable value counts as ten years. Every finite expiry of an audit row in that register MUST be no earlier than the row's creation plus that period; a row retained indefinitely stays so.

#### Scenario: Configure retention period
- GIVEN a register `archive` whose schema keeps records for one year
- WHEN the admin sets the register's `auditRetention` to `P20Y`
- THEN audit entries for this register MUST be retained for 20 years
- AND entries MUST NOT be purged before the configured retention period, also entries written before the setting
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Audit\RegisterAuditRetentionTest::testConfigureRetentionPeriod and phpunit:Service\Audit\RegisterAuditRetentionTest::testThePurgeKeepsRowsWrittenBeforeTheSetting

#### Scenario: A register retention below ten years counts as ten years
- GIVEN a register whose `auditRetention` is `P5Y`
- WHEN an audit row for that register is written
- THEN its expiry MUST be at least ten years after its creation
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Audit\RegisterAuditRetentionTest::testAShorterOrUnreadablePeriodCountsAsTheMinimum
