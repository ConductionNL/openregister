## ADDED Requirements

### Requirement: A historic import carries each row's own past changes into its audit trail

The system SHALL accept, on a row of a historic register import (`historic=true`, administrator), an `@self.history` list of past changes, each `{action, at, user, userName?, changed?}`. For each entry the import SHALL write one audit trail row for the imported object with that action, user and field changes, `occurredAt` set to `at`, `cause` set to `import` and the import's `importJobId`. Entries SHALL be written oldest first, after the object itself. An entry without `action` or a parseable `at` SHALL make that row fail with a reason naming the entry, and the rest of the import SHALL go on as for any other row error.

#### Scenario: an administrator imports cases with their changelog
- **GIVEN** an administrator and a JSON import whose row carries `@self.history` with three status changes by two users between 2024 and 2025
- **WHEN** the administrator imports it with `historic=true`
- **THEN** the object's audit trail holds three rows with those users and changes, `occurredAt` equal to the original moments, `cause` `import` and the import's `importJobId`
- **AND** each row's `created` is the moment of the import and the hash chain verifies
- @e2e exclude import pipeline into the audit writer, no screen of its own; asserted by phpunit:tests/Unit/Service/Import/ImportServiceRowHistoryTest.php::testAHistoricRowIsSavedAndItsHistoryWrittenOldestFirst and tests/Unit/Db/AuditTrailImportedHistoryTest.php::testAnImportedEntryNamesItsAuthorAndOriginalMoment

#### Scenario: an entry without a moment
- **GIVEN** a historic import whose row has a history entry without `at`
- **WHEN** it is imported
- **THEN** that row is reported as an error naming the entry, and the other rows are imported
- @e2e exclude row validation inside the import service; asserted by phpunit:tests/Unit/Service/Import/ImportServiceRowHistoryTest.php::testABadEntryFailsOnlyItsRowAndWritesNothingForIt and tests/Unit/Service/Import/ImportedRowHistoryTest.php::testAnEntryWithoutAMomentIsRefused

#### Scenario: rolling back the import removes the imported history
- **GIVEN** a historic import that wrote objects and their history
- **WHEN** the import is rolled back by its `importJobId`
- **THEN** the objects are soft-deleted and their imported history rows (those with `occurredAt`, `cause` `import` and that `importJobId`) are tombstoned through the tombstone ledger with reason `import-rollback`
- **AND** the rollback report gives the number of history rows removed as `historyRemoved`
- **AND** rows the import job wrote without `occurredAt`, rows of other jobs, and the hash chain stay intact
- @e2e exclude rollback through the tombstone ledger, no screen of its own; asserted by phpunit:tests/Unit/Db/AuditTrailImportedHistoryTest.php::testARollbackTombstonesOnlyTheJobsImportedHistory, ::testARollbackWithoutImportedHistoryLeavesTheLedgerAlone and tests/Unit/Service/Import/ImportRollbackAndLeftoverReadsTest.php::testARollbackReportsAFailureToRemoveImportedHistory

#### Scenario: imported history takes its original place in the audit list
- **GIVEN** an object whose trail holds imported history rows and rows written in this instance
- **WHEN** the audit list or the object's audit tab is sorted by date
- **THEN** each row sorts and shows at `occurredAt` when it has one, else at `created`
- **AND** an imported row carries the marker "Imported"
- @e2e exclude the order is decided by the mapper's sort, the marker is a v-if on occurredAt; the order is asserted by phpunit:tests/Unit/Db/AuditTrailImportedHistoryTest.php::testADateSortPlacesImportedHistoryAtItsOriginalMoment

### Requirement: Only a historic import may carry a history

The system SHALL refuse `@self.history` with 400 on an import without `historic=true`, before any row is written, so an ordinary import or an ordinary object write can never place backdated entries in the audit trail. A caller who is not an administrator SHALL keep getting 403 for `historic=true`, as before.

#### Scenario: an ordinary import sends a history
- **GIVEN** a register manager and an import file whose rows carry `@self.history`
- **WHEN** the file is imported without `historic=true`
- **THEN** the answer is 400 naming `@self.history`, and nothing is imported
- @e2e exclude controller refusal before any row is read; asserted by phpunit:tests/Unit/Controller/RegistersHistoricImportRefusalTest.php::testAHistoryOnAnOrdinaryImportIsABadRequest, ::testAHistoryInsideAnEnvelopeIsFound and ::testAHistoricImportByANonAdministratorIsForbidden
