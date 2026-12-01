## ADDED Requirements

### Requirement: A register import seeds every processing activity its schemas declare (REQ-PCS-001)

On register import the system SHALL write to the record of processing every activity the configuration declares in `x-openregister-processing` on a register or a schema, at the top level or under `configuration`: each entry of an `activities` list, and the block itself when it carries a non-empty `code`. Each code SHALL be written once, in status `concept`, with the declared name, purpose, legal basis, data categories, data subjects, recipients and retention (Dutch or English field names). An activity whose code the record already holds SHALL NOT be changed. A legal basis outside the record's vocabulary SHALL be left empty. A failure to write one activity SHALL be reported in the import result and SHALL NOT stop the import.

#### Scenario: An app's declared activities reach the record as drafts
<!-- @e2e exclude Import mechanics; pinned by ProcessingCatalogueSeederTest and ImportHandlerProcessingCatalogueTest, run live against learniq's register (governance-processing-record-every-schema 4.1). -->

- **GIVEN** an app register whose 85 schemas attribute their processing to 23 activity codes, each block carrying `code`, `naam`, `doelbinding` and `rechtsgrond`
- **WHEN** the register is imported
- **THEN** the record of processing holds the 23 activities, each in status `concept`
- **AND** the import result reports 23 created

#### Scenario: A re-import leaves a privacy officer's edits alone
<!-- @e2e exclude Pinned by ProcessingCatalogueSeederTest::testAnExistingActivityIsKeptAsItIs. -->

- **GIVEN** a seeded activity the privacy officer renamed and published
- **WHEN** the same register is imported again
- **THEN** the activity keeps the officer's name and status, no duplicate is made, and the result reports it kept
