---
status: done
---

# integration-registry Specification

## Purpose
Provides a pluggable integration registry that lets OpenRegister link external and Nextcloud services to objects through a common `IntegrationProvider` contract, auto-registered via DI tags and resolvable through the `IntegrationRegistry` service. Ships the eight built-in NC integrations (files, notes, tasks, calendar, mail, contacts, deck, talk) while preserving their legacy linking behavior, validates schema `linkedTypes` against the registry, routes external providers through OpenConnector, advertises enabled integrations via OCS capabilities, and supplies a CI parity gate, a scaffold script, and an OCC listing command.
## Requirements
### Requirement: Legacy Deck and Note link services MUST preserve their non-provider behavior

The system MUST retain, for the migration to the `deck` and `notes`
`IntegrationProvider`s, the behavior of the legacy flat services. `DeckCardService`
MUST list an object's Deck links enriched best-effort with `dueDate`, `labels`,
and `assignees` resolved from the live Deck card (degrading to `null`/`[]` when
Deck is disabled or the card is deleted), MUST support linking an existing card
or creating a new one, MUST support board-scoped reverse lookup
(`getObjectsForBoard`), and MUST delete all links for an object on cleanup.
`NoteService` MUST back object notes with Nextcloud `ICommentsManager` comments
under objectType `openregister`, and MUST enforce an author-only edit guard on
note updates while allowing cleanup-time bulk deletion.

#### Scenario: Deck link enrichment degrades gracefully when a card is gone
- **GIVEN** an object with a Deck link whose underlying card has been deleted from Deck
- **WHEN** `DeckCardService::getCardsForObject()` runs
- **THEN** the stale link MUST still be returned in `results`
- **AND** its `dueDate` MUST be `null` and `labels`/`assignees` MUST be empty arrays (no exception)
- @e2e exclude covered by tests/Unit/Service/DeckCardServiceAppPresentTest.php::testGetCardsForObjectUsesDefaultsForStaleOrNonObjectCards (phpunit)

#### Scenario: Reverse lookup of objects linked to a board
- **GIVEN** several objects with Deck links on board id `42`
- **WHEN** `DeckCardService::getObjectsForBoard(42)` is called
- **THEN** the method MUST return the serialized link rows for every object linked to a card on that board
- @e2e exclude covered by tests/Unit/Service/DeckCardServiceAppPresentTest.php::testGetObjectsForBoardReturnsLinksWhenDeckGrantsBoardAccess (phpunit)

#### Scenario: Object delete cascades Deck link cleanup
- **GIVEN** an object with three Deck links
- **WHEN** the object is deleted and `deleteLinksForObject($uuid)` runs
- **THEN** all three link rows MUST be removed and the deleted count MUST be returned
- @e2e exclude a cleanup on object delete, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\DeckCardServiceTest::testDeleteLinksForObject and phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectRelationCleanupServiceTest::testCleanupInvokesAllSixEntityCleanupsWithTheObjectUuid

#### Scenario: A note can only be edited by its author
- **GIVEN** a note created by user `alice` on an object
- **WHEN** user `bob` calls `NoteService::updateNote()` for that note
- **THEN** the service MUST reject the update ("You can only edit your own notes")
- **AND** when `alice` updates it the comment message MUST be saved via `ICommentsManager`

#### Scenario: Object delete cascades note cleanup
- **GIVEN** an object with several notes (comments) under objectType `openregister`
- **WHEN** `NoteService::deleteNotesForObject($uuid)` runs
- **THEN** every comment for that object MUST be deleted via `ICommentsManager::deleteCommentsAtObject`
- @e2e exclude a cleanup on object delete, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\NoteServiceLockTest::testDeletingAnObjectsNotesRemovesEveryCommentAtIt and phpunit:OCA\OpenRegister\Tests\Unit\Service\ObjectRelationCleanupServiceTest::testCleanupInvokesAllSixEntityCleanupsWithTheObjectUuid

### Requirement: The legacy CalDAV task link service MUST preserve VTODO linking semantics

