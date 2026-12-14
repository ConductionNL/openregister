# Tasks: per-record-category-write

- [x] 1.1 `ArchivalClassificationController::update()` and the `archivalClassification#update` route: archivist or administrator, classification and reason required, 404 unknown record, 409 no override property, 422 unknown category, 409 nominated record, audit row `archival.classification_set`.
- [x] 1.2 PHPUnit `tests/Unit/Controller/ArchivalClassificationControllerTest.php`.
- [ ] 1.3 Live: on a schema with `classificationProperty`, an archivist sets a category and the record's `retention.classification` and dates follow; a non-archivist gets 403.
