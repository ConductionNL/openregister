## MODIFIED Requirements

### Requirement: The system MUST support configurable retention periods before purge

Soft-deleted objects MUST have a configurable retention period after which they become eligible for permanent purge. The `ObjectEntity::delete()` method MUST calculate a `purgeDate` based on the configured retention period, and a background job MUST handle automated purging.

#### Scenario: Purge date calculated from retention period
@e2e exclude a PHP service call (ObjectEntity::delete() storing purgeDate and retentionPeriod in the deletion metadata) with no screen of its own; asserted by PHPUnit
- **GIVEN** the retention settings specify `objectDeleteRetention` of 30 days
- **AND** user `admin` deletes object `zaak-100` on 2026-03-19
- **WHEN** `ObjectEntity::delete()` is called with `retentionPeriod: 30`
- **THEN** the `deleted` field MUST include `purgeDate: "2026-04-18T..."` (creation date + 30 days)
- **AND** `retentionPeriod: 30` MUST be stored in the deletion metadata

#### Scenario: Schema-level retention override
- **GIVEN** the global `objectDeleteRetention` is 30 days
- **AND** schema `vertrouwelijk-dossier` has `archive.deleteRetention: 365` (1 year)
- **WHEN** an object in `vertrouwelijk-dossier` is deleted
- **THEN** the `purgeDate` MUST be calculated as deletion date + 365 days
- **AND** the schema-level setting MUST override the global default
- @e2e exclude covered by tests/Unit/Service/Deletion/DeletionWindowServiceTest.php::testASchemaRetentionOfAYearSetsThePurgeDateAYearOut (phpunit)

#### Scenario: Retention period configurable via settings API
- **GIVEN** an admin updates retention settings via `PUT /api/settings/retention`
- **WHEN** `objectDeleteRetention` is set to `7776000000` (90 days in milliseconds)
- **THEN** all subsequent deletions MUST use the new 90-day retention period for `purgeDate` calculation
- **AND** existing soft-deleted objects MUST retain their original `purgeDate`
- @e2e exclude covered by tests/Unit/Service/Deletion/DeletionWindowServiceTest.php::testANewRetentionAppliesToLaterDeletionsOnly (phpunit)

#### Scenario: Government records enforce minimum retention
- **GIVEN** a schema that declares `x-openregister-archival` (a government record)
- **WHEN** an admin attempts to set `objectDeleteRetention` below 10 years through `PUT /api/settings/retention`
- **THEN** the system MUST reject the setting with 400 and a message naming the ten-year minimum
- **AND** the stored retention MUST stay as it was, so the minimum retention for government records is enforced per Archiefwet 1995
- @e2e exclude covered by tests/Unit/Service/Settings/GovernmentRetentionFloorTest.php and tests/Unit/Controller/Settings/ConfigurationSettingsControllerUpdatesTest.php::testARetentionUnderTheGovernmentFloorAnswers400 (phpunit)