`TaskService` MUST link Nextcloud CalDAV VTODO items to OpenRegister objects for
the migration to the `tasks` `IntegrationProvider`. It MUST create VTODOs
carrying `X-OPENREGISTER-REGISTER` / `X-OPENREGISTER-SCHEMA` /
`X-OPENREGISTER-OBJECT` properties plus an RFC 9253 `LINK` property, MUST list an
object's tasks by scanning the user's first VTODO-supporting calendar and
matching on the object UUID, MUST list all of a user's tasks across every
VTODO-supporting calendar with optional status/assignee filtering and due-date
ordering, and MUST support updating and deleting a task by calendar id + URI.

#### Scenario: Creating a task links it back to the object
- **GIVEN** a user with a VTODO-supporting calendar and an object `obj-1` titled `Aanvraag X`
- **WHEN** `TaskService::createTask($registerId, $schemaId, 'obj-1', 'Aanvraag X', $data)` is called
- **THEN** a VTODO MUST be stored carrying `X-OPENREGISTER-OBJECT:obj-1` plus register/schema properties
- **AND** an RFC 9253 `LINK;LINKREL="related"` property MUST reference the object's API path
- @e2e exclude the stored VTODO, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\TaskServiceTest::testACreatedTaskLinksBackToTheObject

#### Scenario: Listing tasks for an object filters by the linking property
- **GIVEN** several VTODOs in the calendar, only some carrying `X-OPENREGISTER-OBJECT:obj-1`
- **WHEN** `TaskService::getTasksForObject('obj-1')` is called
- **THEN** only VTODOs whose `objectUuid` equals `obj-1` MUST be returned
- @e2e exclude a service read, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\TaskServiceTest::testGetTasksForObjectReturnsMatchingTasks and phpunit:OCA\OpenRegister\Tests\Unit\Service\TaskServiceTest::testGetTasksForObjectSkipsNonMatchingUuid

#### Scenario: Cross-calendar task listing is filtered and ordered
- **GIVEN** a user with tasks across two VTODO-supporting calendars
- **WHEN** `TaskService::getAllUserTasks(status: 'needs-action', assignee: 'jan')` is called
- **THEN** only `needs-action` tasks whose description carries `Assigned to: jan` MUST be returned
- **AND** the results MUST be ordered by due date (soonest first, undated last) and paginated by limit/offset
- @e2e exclude behaviour with no screen of its own; covered in part by phpunit:Service\TaskServiceAllUserTasksGoldenTest::testAllUserTasksGolden (tasks of every VTODO calendar of the user, a case-insensitive status filter, soonest due first with undated last, and limit/offset pages, data sets 'all, sorted by due', 'status filter, any case', 'page' and 'page past the end'). Not asserted: the assignee filter, which `getAllUserTasks()` does not take (an assignee is carried by the task projection, not by prose in the description)

#### Scenario: No suitable calendar raises a typed error
- **GIVEN** a user with no VTODO-supporting calendar
- **WHEN** `TaskService::createTask(...)` resolves the target calendar
- **THEN** the service MUST raise `NoVtodoCalendarException` rather than silently failing
- @e2e exclude a service error, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Task\VtodoCalendarLocatorTest::testNoVtodoCalendarIsANamedException

### Requirement: The system MUST define an `IntegrationProvider` interface

OpenRegister MUST expose `OCA\OpenRegister\Service\Integration\IntegrationProvider` with the methods `getId(): string`, `getLabel(): string`, `getIcon(): string`, `isEnabled(): bool`, `getStorageStrategy(): string`, `authRequirements(): array`, `linkedColumnName(): ?string`, `query(string $objectUuid): iterable`, `mutate(string $objectUuid, array $payload): void`. The interface MUST be PHP-namespace-stable (changes are breaking).

#### Scenario: Implementing IntegrationProvider declares an id
- GIVEN a class `MyServiceProvider` implementing `IntegrationProvider`
- WHEN the class is loaded
- THEN `MyServiceProvider::getId()` MUST return a non-empty string
- AND the string MUST be unique across all registered providers in this OR install
- @e2e exclude the integration registry's PHP API for apps, with no screen; asserted by IntegrationProviderTest::testGetIdReturnsConcreteValue and IntegrationRegistryTest::testDuplicateIdKeepsFirstRegistration

