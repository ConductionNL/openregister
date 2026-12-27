# archival-destruction-workflow (delta)

## ADDED Requirements

### Requirement: An archivist sets one record's category through the archival API

OpenRegister SHALL answer `PUT /api/archival/objects/{id}/classification` with a `classification`
and a `reason` for a member of the `archivaris` group or an administrator. It SHALL write the
category into the override property the record's schema declares and apply it exactly as a save
applies that property: a category without a selectielijst row SHALL be refused with 422 and a
record already nominated at its terminal state SHALL keep its category (409). A schema that
declares no override property SHALL answer 409. Every accepted write SHALL be recorded on the
record as `archival.classification_set` with the previous category, the new one and the reason.

#### Scenario: A records manager corrects a record's category
- **GIVEN** a schema with `archive.classification` `1.1` and `classificationProperty` `selectielijstCategorie`
- **AND** a live record on it
- **WHEN** an archivist sends `classification` `1.2` and a reason
- **THEN** the record's `selectielijstCategorie` is `1.2` and its retention follows category `1.2`
- **AND** an `archival.classification_set` audit row names `1.1`, `1.2` and the reason
- @e2e exclude covered by tests/Unit/Controller/ArchivalClassificationControllerTest.php::testAnArchivistSetsTheCategoryThroughTheOverrideProperty (phpunit; the override property moves 1.1 -> 1.2, retention is re-derived, and the archival.classification_set row carries from, to and reason)

#### Scenario: Someone who is not an archivist
- **WHEN** a user outside `archivaris` who is not an administrator sends the request
- **THEN** it is refused with 403 before the record is read
- @e2e exclude covered by tests/Unit/Controller/ArchivalClassificationControllerTest.php::testAnyoneElseIsRefused (phpunit; 403 and the reader is never asked for the record)

#### Scenario: A category nobody can resolve
- **WHEN** an archivist sends a category no selectielijst row answers
- **THEN** it is refused with 422 and the record is not stored
- @e2e exclude covered by tests/Unit/Controller/ArchivalClassificationControllerTest.php::testAnUnknownCategoryIs422AndNothingIsStored (phpunit)
