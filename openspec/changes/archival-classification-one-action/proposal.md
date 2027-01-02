# One action sets a record's selectielijst category

## Why

`PUT /api/archival/objects/{id}/classification` had two requirements in the archival-destruction-workflow spec that disagreed, and two implementations. The routed one, `ArchivalClassificationController::update`, writes the schema's override property and answers 409 when the schema has none. The other, `ArchivalController::classify`, stores a `classificationAssignment` in the retention block, accepts null to remove it and derives the nomination again, but no route reached it. The route-reachability gate reported the unrouted action on every PR that touched `ArchivalController` (openregister#18885).

Ruben decided (28 Dec 2026, on openregister#18885) on one action: it writes the schema's override property when the schema declares one, and a `classificationAssignment` otherwise; null removes the assignment; one audit action name.

## What changes

- `ArchivalClassificationController::update` keeps the route. With a text category on a schema that declares an override property it writes that property, as before. Otherwise it stores the category as the record's `classificationAssignment` and derives the nomination again; a null category removes the assignment.
- Both paths audit the act as `archival.classification_set`, and both answer 422 for a category no selectielijst row answers (the assignment path answered 400).
- A schema without an override property no longer answers 409: its record gets the assignment. 409 stays for a record already nominated at its terminal state and for a schema that declares no archiving.
- `ArchivalController::classify` is removed; `ArchivalNominationDesk::classifyFor` does that work for the routed controller.
- `ArchivalController::placeLegalHold` declares the `DoesNotExistException` that `createLegalHold` already answers.

## Impact

- Code: `lib/Controller/ArchivalClassificationController.php`, `lib/Controller/ArchivalController.php`, `lib/Controller/Support/ArchivalNominationDesk.php`, `lib/Controller/Support/ArchivalDesks.php`, `lib/Service/Archival/RecordCategoryWrite.php`.
- API: same route and body. A client that relied on 409 for a schema without an override property now gets 200 with the assignment.
- Audit: the assignment path writes `archival.classification_set` instead of `archival.classification_changed`.