### Requirement: An integration MAY declare extra top-level keys of its list answer

The object-integration list route (`GET /api/objects/{register}/{schema}/{id}/integrations/{integrationId}`) answers the envelope `{items, results, total, nextCursor}`. A provider whose `list()` answer carries further documented top-level keys (for example `appliedLayers` and `withheld`, which explain how a layout answer was composed) MAY implement `OCA\OpenRegister\Service\Integration\DeclaresListExtraKeys` and name them in `listExtraKeys(): array`. The route MUST then pass exactly those keys through, unchanged, next to the envelope. Keys a provider does not declare MUST be dropped, as for a provider that implements no such interface, and a declared key MUST NOT replace one of the envelope's own keys. The interface is optional: a provider without it answers exactly as before.

#### Scenario: A declared extra key reaches the consumer unchanged
- GIVEN a provider that declares `appliedLayers` and `withheld`
- AND its `list()` answers `{items: [...], total: 1, nextCursor: null, appliedLayers: [...], withheld: [...], internal: ...}`
- WHEN a caller lists that integration on an object it may read
- THEN the answer carries `appliedLayers` and `withheld` with the values the provider returned
- AND the answer carries no `internal` key
- @e2e exclude an API answer's key set with no screen of its own; asserted by ObjectIntegrationsControllerTest::testIndexPassesThroughTheExtraKeysAProviderDeclares

#### Scenario: A declared key cannot override the envelope
- GIVEN a provider that declares `total`
- WHEN it lists
- THEN `total` is the envelope's own total, as for any provider
- @e2e exclude an API answer's key set with no screen of its own; asserted by ObjectIntegrationsControllerTest::testIndexPassesThroughTheExtraKeysAProviderDeclares (the provider declares `total`; the answer keeps the envelope's)

#### Scenario: A provider that declares nothing is unchanged
- GIVEN a provider that does not implement `DeclaresListExtraKeys`
- WHEN its `list()` answer carries extra top-level keys
- THEN the answer is the envelope alone
- @e2e exclude an API answer's key set with no screen of its own; asserted by ObjectIntegrationsControllerTest::testIndexDropsExtraKeysOfAProviderThatDeclaresNone

### Requirement: The system MUST expose an `IntegrationRegistry` service

OpenRegister MUST expose `OCA\OpenRegister\Service\Integration\IntegrationRegistry` as a public DI-resolvable service with: `register(IntegrationProvider $p): void`, `listAll(): iterable<IntegrationProvider>`, `listEnabled(): iterable<IntegrationProvider>`, `listIds(): array<string>`, `getById(string $id): ?IntegrationProvider`, `requireById(string $id): IntegrationProvider`. `requireById()` MUST throw `IntegrationNotFoundException` for unknown ids. Any service implementing `IntegrationProvider` and tagged `IntegrationProvider` in the DI container MUST be auto-registered at boot.

#### Scenario: Auto-register a provider via DI tag
- GIVEN `MyServiceProvider` is declared with `<service>...<tag name="IntegrationProvider"/></service>` in the DI container
- WHEN the registry is resolved for the first time
- THEN `IntegrationRegistry::listAll()` MUST include `MyServiceProvider`
- AND `IntegrationRegistry::getById('my-service')` MUST return that instance
- @e2e exclude the integration registry's PHP API for apps, with no screen; asserted by IntegrationRegistryProviderLoaderTest::testLoadersRunAfterTheBuiltinsInOrderAndBeforeTheLeaves and IntegrationRegistryBuiltinLoaderTest::testTheBuiltinLoaderRunsOnceOnTheFirstRead (providers come from loaders, not a DI tag)

