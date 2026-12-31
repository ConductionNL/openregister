## ADDED Requirements

### Requirement: Every provider class an app registers is kept

`McpToolsService::addProvider()` MUST keep each distinct provider class an app registers, and MUST register the same provider class of the same app only once.

#### Scenario: A second provider class of the same app is kept

- **GIVEN** a provider of app `pipelinq` is registered
- **WHEN** `addProvider()` receives a provider of another class that also reports app `pipelinq`
- **THEN** both providers are registered and the tools of both are listed
- @e2e exclude {no screen: provider registration happens at boot; asserted by McpToolsServiceTest::testAddProviderKeepsASecondProviderClassOfTheSameApp}

#### Scenario: The same provider registered twice is kept once

- **GIVEN** a provider is registered through `RegisterMcpToolProvidersEvent`
- **WHEN** the app's own boot calls `addProvider()` with the same provider again
- **THEN** it is registered once
- @e2e exclude {no screen: provider registration happens at boot; asserted by McpToolsServiceTest::testAddProviderKeepsTheSameProviderOnce}
