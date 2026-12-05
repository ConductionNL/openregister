## ADDED Requirements

### Requirement: A read by id answers only an object that lives at the asked address

`GET /api/objects/{register}/{schema}/{id}` SHALL answer 404 when the id belongs to an object of another
register or schema that did not move from the asked register and schema. The body SHALL be the same as for a
missing object.

#### Scenario: a uuid of another schema is not found under this one

- **GIVEN** an object of schema `kvkCompany` in register `dossiq`
- **WHEN** `GET /api/objects/dossiq/brpPerson/{its uuid}` is requested
- **THEN** the answer is 404 `{"error": "Not Found"}`

#### Scenario: the object's own address still answers

- **GIVEN** the same object
- **WHEN** `GET /api/objects/dossiq/kvkCompany/{its uuid}` is requested
- **THEN** the object is returned with 200

#### Scenario: a moved object still answers at its old address

- **GIVEN** an object moved from schema `a` to schema `b`
- **WHEN** its old address under `a` is requested
- **THEN** the object is returned with `@self.movedTo` naming `b`
