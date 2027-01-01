---
status: done
---

# integration-openproject Specification

## Purpose
Links OpenProject work packages to OpenRegister objects. Reads come from the link table first (so the tab renders from the cached row while the source is down) and from the `openproject` source of the connector app (integriq, or openconnector under its old name) through the ExternalIntegrationRouter otherwise. The provider is offered when the connector app is installed; whether the `openproject` source itself is configured shows in the provider's health. It surfaces an explicit "Reconnect" banner when the token expires, and exposes its auth status through OCS capabilities. Per-work-package visibility is governed transitively by OpenProject's own ACLs.
## Requirements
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

### Requirement: Auth Expiry Surfaces Clearly

When OpenConnector reports `authStatus: 'expired'`, the tab SHALL display an explicit "Reconnect" banner, not silently 401.

#### Scenario: Expired token surfaces banner

- **GIVEN** OAuth token expired
- **WHEN** the tab loads
- **THEN** a banner with "Authorisation expired — reconnect" MUST be shown
- **AND** clicking MUST link to OpenConnector's credential management for the source

### Requirement: Widget Surfaces

The system SHALL render the standard four surfaces; the dashboard SHALL show open WPs assigned to the user; single-entity SHALL be a WP chip with status badge.

#### Scenario: Surfaces rendered

- **WHEN** the OpenProject integration renders
- **THEN** the system MUST provide the standard four surfaces, show open WPs assigned to the user on the dashboard, and render single-entity as a WP chip with status badge

### Requirement: Reference-Property Auto-Rendering

`referenceType: 'openproject'` SHALL render WP chip.

#### Scenario: Reference property renders WP chip

- **WHEN** a property with `referenceType: 'openproject'` is rendered
- **THEN** the system MUST render the WP chip

### Requirement: OCS Capabilities Includes Auth Status

Capabilities response SHALL include `authStatus` in the `openproject` integrations entry.

#### Scenario: Auth status present in capabilities

- **WHEN** the OCS capabilities response is generated
- **THEN** the system MUST include `authStatus` in the `openproject` integrations entry
- @e2e exclude a capabilities payload with no screen of its own; asserted by phpunit:Capabilities\OpenProjectAuthStatusCapabilityTest::testAuthStatusPresentInCapabilities (an administrator's `openproject` entry carries the router's probe as `authStatus`; a non-admin entry leaves it out)

`@e2e exclude covered by tests/Unit/Capabilities/IntegrationsCapabilityTest.php::testAdminCapabilitiesCarryTheAuthStatusOfTheOpenprojectEntry (phpunit), seen failing with authStatus left out of the admin row`

### Requirement: Permission Inheritance

The system SHALL expose `requiresPermission() === null`; OpenProject's own ACLs govern per-WP visibility transitively.

#### Scenario: Permission inherited from OpenProject

- **WHEN** `requiresPermission()` is evaluated for the OpenProject provider
- **THEN** it MUST return `null` so that OpenProject's own ACLs govern per-WP visibility transitively
- @e2e exclude {a provider descriptor with no screen of its own; asserted by phpunit:Service\Integration\Providers\LeafProvidersMetadataTest::testOpenProjectProviderMetadata (requiresPermission() is null, so OpenProject's ACLs govern; mutation: a non-null default turns it red)}

