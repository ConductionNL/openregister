## MODIFIED Requirements

### Requirement: SettingsService MUST act as a thin facade delegating each domain to a specialized handler
`SettingsService` MUST be the single public entry point for settings persistence
and MUST delegate each domain to a dedicated `Service\Settings\*` handler
(LLM, File, Object/Retention, Cache, SOLR, Configuration, search backend,
validation). Handlers MAY be lazy-loaded through the app container to break
circular dependencies during dependency-injection bootstrap. The facade MUST NOT
embed domain business logic of the testing/using kind (connection testing,
embedding generation, chat execution, searching) — those belong to the
respective business-logic services.

#### Scenario: Facade delegates a domain call to its handler
@e2e exclude a service contract with no screen of its own; asserted by phpunit:Service\SettingsServiceTest::testGetLLMSettingsOnly
- **GIVEN** a configured `SettingsService` with its handlers injected
- **WHEN** `getLLMSettingsOnly()` is called
- **THEN** the call MUST be forwarded to `LlmSettingsHandler::getLLMSettingsOnly`
- **AND** the handler's result MUST be returned unchanged

#### Scenario: Bootstrap-critical reads avoid uninitialized handlers
- **GIVEN** the search-backend configuration is needed during DI bootstrap
- **WHEN** `getSearchBackendConfig()` is called before its handler is fully wired
- **THEN** the facade MUST read the value directly from `IAppConfig` and return a
  safe default (`active: 'solr'`, `available: ['solr','elasticsearch']`) on
  empty or error rather than dereferencing an uninitialized handler
- @e2e exclude a dependency-injection bootstrap path no browser can reach; PHPUnit SearchBackendHandlerTest::testGetSearchBackendConfigReturnsDefaultWhenEmpty and SettingsServiceDeepTest::testGetSearchBackendConfigReturnsDatabase
