## ADDED Requirements

### Requirement: A flow is found in an organisation without a session

OpenRegister SHALL offer background callers (occ, cron, a scheduled flow) a lookup of one flow by uuid within an organisation the caller names, that needs no session. It SHALL answer the flow only when the flow belongs to that organisation, and SHALL answer "No such flow" for a missing flow and for a flow of another organisation alike.

#### Scenario: a scheduled caller finds its flow
- **GIVEN** a flow of organisation `org-a` and no session
- **WHEN** the flow is looked up in `org-a`
- **THEN** the flow SHALL be answered

#### Scenario: another organisation's flow
- **GIVEN** the same flow
- **WHEN** it is looked up in `org-b`
- **THEN** the answer SHALL be "No such flow"

#### Scenario: a missing flow
- **WHEN** a uuid that names no flow is looked up
- **THEN** the answer SHALL be "No such flow"