#### Scenario: Filter to enabled providers
- GIVEN two providers `Files` (enabled) and `Talk` (NC Talk app not installed, `isEnabled() === false`)
- WHEN `listEnabled()` is called
- THEN the iterable MUST yield `Files` only
- AND `listAll()` MUST yield both
- @e2e exclude the integration registry's PHP API for apps, with no screen; asserted by IntegrationRegistryTest::testGetEnabledFiltersDisabledProviders and IntegrationRegistryTest::testListReturnsAllProvidersRegardlessOfEnabled

#### Scenario: requireById throws on unknown id
- GIVEN `MyServiceProvider` is NOT registered
- WHEN `requireById('my-service')` is called
- THEN the registry MUST throw `IntegrationNotFoundException`
- AND the exception MUST expose `getId() === 'my-service'`
- @e2e exclude the integration registry's PHP API for apps, with no screen; IntegrationRegistryTest::testGetReturnsNullForUnknownId asserts the lookup that ships; gap: no requireById()/IntegrationNotFoundException is built

### Requirement: The 8 built-in NC types MUST be migrated to providers

OpenRegister MUST ship 8 builtin `IntegrationProvider` implementations under `lib/Service/Integration/Builtin/` for: `files`, `notes`, `tasks`, `calendar`, `mail`, `contacts`, `deck`, `talk`. Each MUST preserve the current `LinkedEntityService::TYPE_COLUMN_MAP` key as its `getId()` for backwards compatibility with existing schemas.

#### Scenario: Existing schema with `linkedTypes: ['files', 'notes']` keeps working
- GIVEN a schema configured with `configuration.linkedTypes = ['files', 'notes']` before this change
- WHEN OR is upgraded to the version shipping the registry
- THEN the schema MUST still load without validation errors
- AND `IntegrationRegistry::getById('files')` MUST return the `FilesProvider`
- AND `IntegrationRegistry::getById('notes')` MUST return the `NotesProvider`
- @e2e exclude schema configuration validation with no screen of its own; asserted by SchemaLinkedTypesTest::testLegacyLinkedTypesStillAccepted

### Requirement: Schema linkedTypes validation MUST consult the registry

`Schema::validateLinkedTypesValue()` MUST call `IntegrationRegistry::listIds()` instead of any hardcoded constant. Validation MUST be permissive on read (unknown ids generate a `LoggerInterface::warning()` but do NOT throw), strict on write (POST/PUT/PATCH adding an unknown id MUST return `400 Bad Request` with a structured error body pointing at the unknown id).

#### Scenario: Read with stale linkedTypes id
- GIVEN a stored schema has `configuration.linkedTypes = ['files', 'historic-removed-type']`
- AND no provider with id `historic-removed-type` is registered
- WHEN the schema is read via `GET /api/schemas/{id}`
- THEN the response MUST include the schema unchanged
- AND a warning MUST be logged: `LinkedTypes references unknown integration 'historic-removed-type'`
- @e2e exclude a REST schema read with no screen of its own; asserted by SchemaLinkedTypesTest::testUnknownLinkedTypeDroppedNotThrown and SchemaLinkedTypesTest::testUnknownLinkedTypeLeavesTheKnownOnes; gap: the stale id is dropped on hydrate, where the spec says the response keeps it

#### Scenario: Write with unknown linkedTypes id
- WHEN `PUT /api/schemas/{id}` is called with `configuration.linkedTypes = ['files', 'unknown-id']`
- THEN OR MUST return `400 Bad Request`
- AND the response body MUST include `error.unknownLinkedType: 'unknown-id'`
- AND no other validation MUST run after this failure (short-circuit)
- @e2e exclude a REST schema write with no screen of its own; asserted by SchemaLinkedTypesTest::testUnknownLinkedTypeRejected and SchemaLinkedTypesTest::testUnknownLinkedTypeErrorListsValidValues

### Requirement: External-strategy providers MUST route through OpenConnector

Providers returning `getStorageStrategy() === 'external'` MUST be dispatched via `OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter`. The router MUST forward `query()` and `mutate()` calls to the OpenConnector source declared by the provider; OR MUST NOT store credentials for external integrations.

