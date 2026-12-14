## ADDED Requirements

### Requirement: Bandwidth is the size of the body sent, measured without encoding it again

The tenant quota middleware SHALL add to the active organisation's bandwidth
counter the byte length of the body Nextcloud rendered for a JSON answer, taken
from the rendered output, and SHALL NOT encode the answer's data a second time
to measure it. Answers that are not JSON SHALL count nothing.

#### Scenario: A JSON list counts its rendered size

- **GIVEN** a user whose active organisation has a bandwidth quota
- **WHEN** an OpenRegister endpoint answers with a 2.6 MB JSON body
- **THEN** the organisation's hourly bandwidth counter grows by the length of that body
- **AND** the answer's data was encoded once, by Nextcloud

#### Scenario: A page is not counted

- **GIVEN** the same user
- **WHEN** an OpenRegister page (a template response) is rendered
- **THEN** the bandwidth counter does not change
