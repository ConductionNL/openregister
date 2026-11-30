## ADDED Requirements

### Requirement: A list renders each extended object once

When a list read extends a reference (`_extend[]=caseType`), the system SHALL
render an extended object that has nothing further to extend once per list
answer and give every row that rendering, so a list of N rows pointing at one
object does not render that object N times. The answer SHALL be the same as
when each row rendered it. An extend that reaches further into the extended
object (`caseType.status`, `all`) SHALL still render per row.

#### Scenario: 100 cases of one case type

- **GIVEN** 100 cases that all reference the same case type
- **WHEN** a client reads `GET /api/objects/{register}/case?_limit=100&_extend[]=caseType`
- **THEN** every case carries the full case type
- **AND** the case type was rendered once for that answer

#### Scenario: A further extend still follows each row

- **GIVEN** cases whose status references a next status
- **WHEN** a client reads the list with `_extend[]=status&_extend[]=status.next`
- **THEN** each row's status is rendered for that row
