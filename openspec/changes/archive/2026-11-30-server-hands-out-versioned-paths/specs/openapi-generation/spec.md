# openapi-generation

## ADDED Requirements

### Requirement: Paths the server hands out are versioned, and object paths are recognised on both (REQ-OAS-PATH-003)

Every API path OpenRegister hands out in a response or a stored item (flow
node `optionsFrom`, flow webhook addresses, task and calendar event `LINK`s,
collaboration and URN object URLs) MUST name the `/api/v1/` path. Every place
that recognises an object API path (CloudEvent subjects, object references,
URN resolution, the schema breaking-change caller count) MUST accept the
`/api/v1/` path as well as the unversioned one until the sunset.

#### Scenario: a webhook address survives the sunset

- **GIVEN** a flow with an incoming webhook trigger
- **WHEN** the administrator reads its address
- **THEN** the address SHALL be under `/index.php/apps/openregister/api/v1/flows/hooks/`

#### Scenario: a write through the versioned path has a CloudEvent subject

- **GIVEN** a request to `/api/v1/objects/{register}/{schema}/{id}`
- **WHEN** its CloudEvent is formatted
- **THEN** its subject SHALL be `object:{register}/{schema}/{id}`

#### Scenario: a versioned object link gets a preview

- **GIVEN** a link `/apps/openregister/api/v1/objects/{registerId}/{schemaId}/{uuid}`
- **WHEN** the reference provider is asked to match it
- **THEN** it SHALL match and resolve to that object