#### Scenario: External provider's query goes through OpenConnector
- GIVEN a provider `OpenProjectProvider` with `getStorageStrategy() === 'external'` referencing OpenConnector source `openproject-prod`
- WHEN `OpenProjectProvider::query('object-uuid-123')` is called via the router
- THEN the router MUST dispatch the query to OpenConnector source `openproject-prod`
- AND OR's database MUST NOT receive any persistence write for this query
- AND the router MUST surface the source's auth status (OK / needs-reauth / disconnected) on the response envelope
- @e2e exclude a server-side dispatch to an OpenConnector source, no screen of its own; asserted by ExternalIntegrationRouterTest and ExternalIntegrationRouterDispatchGoldenTest

### Requirement: Registered integrations MUST be advertised via OCS capabilities

The system MUST expose `openregister.integrations` in `GET /ocs/v2.php/cloud/capabilities` as the array of currently `isEnabled()`-true provider ids. Disabled providers (NC app not installed) MUST NOT appear.

#### Scenario: Capability lists enabled integrations
- GIVEN `Files` and `Notes` providers report `isEnabled() === true`, `Talk` reports `false`
- WHEN `GET /ocs/v2.php/cloud/capabilities` is called
- THEN the response body MUST include `openregister.integrations: ['files', 'notes']`
- AND the array MUST NOT include `'talk'`
- @e2e exclude an OCS capabilities answer with no screen; asserted by CapabilityRegistrarTest::testTheIntegrationsCapabilityReadsTheSemanticProviderCatalogue

### Requirement: A CI parity gate MUST enforce backend ↔ frontend pairing

A script `scripts/check-integration-parity.sh` MUST exit non-zero when:
1. Any backend `IntegrationProvider::getId()` lacks a matching frontend `OCA.OpenRegister.integrations.register({id})` call in `nextcloud-vue/src/integrations/`.
2. Any frontend registration lacks a matching backend provider.

The script MUST be invoked by `hydra/scripts/run-hydra-gates.sh` as gate #15 and by the OR repo's CI workflow. Per ADR-019, tab-only or widget-only integrations are CI-blocking.

#### Scenario: Backend without frontend fails the gate
- GIVEN a backend `MyServiceProvider` exists with `getId() === 'my-service'`
- AND `nextcloud-vue/src/integrations/index.js` does NOT call `register({id: 'my-service', ...})`
- WHEN `bash scripts/check-integration-parity.sh` runs
- THEN the script MUST exit with status code 1
- AND the script MUST print: `parity: backend 'my-service' has no frontend registration`
- @e2e exclude a CI shell gate (scripts/check-integration-parity.sh) with no screen; gap: no test runs the script

#### Scenario: Frontend without backend fails the gate
- GIVEN no backend provider with `getId() === 'orphan'` is registered
- AND `nextcloud-vue/src/integrations/index.js` calls `register({id: 'orphan', ...})`
- WHEN the script runs
- THEN the script MUST exit with status code 1
- AND the script MUST print: `parity: frontend 'orphan' has no backend provider`
- @e2e exclude a CI shell gate (scripts/check-integration-parity.sh) with no screen; gap: no test runs the script

### Requirement: A scaffold script MUST be provided for new integrations

OpenRegister MUST ship `scripts/scaffold-integration.sh <id>` generating: a stub `lib/Service/Integration/Builtin/{Id}Provider.php`, a stub frontend registration in `nextcloud-vue/src/integrations/{id}/index.js`, a unit-test stub at `tests/Unit/Service/Integration/Builtin/{Id}ProviderTest.php`, and a stub spec delta. The script MUST refuse to overwrite existing files; safe to re-run after deletion.

#### Scenario: Scaffold a new integration
- GIVEN no integration with id `wiki` exists
- WHEN `bash scripts/scaffold-integration.sh wiki` is run
- THEN the script MUST create `lib/Service/Integration/Builtin/WikiProvider.php` (PHP stub implementing `IntegrationProvider`)
- AND `nextcloud-vue/src/integrations/wiki/index.js` (FE registration stub)
- AND `tests/Unit/Service/Integration/Builtin/WikiProviderTest.php`
- AND a spec delta stub
- AND running it again MUST fail with "files already exist; delete first or run with --force"
- @e2e exclude a developer shell script (scripts/scaffold-integration.sh) with no screen; gap: no test runs the script

