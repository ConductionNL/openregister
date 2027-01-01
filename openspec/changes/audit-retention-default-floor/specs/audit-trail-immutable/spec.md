## MODIFIED Requirements

### Requirement: The audit trail MUST support minimum 10-year retention
Audit trail entries MUST be retained for at least 10 years, with configurable retention periods per register. Every finite audit expiry MUST be at least `audit.domainRetentionFloor` after the row's creation, `P10Y` unless an administrator lowered it with a recorded reason. Indefinite retention (legal hold, `bewaren`) and longer periods are unchanged.

#### Scenario: Configure retention period
- GIVEN a register `archief` requiring 20-year audit retention
- WHEN the admin sets retention to 20 years
- THEN audit entries for this register MUST be retained for 20 years
- AND entries MUST NOT be purged before the configured retention period
- @e2e exclude covered by tests/Unit/Service/AuditRetentionResolverTest.php::testLongerPeriodThanTheFloorStillApplies (phpunit; the expiry is resolved when the row is written, no route sets it)

#### Scenario: Archive old entries for performance
- GIVEN 5 million audit trail entries spanning 8 years
- WHEN entries older than 2 years are archived
- THEN archived entries MUST remain accessible via a separate archive query endpoint
- AND the hash chain MUST remain verifiable across the archive boundary

#### Scenario: A one-year schema keeps its audit row ten years
- GIVEN a register without `auditRetention` and a schema whose retention is one year
- WHEN an audit row for its object is written
- THEN its expiry is at least ten years after its creation
- @e2e exclude covered by tests/Unit/Service/AuditRetentionResolverTest.php::testOneYearSchemaRowIsKeptTenYearsByDefault (phpunit; the expiry is resolved when the row is written, no route sets it)

#### Scenario: Legal hold stays indefinite
- GIVEN an object under legal hold or with `bewaren`
- WHEN an audit row is written
- THEN it stays indefinite
- @e2e exclude covered by tests/Unit/Service/AuditRetentionResolverTest.php::testLegalHoldAndBewarenStayIndefiniteUnderTheFloor (phpunit)

#### Scenario: A longer period still applies
- GIVEN a retention of twenty years
- WHEN an audit row is written
- THEN the twenty-year period applies
- @e2e exclude covered by tests/Unit/Service/AuditRetentionResolverTest.php::testLongerPeriodThanTheFloorStillApplies (phpunit)

#### Scenario: Lowering the floor needs a reason
- GIVEN an administrator sets the floor below `P10Y` without a reason
- WHEN the setting is stored
- THEN it is refused
- @e2e exclude covered by tests/Unit/Service/Audit/DomainRetentionFloorTest.php::testLoweringNeedsAReason (phpunit)

#### Scenario: The settings save refuses a lowered floor without a reason
- GIVEN a settings save whose `audit` block carries `domainRetentionFloor` `P5Y` and no `domainRetentionFloorReason`
- WHEN the save is made
- THEN it is refused before any section is written, and the stored floor stays as it was
- @e2e exclude covered by tests/Unit/Service/Settings/ConfigurationSettingsHandlerSubmittedSectionsTest.php::testLoweredFloorIsStoredWithItsReasonOrRefusedBeforeAnyWrite (phpunit; the save is the existing settings route, and the admin screen for it is a later slice)

#### Scenario: The settings save stores a lowered floor with its reason
- GIVEN a settings save whose `audit` block carries `domainRetentionFloor` `P5Y` and a `domainRetentionFloorReason`
- WHEN the save is made
- THEN both are stored through `DomainRetentionFloor::store()` and the settings read returns them
- @e2e exclude covered by tests/Unit/Service/Settings/AuditSettingsSectionTest.php::testALoweredFloorWithAReasonIsStoredThroughTheFloor (phpunit; the admin screen for it is a later slice)
