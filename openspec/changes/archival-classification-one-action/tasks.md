# Tasks

- [x] 1.1 `ArchivalClassificationController::update` writes the override property when the schema declares one, and the `classificationAssignment` through `ArchivalNominationDesk::classifyFor` otherwise; null removes the assignment
- [x] 1.2 One audit action, `archival.classification_set`, and 422 for an unknown category on both paths
- [x] 1.3 Remove the unrouted `ArchivalController::classify`
- [x] 1.4 `ArchivalController::placeLegalHold` declares the `DoesNotExistException` its caller answers
- [x] 1.5 Unit tests: `ArchivalClassifyTest` runs against the routed controller; `ArchivalClassificationControllerTest` covers the assignment path and a null category on a schema with an override property