### Requirement: An OCC console command MUST list registered integrations

OpenRegister MUST add `openregister:integrations:list` to `php occ` listing every registered provider with: id, label, enabled-state, storage-strategy, and auth-requirements summary.

#### Scenario: List integrations from the CLI
- GIVEN providers `Files` (enabled, native, no auth), `OpenProject` (enabled, external, OAuth-required), `Talk` (disabled — NC Talk not installed)
- WHEN `php occ openregister:integrations:list` is run
- THEN the output MUST include rows for all 3 providers
- AND the row for `OpenProject` MUST show `external (OpenConnector source)` for storage-strategy
- AND the row for `Talk` MUST show `disabled` for state
- AND no row MUST be missing from the output regardless of enabled state
- @e2e exclude an occ command with no screen; gap: no openregister:integrations:list command ships (the MCP integrations tool lists them, IntegrationsToolProviderTest::testListIntegrationsDiscovery)

### Requirement: External-strategy sources MAY be flagged mock to short-circuit the upstream call

`ExternalIntegrationRouter` SHALL support an opt-in, per-source **mock mode** so
an external integration leaf is demonstrably functional end-to-end without real
upstream credentials, while leaving the real call path unchanged for non-mock
sources.

When the resolved OpenConnector source carries `configuration.mock === true`,
`ExternalIntegrationRouter::call()` and `::callWithMeta()` SHALL short-circuit
and return the canned `configuration.mockResponse` body WITHOUT performing a
real CallService/HTTP call. The canned body SHALL be shaped exactly like the
real upstream response so the leaf's existing extractor and the consuming app's
mappers consume it unchanged.

- `call()` SHALL return `configuration.mockResponse` (an empty `{}` body when it
  is absent or non-array — never a fatal/500).
- `callWithMeta()` SHALL return `{ body, meta }` where `body` is the canned body
  and `meta` is `{ status, durationMs, correlationId, headers }` synthesized
  with defaults (`status:200`, a non-zero `durationMs`, a fresh fake
  `correlationId`) and overridable via `configuration.mockMeta`. No request or
  response body SHALL ever appear in `meta`.
- The router SHALL read only the source's transport `configuration` to detect
  the flag and resolve the fixture — never a credential.
- For a source WITHOUT `configuration.mock`, `call()` / `callWithMeta()` SHALL
  behave byte-for-byte as before (real CallService call, the same upstream-status
  assertion, the same degraded `ProviderUnavailableException` classification).

#### Scenario: a mock-flagged source returns the canned body without a real call

- **GIVEN** an OpenConnector source resolved with `configuration.mock === true`
  and a `configuration.mockResponse`
- **WHEN** an external leaf calls `ExternalIntegrationRouter::call()`
- **THEN** the canned `mockResponse` is returned and the OpenConnector
  `CallService` is never invoked
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Integration\ExternalIntegrationRouterTest::testCallReturnsCannedMockBodyWithoutRealCall

#### Scenario: callWithMeta returns the canned body plus synthesized audit meta

- **GIVEN** a mock-flagged `brp-haalcentraal` source with a canned `personen`
  `mockResponse`
- **WHEN** the BRP leaf calls `ExternalIntegrationRouter::callWithMeta()`
- **THEN** the result is `{ body, meta }` with `meta.status === 200`, a non-zero
  `meta.durationMs`, and a non-null `meta.correlationId` (overridable via
  `configuration.mockMeta`), and no real call is made
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Integration\ExternalIntegrationRouterTest::testCallWithMetaReturnsCannedBodyAndSynthesizedMeta

#### Scenario: a mock flag without a fixture yields an empty body, never a fatal

- **GIVEN** a source flagged `configuration.mock === true` but with no
  `configuration.mockResponse`
- **WHEN** `ExternalIntegrationRouter::call()` runs
- **THEN** an empty `{}` body is returned and the leaf's extractor yields an
  empty result set (no fatal/500)
