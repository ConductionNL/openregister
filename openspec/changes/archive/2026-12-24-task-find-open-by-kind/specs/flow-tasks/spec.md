## ADDED Requirements

### Requirement: The open tasks of one kind can be listed outside an inbox

OpenRegister SHALL answer `TaskLookupInterface::findOpenByKind(kind, limit)` with
the open (non-terminal) tasks whose `kind` equals the given kind, oldest first,
at most `limit` of them (clamped to 1..500, default 100), read through the
`(kind, is_terminal)` index. The read SHALL apply no rights of its own: the kind
is the creating app's own label, and the app revisits its own work with it (for
example to refresh the candidates of its open decisions after a role handover).
A blank kind SHALL answer an empty list without reading the table.

#### Scenario: An app revisits its open decisions

- **GIVEN** two open tasks of kind `mandate-decision`, one completed task of that kind and one open task of another kind
- **WHEN** the app asks `findOpenByKind("mandate-decision")`
- **THEN** it gets the two open `mandate-decision` tasks, oldest first, and neither the completed one nor the other kind
- @e2e exclude {findOpenByKind is an app-to-app PHP interface another app calls, with no screen; PHPUnit TaskMapperQueriesTest::testFindOpenByKindSelectsByKindAndOpennessBoundedAndOrdered}

#### Scenario: A blank kind finds nothing

- **WHEN** an app asks `findOpenByKind("  ")`
- **THEN** it gets an empty list and the table is not read
- @e2e exclude {findOpenByKind is an app-to-app PHP interface another app calls, with no screen; PHPUnit TaskServiceTest::testFindOpenByKindTrimsClampsAndSkipsABlankKind}
