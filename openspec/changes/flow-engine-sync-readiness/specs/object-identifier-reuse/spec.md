# object-identifier-reuse Specification

## ADDED Requirements

### Requirement: A soft-deleted object does not block re-creating its identifier (REQ-FESR-030)

When a create that does not claim its identifier (`failIfExists` false, not a refused create) lands on a
soft-deleted row with the same uuid, the system SHALL write the new object over that row: its deletion
marker SHALL be cleared and every property column the new object does not carry SHALL be cleared, so the
re-created object holds the new data and nothing of the deleted one. A claim (`failIfExists`) and a refused
create SHALL keep their refusal (openregister#2459, #2492).

#### Scenario: a sync re-creates an object it deleted

- **GIVEN** a soft-deleted object with uuid `u1` and a property `note`
- **WHEN** an upsert creates an object under `u1` without `note`
- **THEN** the object exists again with the new data, and `note` is empty
- @e2e exclude needs a database; PHPUnit MagicTombstoneReuseTest::testOverADeletedRowTheOldPropertiesAreClearedAndTheMarkerRemoved, live check in tasks 1.10
