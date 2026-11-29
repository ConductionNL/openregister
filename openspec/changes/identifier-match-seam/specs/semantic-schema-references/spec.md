## ADDED Requirements

### Requirement: A consuming app finds the rows of a semantic kind that carry an identifying number

A schema that implements a semantic kind MAY mark the property that holds an
identifying number with the property-level annotation
`x-openregister-identifier`, whose value is one of `bsn`, `kvk` or `phone`.
OpenRegister SHALL publish `OCA\OpenRegister\Contract\IdentifierMatchInterface`,
whose `findByIdentifier(identifier, value, kindUris, organisation)` answers,
for every available schema implementing one of `kindUris`, the rows whose
property annotated with `identifier` equals `value` exactly. Each answer
SHALL carry only the owning app, the register and schema slugs, the row's
uuid and its display name; never the number or any other field. The rows
SHALL be read as the system, so the asking app needs no read on the field,
and a row owned by an organisation outside the asking organisation's scope
(the calculation-reference tenant rule) SHALL be left out. An unknown
identifier kind, an empty value or a value longer than 64 characters SHALL
answer no match, and a provider whose read fails SHALL answer no match for
that provider only.

#### Scenario: A caller's BSN matches a requester row of another app

- **GIVEN** an available schema `brpPerson` of app `dossiq` implementing `https://openregister.app/ns#Requester`, whose property `citizenServiceNumber` carries `x-openregister-identifier: bsn`
- **AND** a row of it named "Anna de Vries" with `citizenServiceNumber` `999993653` and no organisation
- **WHEN** pipelinq calls `findByIdentifier('bsn', '999993653', ['https://openregister.app/ns#Requester'])`
- **THEN** it receives one entry with app `dossiq`, the register and schema slugs, the row's uuid and display name "Anna de Vries"
- **AND** the entry holds no BSN

#### Scenario: Another tenant's row is not answered

- **GIVEN** the same row, owned by an organisation outside the asking organisation's scope
- **WHEN** pipelinq calls `findByIdentifier` with the asking organisation
- **THEN** it receives no entry

#### Scenario: A property without the annotation is not searched

- **GIVEN** a schema implementing `ns#Requester` whose BSN property carries no `x-openregister-identifier`
- **WHEN** pipelinq calls `findByIdentifier('bsn', …)`
- **THEN** that schema's rows are not read and no entry is answered for it
