## ADDED Requirements

### Requirement: A report template can count OpenRegister's own entities

A report template whose data source type is `entities` SHALL count, per `total` section, the entities of the kind named by the section's `entity`, limited to those the reader may read. The kinds are `register`, `schema`, `source`, `configuration`, `organisation` and `webhookLog`.

#### Scenario: A section counts one kind of entity

- **GIVEN** three registers, five schemas and two sources
- **WHEN** a template with data source `entities` renders a count section with `entity: schema`
- **THEN** the count is 5, and the same section with `entity: register` counts 3

#### Scenario: Every kind the overview needs

- **GIVEN** the kinds `register`, `schema`, `source`, `configuration`, `organisation` and `webhookLog`
- **WHEN** a section names any of them
- **THEN** it counts that kind; an unknown kind is refused when the template is saved, naming the allowed kinds

#### Scenario: Rights limit the count

- **GIVEN** a reader who may read only some organisations' entities
- **WHEN** the template renders
- **THEN** only the entities the reader may read are counted, because registers, schemas, sources and configurations are listed through mappers that apply the reader's rights, organisations are the reader's own, and webhook logs are counted for an administrator only (anyone else is refused)
