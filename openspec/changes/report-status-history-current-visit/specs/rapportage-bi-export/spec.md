## ADDED Requirements

### Requirement: A status history can count the current status

A `statusHistory` given as a map MAY set `includeCurrent: true`. Then the status an object is in now MUST count as one more transition, with an empty `to`, whose duration runs from the object's last change of the field up to the object's end date when the map's `endField` names a date field that holds one, and up to the moment the report renders otherwise. An `endField` that is not a field name MUST be refused before anything is read. Without `includeCurrent` only finished visits MUST count, as before.

#### Scenario: An open case counts its current status up to now
- GIVEN a case whose status history ends in an open status and a report with `includeCurrent: true`
- WHEN the report renders the time per status
- THEN the current status counts from its last change up to the render time

#### Scenario: A closed case counts its last status up to its end date
- GIVEN a closed case with an end date in the field named by `endField`
- WHEN the same report renders
- THEN its last status counts up to that end date, not up to now

#### Scenario: Without the option only finished visits count
- GIVEN a report without `includeCurrent`
- WHEN it renders
- THEN only finished visits count, as before
