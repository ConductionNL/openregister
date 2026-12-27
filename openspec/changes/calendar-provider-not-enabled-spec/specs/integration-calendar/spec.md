## MODIFIED Requirements

### Requirement: Calendar Provider Registration

The system SHALL ship a `CalendarProvider` implementing `IntegrationProvider`. The provider SHALL be registered as a DI-tagged service and SHALL appear in `IntegrationRegistry::list()` with id `calendar` whenever the Nextcloud Calendar app is installed and enabled.

#### Scenario: Provider appears when Calendar app is installed

- **GIVEN** the NC Calendar app is installed and enabled
- **WHEN** `IntegrationRegistry::getEnabled()` is called
- **THEN** the result MUST include a provider with `id='calendar'`, `group='comms'`, `requiredApp='calendar'`, `storageStrategy='link-table'`

`@e2e exclude registry contract (provider id, group, requiredApp, storageStrategy) read from IntegrationRegistry and GET /api/integrations, no screen shows these fields; asserted by CalendarProviderTest and LeafProvidersMetadataTest. The Meetings tab it enables is covered by integration-calendar-meetings.spec.ts`

#### Scenario: Provider not enabled when Calendar app is missing

@e2e exclude registry and discovery contract with no screen of its own; asserted by phpunit:Service\Integration\IntegrationRegistryTest::testGetEnabledFiltersDisabledProviders and Capabilities\IntegrationsCapabilityTest::testAvailableReflectsInstalledApp and Controller\IntegrationsControllerDescriptorGoldenTest::testShowAnswersOneDescriptorPerRoleOr404 (a registered provider that is not enabled answers its descriptor with enabled false; only an unregistered id is a 404)
- **GIVEN** the NC Calendar app is not installed
- **WHEN** `IntegrationRegistry::getEnabled()` is called
- **THEN** the result MUST NOT include the calendar provider
- **AND** `GET /api/integrations/calendar` MUST answer HTTP 200 with the provider's descriptor carrying `enabled: false`
- **AND** the OCS capabilities `integrations` block MUST list `calendar` with `enabled: false` and `available: false`, so a client can tell the integration exists but does not offer it
