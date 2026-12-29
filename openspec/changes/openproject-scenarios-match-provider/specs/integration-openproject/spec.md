## MODIFIED Requirements

### Requirement: OpenProject Provider Registration
The provider is offered when the connector app is installed; whether the `openproject` source is configured shows in its health.

#### Scenario: Provider present when the connector app is installed
- **GIVEN** the connector app (integriq, or openconnector under its old name) is installed
- **WHEN** `IntegrationRegistry::getEnabled()` is called
- **THEN** the OpenProject provider MUST be included

#### Scenario: Provider hidden when no connector app is installed
- **GIVEN** neither integriq nor openconnector is installed
- **WHEN** `IntegrationRegistry::getEnabled()` is called
- **THEN** the provider MUST NOT be included

### Requirement: Auth Requirements Declaration
`authRequirements()` returns `{type: 'external', configuredVia: 'openconnector', source: 'openproject', supports: ['oauth2', 'api-key']}`.

#### Scenario: Auth requirements returned
- **WHEN** `authRequirements()` is called on the OpenProject provider
- **THEN** the system MUST return that array

### Requirement: External Routing
Reads come from the link table first and from the `openproject` source otherwise.

#### Scenario: List linked WPs reads the link table first and the source otherwise
- **WHEN** the object's OpenProject list is read
- **THEN** the rows MUST come from the link table when the object has any, and from the source through `ExternalIntegrationRouter` otherwise
