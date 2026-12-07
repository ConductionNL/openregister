# openapi-generation

## ADDED Requirements

### Requirement: Clients can learn the versioned API prefix, and OpenRegister's own frontend uses it (REQ-OAS-PATH-002)

The public platform capability MUST publish `apiPath` under
`openregister.platform`, the app-relative prefix of the versioned API paths
(`/api/v1`). OpenRegister's own frontend MUST call the `/api/v1/` path of every
API route that has one, and MUST keep the unversioned path for routes that get
no alias (standard protocol paths and already versioned paths).

#### Scenario: a client sees the versioned prefix

- **GIVEN** any page or capabilities request
- **WHEN** the client reads `openregister.platform`
- **THEN** it SHALL find `apiPath: "/api/v1"`

#### Scenario: an OpenRegister page calls no deprecated path

- **GIVEN** the registers page of OpenRegister
- **WHEN** it loads its data
- **THEN** its requests SHALL go to `/api/v1/` paths
- **AND** no response SHALL carry a `Deprecation` header
