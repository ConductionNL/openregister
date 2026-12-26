# Delta: rapportage-bi-export

## MODIFIED Requirements

### Requirement: The system MUST support configurable report templates
Report template sections MUST be able to read a field of a related object through a relation path `<relation>.<field>`, wherever a section names a field: in a condition, as an operand of a metric expression, and as the field a grouped or classify section groups by. The first segment MUST be a relation property of the section's source schema and the rest a field of the related object. The related objects of a render MUST be read in batches per relation, with the reading user's rights, and never with one query per object. An empty relation, a missing related object, or one the user may not read MUST give an empty value: a comparison with that side is false, and in grouping the object counts under the group `unknown`. No field of a related object the user may not read MAY appear in any output.

#### Scenario: Target from a related object
- **GIVEN** cases that relate through `caseType` to a case type holding `normDays`
- **WHEN** a classify rule compares `DATEDIFF(startedAt, closedAt)` with `caseType.normDays`
- **THEN** each case MUST be judged against the `normDays` of its own case type

#### Scenario: Group by a field of a related object
- **GIVEN** registrations that relate through `person` to a person who has a `department`
- **WHEN** a grouped section groups by `person.department`
- **THEN** the counts MUST be per department

#### Scenario: Missing relation
- **GIVEN** an object whose relation is empty, or points to an object that does not exist or that the reading user may not read
- **WHEN** the template renders
- **THEN** the object MUST be counted under the group `unknown`
- **AND** a comparison that reads the relation MUST be false for that object
- **AND** no field of the unreadable related object MAY appear in any writer's output

#### Scenario: Related objects are read in batches
- **GIVEN** a section over many objects that read `caseType.normDays`
- **WHEN** the template renders
- **THEN** the related case types MUST be read in one batched read per relation for the section, not once per object
