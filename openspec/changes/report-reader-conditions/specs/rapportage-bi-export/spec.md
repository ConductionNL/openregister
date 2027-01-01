# Delta: rapportage-bi-export

## ADDED Requirements

### Requirement: A report condition can compare a field with the reader
A condition MUST accept the operand `ME` beside `TODAY` and `NOW`. `ME` MUST resolve to the Nextcloud user id of whoever renders the report. A comparison with `ME` when nobody is signed in MUST be false, without failing the render.

#### Scenario: Count the reader's own objects
- **GIVEN** participants that point at a Nextcloud user
- **WHEN** a section counts participants with the condition `user = ME`
- **THEN** it MUST count only the participant objects of the reader
- **AND** `ME` MUST resolve to the Nextcloud user id of whoever renders the report

#### Scenario: Render without a signed-in user
- **GIVEN** a report rendered without a signed-in user, such as a scheduled export
- **WHEN** a condition uses `ME`
- **THEN** the condition MUST match nothing
- **AND** the render MUST NOT fail
