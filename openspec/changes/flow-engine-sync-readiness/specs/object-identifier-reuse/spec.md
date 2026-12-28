# object-identifier-reuse Specification

## ADDED Requirements

### Requirement: A soft-deleted object does not block re-creating its identifier (REQ-FESR-030)

When a create that does not claim its identifier (`failIfExists` false, not a refused create) lands on a
soft-deleted row with the same uuid, the system SHALL write the new object over that row: its deletion
marker SHALL be cleared and every property column the new object does not carry SHALL be cleared, so the
re-created object holds the new data and nothing of the deleted one. A claim (`failIfExists`) and a refused
create SHALL keep their refusal (openregister#2459, #2492).
A write that carries a deletion marker of its own (a second DELETE of a soft-deleted object) is not a
re-creation: it SHALL keep the object deleted, and its marker SHALL be written as it is (openregister#17970).

#### Scenario: a sync re-creates an object it deleted

- **GIVEN** a soft-deleted object with uuid `u1` and a property `note`
- **WHEN** an upsert creates an object under `u1` without `note`
- **THEN** the object exists again with the new data, and `note` is empty
- @e2e exclude needs a database; PHPUnit MagicTombstoneReuseTest::testOverADeletedRowTheOldPropertiesAreClearedAndTheMarkerRemoved, live check in tasks 1.10

#### Scenario: deleting a soft-deleted object again keeps it deleted

- **GIVEN** a soft-deleted object with uuid `u1`
- **WHEN** `DELETE /api/objects/{register}/{schema}/u1` is sent again
- **THEN** the object stays soft-deleted (a read answers 404), and its schema and register can be deleted once nothing else is left in them
- @e2e exclude an HTTP contract with no screen of its own; PHPUnit MagicTombstoneReuseTest::testADeletedRowOverADeletedRowKeepsItsMarker, and the Cleanup folder of tests/integration/openregister-referential-integrity.postman_collection.json deletes the soft-deleted persons again before it deletes their schema and register
