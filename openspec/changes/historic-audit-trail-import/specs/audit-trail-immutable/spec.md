## ADDED Requirements

### Requirement: An audit row records when the change happened apart from when it was written

The `AuditTrail` entity SHALL have a nullable `occurredAt` timestamp, set only for history brought in by a historic import. `created` SHALL remain the moment the row was written, and the hash chain and retention SHALL keep using it. `occurredAt` SHALL be part of the hashed entry data. The object history and the audit list SHALL order by `occurredAt` when present and `created` otherwise, and SHALL show an imported row as imported.

#### Scenario: an imported entry in the history
- **GIVEN** an object with an imported audit row that occurred in 2024 and a native row written today
- **WHEN** a reader opens the object's history
- **THEN** the 2024 entry is listed first, with its original author, and is marked as imported
- @e2e exclude the order is decided by the mapper's sort, the marker is a v-if on occurredAt; asserted by phpunit:tests/Unit/Db/AuditTrailImportedHistoryTest.php::testADateSortPlacesImportedHistoryAtItsOriginalMoment and ::testAnImportedEntryNamesItsAuthorAndOriginalMoment

#### Scenario: a tampered original moment
- **GIVEN** an imported audit row
- **WHEN** its `occurredAt` is changed in the database
- **THEN** hash chain verification reports that row as the place the chain broke
- @e2e exclude hash-chain internals, no screen of its own; asserted by phpunit:tests/Unit/Db/AuditTrailImportedHistoryTest.php::testATamperedMomentChangesTheSealedForm

#### Scenario: native rows are unchanged
- **WHEN** an ordinary write produces an audit row
- **THEN** its `occurredAt` is null and its JSON carries no `occurredAt` key, exactly as before (the field is sealed and serialised only when set)
- @e2e exclude serialisation only; asserted by phpunit:tests/Unit/Db/AuditTrail/AuditTrailSealedFormTest.php::testOccurredAtIsSealedOnlyWhenSet
