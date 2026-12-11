---
status: done
---

# settings-management Specification

## Purpose
Manages OpenRegister configuration across all domains (LLM, File, Object, Retention, Archival, SOLR, search backend, RBAC, Multitenancy, Organisation, n8n, Publishing) through a sliced typed get/update pattern that persists each domain as a JSON blob in IAppConfig with defaults backfill and PATCH-merge semantics. A thin SettingsService facade delegates each domain to a dedicated handler and additionally orchestrates cache statistics and clearing, mass object validation in serial or parallel batch jobs, environment introspection, and configuration rebase.

## Requirements
### Requirement: Per-domain settings MUST follow a sliced typed get/update pattern persisted as JSON in IAppConfig
Each configuration domain MUST expose a typed retrieval method
(`getXSettingsOnly()` form) and a typed update method
(`updateXSettingsOnly(array $data)` form). The retrieval method MUST read a
single JSON-encoded blob from `IAppConfig` under the `openregister` app and the
domain's key, MUST return a complete defaults structure when the stored value is
empty or unset, and MUST backfill any individually missing keys with their
defaults for backward compatibility. The update method MUST apply PATCH
semantics — merging the incoming partial data over the currently stored values
so that omitted keys retain their existing value — and MUST persist the merged
result back as a JSON string. The domains covered by this pattern are: LLM,
File, Object, Retention, Archival, SOLR, search backend, RBAC, Multitenancy,
Organisation, n8n, and Publishing.

#### Scenario: Retrieve an unconfigured domain returns defaults
- **GIVEN** the `llm` app-config key is empty or unset
- **WHEN** `getLLMSettingsOnly()` is called
- **THEN** a complete default structure MUST be returned (e.g. `enabled` is
  `false`, provider sub-configs present with their default URLs/models, and
  `vectorConfig` defaulting to `backend: 'php'`, `solrField: '_embedding_'`)
- **AND** no value MUST be written to `IAppConfig` as a side effect of reading
- @e2e exclude a read of IAppConfig with no screen that can show the stored-or-default distinction or the absence of a write; PHPUnit LlmSettingsHandlerTest::testGetLlmSettingsReturnsDefaultWhenEmpty; an API check is Newman's job, Playwright tests the UI only

#### Scenario: Update applies PATCH-merge over stored values
- **GIVEN** a domain already has stored settings in `IAppConfig`
- **WHEN** `updateXSettingsOnly($data)` is called with only a subset of keys
- **THEN** the supplied keys MUST overwrite their stored counterparts
- **AND** keys absent from `$data` MUST retain their previously stored values
- **AND** the merged result MUST be JSON-encoded and written back under the
  domain's app-config key
- **AND** the merged settings MUST be returned to the caller
- @e2e exclude the merge runs in the handler; a screen shows the values the server returns and cannot tell a merged key from one it re-sent (the LLM enable toggle sends only {enabled} via patchLlmSettings); PHPUnit LlmSettingsHandlerTest::testUpdateLlmSettingsPatchBehavior

#### Scenario: All enumerated domains expose the get/update pair
- **GIVEN** the settings facade
- **THEN** each of LLM, File, Object, Retention, Archival, SOLR, search backend,
  RBAC, Multitenancy, Organisation, n8n, and Publishing MUST be reachable through
  its typed getter and (where mutable) its typed updater
- @e2e exclude a structural property of the PHP facade with no screen; PHPUnit SettingsStraightThroughTest::testTheDomainMapCoversEveryUpdateMethodOnTheFacade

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
- **GIVEN** a configured `SettingsService` with its handlers injected
- **WHEN** `updateSolrSettingsOnly($data)` is called
- **THEN** the call MUST be forwarded to `SolrSettingsHandler::updateSolrSettingsOnly`
- **AND** the handler's result MUST be returned unchanged
- @e2e exclude in-process delegation between PHP classes, invisible to a browser; PHPUnit SettingsStraightThroughTest::testWithNoGateWiredEveryDomainWritesStraightThrough

#### Scenario: Bootstrap-critical reads avoid uninitialized handlers
- **GIVEN** the search-backend configuration is needed during DI bootstrap
- **WHEN** `getSearchBackendConfig()` is called before its handler is fully wired
- **THEN** the facade MUST read the value directly from `IAppConfig` and return a
  safe default (`active: 'solr'`, `available: ['solr','elasticsearch']`) on
  empty or error rather than dereferencing an uninitialized handler
- @e2e exclude a dependency-injection bootstrap path no browser can reach; PHPUnit SearchBackendHandlerTest::testGetSearchBackendConfigReturnsDefaultWhenEmpty and SettingsServiceDeepTest::testGetSearchBackendConfigReturnsDatabase

### Requirement: The capability MUST orchestrate cache statistics, clearing, and warmup
The facade MUST expose cache management delegated to `CacheSettingsHandler`:
gathering cache statistics, clearing a named cache type or all caches, and
warming the names cache. Clearing MUST accept an optional cache type and MUST
default to clearing all caches when none is supplied.

#### Scenario: Clear cache with no type clears everything
- **WHEN** `clearCache()` is called with no argument
- **THEN** the handler MUST be invoked with cache type `'all'`
- **AND** a result array describing the clear operation MUST be returned
- @e2e tests/e2e/ci/settings-management.spec.ts

#### Scenario: Cache statistics are aggregated into dashboard stats
- **WHEN** `getStats()` is called
- **THEN** the returned array MUST include a `cache` section sourced from
  `getCacheStats()`
- **AND** a failure to gather cache stats MUST be captured as an `error` entry
  rather than aborting the whole stats response
