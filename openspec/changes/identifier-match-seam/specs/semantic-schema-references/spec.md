## ADDED Requirements

### Requirement: A consuming app finds the rows of a semantic kind that carry an identifying number

A schema that implements a semantic kind MAY mark the property that holds an
identifying number with the property-level annotation
`x-openregister-identifier`, whose value is one of `bsn`, `kvk` or `phone`.
OpenRegister SHALL publish `OCA\OpenRegister\Contract\IdentifierMatchInterface`,
whose `findByIdentifier(identifier, value, kindUris)` answers,
for every available schema implementing one of `kindUris`, the rows whose
property annotated with `identifier` equals `value` exactly. Each answer
SHALL carry only the owning app, the register and schema slugs, the row's
uuid and its display name; never the number or any other field. When the
owning app claimed the register and schema with a deep link, the answer SHALL
also carry `url`, that app's own page for the row, resolved from the row's
uuid, register and schema alone; a template that asks for any other field of
the row SHALL give no `url`. The rows
SHALL be read without RBAC, so the asking app needs no read on the field,
and with organisation scoping on, so a row outside the calling account's
organisations SHALL be left out. An unknown
identifier kind, an empty value or a value longer than 64 characters SHALL
answer no match, and a provider whose read fails SHALL answer no match for
that provider only.

#### Scenario: A caller's BSN matches a requester row of another app

- **GIVEN** an available schema `brpPerson` of app `dossiq` implementing `https://openregister.app/ns#Requester`, whose property `citizenServiceNumber` carries `x-openregister-identifier: bsn`
- **AND** a row of it named "Anna de Vries" with `citizenServiceNumber` `999993653` and no organisation
- **WHEN** pipelinq calls `findByIdentifier('bsn', '999993653', ['https://openregister.app/ns#Requester'])`
- **THEN** it receives one entry with app `dossiq`, the register and schema slugs, the row's uuid and display name "Anna de Vries"
- **AND** the entry holds no BSN

#### Scenario: A match opens the owning app's own page

- **GIVEN** the same row, and dossiq claims `brpPerson` with the deep link `/apps/dossiq/contacts/{uuid}`
- **WHEN** pipelinq calls `findByIdentifier('bsn', '999993653', ['https://openregister.app/ns#Requester'])`
- **THEN** the entry carries `url` `/apps/dossiq/contacts/<the row's uuid>`
- **AND** an app that claimed no deep link for the schema gives an entry without `url`

#### Scenario: Another tenant's row is not answered

- **GIVEN** the same row, owned by an organisation the calling account is not a member of
- **WHEN** pipelinq calls `findByIdentifier` as that account
- **THEN** it receives no entry

#### Scenario: A property without the annotation is not searched

- **GIVEN** a schema implementing `ns#Requester` whose BSN property carries no `x-openregister-identifier`
- **WHEN** pipelinq calls `findByIdentifier('bsn', …)`
- **THEN** that schema's rows are not read and no entry is answered for it
