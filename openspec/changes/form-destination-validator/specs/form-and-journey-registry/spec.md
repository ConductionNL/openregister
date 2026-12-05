# form-and-journey-registry Delta: form-destination-validator

## MODIFIED Requirements

### Requirement: A saved journey MUST be its draft objects and MUST commit a step all or none

Amended by `form-destination-validator` (decision 179, ADR-117; decision 180).
There SHALL be no `journeyRun` object holding answers. A saved journey SHALL be
its `writes[]` destination objects in lifecycle status `draft`, owned by the
filer. Objects SHALL leave `draft`, or be created, only when a step declaring
`writes[]` is submitted, through `FormSubmitService`, all or none, in declared
order, with a later entry able to reference an earlier entry's id. Where this
change still names `journeyRun` (declaration, resume, retention), that text is
superseded by decision 180 and is rewritten when this change is built.

#### Scenario: Advancing without a writes step activates nothing

- **GIVEN** a journey advanced past two steps and saved, neither step declaring
  `writes[]` as submitted
- **WHEN** the target registers are queried
- **THEN** any object for this journey is in status `draft`, and no
  `journeyRun` object exists

#### Scenario: A dependent write receives the preceding write's id

- **GIVEN** a step declaring an organisation write followed by a contact write
  whose mapping references the organisation's id
- **WHEN** the step commits
- **THEN** the contact carries the organisation's id

#### Scenario: A partial failure leaves nothing behind

- **GIVEN** a step whose second write is refused after the first succeeded
- **WHEN** the step is submitted
- **THEN** the first object is deleted before the response, and the filer sees
  the second write's findings

#### Scenario: An answer for a field the current step does not declare is refused

- **GIVEN** a run at step one
- **WHEN** an answer is submitted for a field belonging to step three
- **THEN** it is refused — the client does not choose which fields are in scope