- @e2e exclude {a router contract with no screen of its own; asserted by phpunit:Service\Integration\ExternalIntegrationRouterTest::testCallReturnsEmptyBodyWhenMockResponseAbsent (a mock-flagged source without mockResponse returns an empty body, no exception)}

#### Scenario: a non-mock source still uses the real call path unchanged

- **GIVEN** a source WITHOUT `configuration.mock`
- **WHEN** `ExternalIntegrationRouter::call()` runs
- **THEN** the OpenConnector `CallService` is invoked and the decoded upstream
  body is returned, with the same upstream-status assertion and degraded-cause
  classification as before mock mode existed
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Integration\ExternalIntegrationRouterTest::testNonMockSourceStillUsesTheRealCallPath


### Requirement: A leaf's client half MUST be loaded on consuming pages

A cross-app leaf (ADR-066) ships in two halves: a server-side `LeafDescriptor`
and the Vue components that render it. The components live in the PROVIDING
app's bundle, and Nextcloud serves only the current app's scripts, so the system
MUST enqueue a providing app's leaf bundle on the pages of apps that consume
OpenRegister. Without it the descriptor reaches OCS discovery, satisfies the
parity gate on both halves, and renders nothing.

The bundle enqueued MUST be a dedicated `<app>-leaves` entry, never the app's
main bundle: a main bundle carries a whole SPA and putting one on another app's
page trades a feature for a performance regression.

Loading MUST be skipped, silently and without enqueuing anything, when the
providing app is disabled, ships no built `js/<app>-leaves.js`, or is the app
whose page is rendering. It MUST be skipped for apps that ship no OpenRegister
register descriptor of their own, which have no objects for a leaf to attach to.

#### Scenario: The Nextcloud dashboard widget loads the leaf bundles its grid draws
- GIVEN planninq declares a `render-surface` leaf and ships `js/planninq-leaves.js`
- AND the user placed OpenRegister's integrations widget on the Nextcloud dashboard
- WHEN the dashboard loads that widget
- THEN `planninq-leaves` MUST be enqueued by the widget, although the dashboard app ships no register descriptor
- AND a disabled providing app, one without a built bundle, and built-in leaves MUST NOT be enqueued

#### Scenario: A sibling app's leaf bundle is loaded on a consuming page
- GIVEN planninq declares a `render-surface` leaf and ships `js/planninq-leaves.js`
- AND pipelinq ships a register descriptor of its own
- WHEN a pipelinq page is rendered for a logged-in user
- THEN `planninq-leaves` MUST be enqueued
- @e2e exclude no browser surface; asserted by phpunit:Listener\LeafScriptListenerTest::testLoadsAProvidingAppsBundleOnAConsumingPage (planninq is a leaf app for a pipelinq page) and ::testHandleQueuesEachProvidingAppsLeafEntryOnAConsumingPage (rendering a pipelinq page queues `planninq/js/planninq-leaves`)

#### Scenario: A providing app with no built bundle is skipped
- GIVEN planninq declares a leaf but ships no `js/planninq-leaves.js`
- WHEN a pipelinq page is rendered
- THEN nothing MUST be enqueued for planninq
- AND the page MUST render normally
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Listener\LeafScriptListenerTest::testSkipsAProvidingAppWithNoBuiltLeafBundle

#### Scenario: An app's own leaf is not loaded twice
- GIVEN planninq declares a leaf and ships its bundle
- WHEN a planninq page is rendered
- THEN nothing MUST be enqueued, because planninq's own bundle already registered it
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Listener\LeafScriptListenerTest::testNeverLoadsAnAppsOwnLeafOnItsOwnPage

#### Scenario: Apps without a register descriptor are left alone
- GIVEN the Files app ships no OpenRegister register descriptor
- WHEN a Files page is rendered
- THEN no leaf bundle MUST be enqueued
- @e2e exclude no browser surface; asserted by phpunit:Listener\LeafScriptListenerTest::testSkipsAppsThatShipNoRegisterDescriptor (an app without a register descriptor gets no leaf apps)
