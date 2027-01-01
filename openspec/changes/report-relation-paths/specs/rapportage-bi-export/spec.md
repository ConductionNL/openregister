# Delta: rapportage-bi-export

## MODIFIED Requirements

### Requirement: The system MUST support configurable report templates
Report template sections MUST be able to read a field of a related object through a relation path `<relation>.<field>`, wherever a section names a field: in a condition, as an operand of a metric expression, and as the field a grouped section groups by. The first segment MUST be a relation property of the section's source schema and the rest a field of the related object. The related objects of a render MUST be read in batches per relation, with the reading user's rights, and never with one query per object. An empty relation, a missing related object, or one the user may not read MUST give an empty value: a comparison with that side is false, and in grouping the object counts under the group `unknown`. No field of a related object the user may not read MAY appear in any output. A related schema the user may not see MUST be treated as unreadable: its objects count under `unknown` and the render MUST NOT fail. A relation path MUST read one field of one related object: a path whose related field is itself a path (`person.address.city`) and a one-to-many relation MUST be refused with a message naming the path or relation and the limit. A relation path MAY cross registers: a relation whose schema lives in another register MUST be followed, reading the related objects in the first register holding that schema that the reading user may see, and only with the reading user's rights. A section's own source is never moved to another register.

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

#### Scenario: Unreadable related schema
- **GIVEN** a relation whose related schema the reading user may not see
- **WHEN** the template renders
- **THEN** the objects MUST be counted under `unknown`
- **AND** the render MUST NOT fail

#### Scenario: Related schema in another register
- **GIVEN** a relation whose `$ref` schema is not one of the source register's schemas
- **WHEN** the template renders
- **THEN** the related object MUST be read in the first register holding the schema that the reading user may see, provided the reading user may read it
- **AND** a related object the user may not read MUST match no rule and add nothing to the report

#### Scenario: Unsupported path shapes
- **GIVEN** a path with a nested related field (`person.address.city`) or over a one-to-many relation
- **WHEN** the template renders
- **THEN** it MUST be refused with a message naming the limit, before the related objects are read, instead of counting every object under `unknown`
