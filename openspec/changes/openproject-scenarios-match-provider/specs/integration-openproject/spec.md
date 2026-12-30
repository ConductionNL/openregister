## MODIFIED Requirements

### Requirement: OpenProject Provider Registration

The system SHALL register `OpenProjectProvider` with id='openproject', group='external', requiredApp=null, storage='external', `getOpenConnectorSource()='openproject'`.

#### Scenario: Provider present when the connector app is installed

- **GIVEN** the connector app (integriq, or openconnector under its old name) is installed
- **WHEN** `IntegrationRegistry::getEnabled()` is called
- **THEN** the OpenProject provider MUST be included
- **AND** whether the `openproject` source is configured MUST show in the provider's health, not in whether it is listed
- @e2e exclude a registry listing with no screen of its own; asserted by phpunit:Service\Integration\Providers\LeafProvidersMetadataTest::testOpenProjectProviderMetadata and phpunit:Service\Integration\Providers\LeafProvidersMetadataTest::testOpenProjectProviderMetadataOnARenamedInstance and phpunit:Service\Integration\ConnectorRoutedProviderTraitDirectTest::testItsHealthIsTheRoutersProbeOfIt

#### Scenario: Provider hidden when no connector app is installed

- **GIVEN** neither integriq nor openconnector is installed
- **WHEN** `IntegrationRegistry::getEnabled()` is called
- **THEN** the provider MUST NOT be included
- @e2e exclude a registry listing with no screen of its own; asserted by phpunit:Service\Integration\Providers\LeafProvidersMetadataTest::testOpenProjectProviderIsDisabledWithoutAnyConnector

### Requirement: Auth Requirements Declaration

`authRequirements()` SHALL return `{type: 'external', configuredVia: 'openconnector', source: 'openproject', supports: ['oauth2', 'api-key']}`: the credentials live in the connector's source, so OpenRegister declares where, not a config schema.

#### Scenario: Auth requirements returned

- **WHEN** `authRequirements()` is called on the OpenProject provider
- **THEN** the system MUST return `{type: 'external', configuredVia: 'openconnector', source: 'openproject', supports: ['oauth2', 'api-key']}`
- @e2e exclude a provider descriptor with no screen of its own; asserted by phpunit:Service\Integration\Providers\LeafProvidersMetadataTest::testOpenProjectProviderMetadata (it asserts the whole array)

### Requirement: External Routing

Reads SHALL come from the object's rows in the link table (`openregister_openproject_links`) when it has any, so the tab renders while the source is unconfigured or down, and otherwise from the `openproject` source through `ExternalIntegrationRouter`. Both are normalised to the row contract the tab reads.

#### Scenario: List linked WPs reads the link table first and the source otherwise

- **WHEN** the object's OpenProject list is read (`GET /api/objects/{register}/{schema}/{id}/openproject`)
- **THEN** the rows MUST come from the link table when the object has any
- **AND** otherwise `ExternalIntegrationRouter` MUST resolve the `openproject` source and invoke its list operation with the object context
- **AND** the rows MUST be normalised to the row contract the tab reads
- @e2e exclude a list contract with no screen of its own; asserted by phpunit:Service\Integration\Providers\OpenProjectListGoldenTest::testLinkRowsComeFirst and phpunit:Service\Integration\Providers\OpenProjectListGoldenTest::testTheSourceAnswersWithoutLinks and phpunit:Service\Integration\Providers\LeafProvidersMetadataTest::testOpenProjectProviderListRoutesThroughExternalRouter