- @e2e exclude the cache section of GET /api/settings/stats is shown on no screen (the Cache tab reads GET /api/settings/cache); PHPUnit SettingsServiceTest::testGetStatsHandlesCacheStatsException and ::testGetStatsWithCacheExceptionRecordsErrorInCacheKey

### Requirement: Mass validation MUST orchestrate batch jobs over all objects with serial or parallel processing
Mass validation MUST validate the `mode` parameter (only `serial` or `parallel`)
and the `batchSize` parameter (between 1 and 5000), MUST partition the total
object count (optionally capped by `maxObjects`) into evenly-sized batch jobs,
and MUST re-save each object through `ObjectService::saveObject` to re-trigger
business logic. In serial mode batches are processed sequentially; in parallel
mode they are processed in fixed-size chunks. The `collectErrors` flag MUST
control whether processing collects all errors or short-circuits on the first
failure. The operation MUST return aggregate statistics including processed,
successful, and failed counts, duration, throughput, and memory usage.

#### Scenario: Invalid mode is rejected
- **WHEN** `massValidateObjects(mode: 'turbo')` is called
- **THEN** an `InvalidArgumentException` MUST be thrown before any object is
  processed
- @e2e exclude the mass validate dialog only offers serial and parallel, so a browser cannot send another mode; PHPUnit SettingsServiceTest::testMassValidateObjectsInvalidMode and ::testMassValidateObjectsModeValidatedFirst

#### Scenario: collectErrors short-circuit behavior
- **GIVEN** an object fails to re-save during serial processing
- **WHEN** `collectErrors` is `false`
- **THEN** processing of the current batch MUST stop at the first failure
- @e2e exclude needs an object whose re-save fails, which a clean instance cannot produce from the UI; PHPUnit SettingsServiceMassValidateGoldenTest::testMassValidateGolden ('serial with objects' with collectErrors false)

#### Scenario: collectErrors accumulates all failures
- **GIVEN** multiple objects fail to re-save during processing
- **WHEN** `collectErrors` is `true`
- **THEN** processing MUST continue past each failure
- **AND** every failure MUST be accumulated into the `errors` array
- @e2e exclude needs objects whose re-save fails, which a clean instance cannot produce from the UI; PHPUnit SettingsServiceTest::testMassValidateObjectsCollectsErrorsAndContinues

#### Scenario: Results carry aggregate statistics
- **WHEN** a mass-validation run completes
- **THEN** the result MUST include `stats` with `total_objects`,
  `processed_objects`, `successful_saves`, `failed_saves`, `duration_seconds`,
  `batches_processed`, and `objects_per_second`
- **AND** a `memory_usage` section with start/end/peak figures
- @e2e tests/e2e/ci/settings-management.spec.ts

### Requirement: The capability MUST expose environment introspection and configuration rebase
The facade MUST expose read-only environment introspection — application
version info, cached database information, and PostgreSQL extension presence —
and a `rebase` operation that resets or rebuilds selected configuration
components (SOLR configuration, cache). Introspection MUST degrade gracefully
when data is unavailable (e.g. return `null`/empty rather than throwing), and
`rebase` MUST report per-component outcomes and overall success.

#### Scenario: PostgreSQL extension check on a non-Postgres database
- **GIVEN** the cached database info reports a non-PostgreSQL engine or is absent
- **WHEN** `hasPostgresExtension('vector')` is called
- **THEN** it MUST return `false`
- **AND** `getPostgresExtensions()` MUST return an empty array
- @e2e exclude depends on the database engine, fixed per instance (the e2e stack runs PostgreSQL); PHPUnit SettingsServiceTest::testHasPostgresExtensionNotPostgres and ::testGetPostgresExtensionsNotPostgres

#### Scenario: Rebase a selected component
- **WHEN** `rebase(['components' => ['cache']])` is called
- **THEN** the cache MUST be cleared
- **AND** the result MUST report `success: true` with a `rebased.cache` entry
  and a `timestamp`
- @e2e exclude the rebase dialog posts no component list, so no screen selects one; PHPUnit SettingsServiceTest::testRebaseCacheOnly and ::testRebaseCacheComponent

#### Scenario: Rebase failure is reported, not thrown
- **GIVEN** a rebase sub-operation raises an exception
- **WHEN** `rebase()` is called
- **THEN** the result MUST report `success: false` with an `error` of
  `'Rebase failed'` and the exception message rather than propagating the throw
- @e2e exclude needs a rebase sub-operation that throws, which a live instance cannot be made to do from the UI; PHPUnit SettingsServiceTest::testRebaseExceptionPath and ::testRebaseReturnsErrorOnException

### Requirement: The settings facade writes drafts and seeds defaults from an administered action (REQ-CAD-006)

Every domain handler behind the settings facade SHALL accept a draft write
as well as a live write, so that no domain can be changed outside the
deployment lifecycle once drafting is switched on. Seeding a working
default configuration SHALL be available as an administered action on a
running instance, and SHALL write drafts rather than live values.

#### Scenario: no domain escapes the lifecycle

- **GIVEN** drafting switched on
- **WHEN** a setting in any domain is written
- **THEN** it is written as a draft and the live value is unchanged
- @e2e exclude {drafting is switched on by the instance flag configuration_drafting, which is reserved so it cannot travel inside a deployment and therefore has no HTTP door; asserted for all nine update methods in tests/Unit/Service/SettingsStraightThroughTest.php::testWithDraftingOnNoDomainEscapesTheLifecycle}

#### Scenario: a new instance gets a working vocabulary to review

- **GIVEN** an administrator on a fresh instance
- **WHEN** they run the seed action
- **THEN** the defaults exist as a draft set, ready to review and deploy
- @e2e tests/e2e/ci/configuration-deployment.spec.ts
