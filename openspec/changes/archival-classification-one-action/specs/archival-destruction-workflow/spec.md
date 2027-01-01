# archival-destruction-workflow

## MODIFIED Requirements

### Requirement: An archivist sets one record's selectielijst category through the API

`PUT /api/archival/objects/{id}/classification` SHALL let a member of the `archivaris` group, or an admin, give one record its own selectielijst category (openregister#2030, openregister#18885). The body SHALL carry `classification` (a category, or null to remove an earlier assignment) and a non-blank `reason`. When the category is text and the record's schema declares an override property (`archive.classificationProperty`), the category SHALL be written into that property and applied exactly as a save applies it. Otherwise it SHALL be kept in the record's retention block under `classificationAssignment` with the actor, the reason and the time, SHALL win over the record's override property and the schema's category for retention, nomination and routing, and the nomination SHALL be derived again at once (trigger `reclassify`, with the actor and reason). A null category SHALL remove the assignment and leave an override property as it is. A category without a selectielijst row SHALL be refused with 422. Every accepted write SHALL be recorded on the record as `archival.classification_set` with the reason.

#### Scenario: A records manager corrects a record's category through the override property
- **GIVEN** a schema with `archive.classification` `1.1` and `classificationProperty` `selectielijstCategorie`
- **AND** a live record on it
- **WHEN** an archivist sends `classification` `1.2` and a reason
- **THEN** the record's `selectielijstCategorie` is `1.2` and its retention follows category `1.2`
- **AND** an `archival.classification_set` audit row names `1.1`, `1.2` and the reason
- @e2e exclude covered by tests/Unit/Controller/ArchivalClassificationControllerTest.php::testAnArchivistSetsTheCategoryThroughTheOverrideProperty (phpunit)

#### Scenario: An archivist assigns a category on a schema without an override property
- **GIVEN** a record of a schema with category `1.1` and no override property, and selectielijst rows `1.1` (P5Y, destroy) and `2.3` (P20Y, retain)
- **WHEN** an archivist sends `{"classification": "2.3", "reason": "besluit 12"}`
- **THEN** the answer is 200 with the category and the new nomination, which names row `2.3` and trigger `reclassify`
- **AND** the record's retention holds `classificationAssignment.classification` `2.3`, and the audit trail has `archival.classification_set` with the reason
- @e2e exclude covered by tests/Unit/Controller/ArchivalClassifyTest.php::testAChangeIsPersistedAndAuditedWithTheActorAndReason and tests/Unit/Controller/ArchivalClassificationControllerTest.php::testASchemaWithoutAnOverridePropertyStoresTheAssignment (phpunit)

#### Scenario: Removing the assignment
- **WHEN** an archivist sends `{"classification": null, "reason": "teruggedraaid"}`
- **THEN** the assignment is removed, an override property keeps its value, and the nomination is derived again from the override property or the schema's category
- @e2e exclude covered by tests/Unit/Controller/ArchivalClassificationControllerTest.php::testANullCategoryRemovesTheAssignmentAndLeavesTheOverride (phpunit)

#### Scenario: What is refused
- **WHEN** the caller is not an archivist or admin (403), is not signed in (401), sends no reason or an empty classification (400), sends a category that is not text or null (400), names a record that does not exist (404), or names a category without a selectielijst row (422, naming it)
- **THEN** nothing is written
- **AND** a record already nominated at its terminal state answers 409 and keeps its category, and a record whose schema declares no archiving answers 409 and keeps its retention block as it was
- @e2e exclude an HTTP contract with no screen of its own; covered by tests/Unit/Controller/ArchivalClassifyTest.php and tests/Unit/Controller/ArchivalClassificationControllerTest.php (phpunit)

## REMOVED Requirements

### Requirement: An archivist sets one record's category through the archival API

**Reason**: Merged into "An archivist sets one record's selectielijst category through the API" (openregister#18885): one action serves the route.
**Migration**: None for the override-property path. A client that relied on 409 for a schema without an override property now gets 200 and the category as the record's assignment.
