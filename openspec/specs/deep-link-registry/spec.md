---
status: done
reviewed_date: 2026-02-28
---

# Deep Link Registry

## Purpose


The Deep Link Registry enables consuming Nextcloud apps (Procest, Pipelinq, OpenCatalogi, etc.) to claim ownership of specific OpenRegister (register, schema) combinations by registering URL templates at boot time. When Nextcloud's unified search returns objects belonging to a claimed combination, results link directly to the consuming app's detail view instead of OpenRegister's generic object view. This decouples object storage (OpenRegister) from object presentation (consuming apps), allowing each app to own its user experience while sharing a common data layer.

The registry is event-driven and in-memory only: OpenRegister dispatches a `DeepLinkRegistrationEvent` during `Application::boot()`, consuming apps listen and call `register()`, and the resulting mappings are used by `ObjectsProvider` (the unified search provider) to resolve URLs and icons for the current request cycle.

## Requirements

### Requirement: Apps SHALL register deep link patterns via boot-time events

Consuming Nextcloud apps SHALL be able to register URL patterns for OpenRegister schema/register combinations via the `DeepLinkRegistryService`. A registration maps a (register, schema) pair to a URL template and optional icon, so that OpenRegister can generate URLs pointing to the consuming app's detail view instead of its own. Registration is event-driven: OpenRegister dispatches a `DeepLinkRegistrationEvent` during its `Application::boot()` phase. Consuming apps listen for this event and call `register()` on the provided `DeepLinkRegistryService` (or use the convenience `register()` method on the event itself). The event MUST expose the wrapped registry service via `getRegistry()` so listeners can interact with the registry directly.

Two registration mechanisms are both valid, and a consuming app MAY use either:

1. **Bespoke per-app listener** (the original pattern): the app ships its own `IEventListener` implementation (e.g. `lib/Listener/DeepLinkRegistrationListener.php`) that hardcodes its `register()` calls in PHP and is registered on `DeepLinkRegistrationEvent` in the app's own `Application::register()`.
2. **AppHost `GenericDeepLinkRegistrationListener`** (manifest-driven; engine-owned, `lib/AppHost/Listener/GenericDeepLinkRegistrationListener.php`): the app instead declares its deep links declaratively in its `src/manifest.json`, under a `deepLinks` array of `{registerSlug, schemaSlug, urlTemplate, icon?, displayName?}` entries, and registers the generic listener (constructed with its own `$appId`) on the same event. The generic listener reads the manifest via `IAppManager::getAppPath()`, parses `src/manifest.json`, and calls `$event->register()` once per declared entry -- a missing manifest, an unreadable file, invalid JSON, or a missing/empty `deepLinks` block all degrade to "no deep links registered" rather than a boot failure. Pipelinq and Procest have migrated to this manifest-driven path.

Both mechanisms end up calling the identical `DeepLinkRegistrationEvent::register()` (or `DeepLinkRegistryService::register()`) contract described below -- the generic listener is a thin, declarative front-end over the same registration call a bespoke listener makes by hand. A future app MAY still hand-roll a bespoke listener when its registration logic needs more than the manifest's static shape (e.g. computed URL templates).

**Key classes:**
- `OCA\OpenRegister\Service\DeepLinkRegistryService` -- In-memory registry with `register()`, `resolve()`, `resolveUrl()`, `resolveIcon()`, `hasRegistrations()`, `reset()` methods
- `OCA\OpenRegister\Event\DeepLinkRegistrationEvent` -- Event dispatched during boot; wraps the registry service
- `OCA\OpenRegister\Dto\DeepLinkRegistration` -- Value object storing a single registration (appId, registerSlug, schemaSlug, urlTemplate, icon)
- `OCA\OpenRegister\AppHost\Listener\GenericDeepLinkRegistrationListener` -- Engine-owned, manifest-driven alternative to a bespoke per-app listener; reads `src/manifest.json`'s `deepLinks` block and registers each entry

#### Scenario: Pipelinq registers deep link patterns for CRM schemas
@e2e exclude a boot-time listener in Pipelinq (DeepLinkRegistrationEvent) with no screen of its own; the hermetic CI instance runs OpenRegister alone
- **GIVEN** Pipelinq is installed alongside OpenRegister
- **WHEN** OpenRegister dispatches `DeepLinkRegistrationEvent` during `Application::boot()`
- **THEN** Pipelinq's `DeepLinkRegistrationListener` registers four patterns: `client`, `lead`, `request`, `contact` in the `pipelinq` register
- **AND** each registration uses the URL template format `/apps/pipelinq/#/clients/{uuid}` (hash-based Vue Router routes)

#### Scenario: Procest registers deep link patterns for case management schemas
@e2e exclude a boot-time listener in Procest (DeepLinkRegistrationEvent) with no screen of its own; the hermetic CI instance runs OpenRegister alone
- **GIVEN** Procest is installed alongside OpenRegister
- **WHEN** OpenRegister dispatches `DeepLinkRegistrationEvent` during `Application::boot()`
- **THEN** Procest's `DeepLinkRegistrationListener` registers two patterns: `case` and `task` in the `case-management` register
- **AND** each registration uses the URL template format `/apps/procest/#/cases/{uuid}` and `/apps/procest/#/tasks/{uuid}`

#### Scenario: Multiple apps register for different schemas in the same register
@e2e exclude a registry rule (per-schema resolution across two claiming apps) with no screen of its own; needs leaf apps absent from the CI instance
- **GIVEN** both Procest and a hypothetical audit app are installed
- **WHEN** Procest registers for `case-management::case` and the audit app registers for `case-management::audit-log`
- **THEN** both registrations coexist and the correct app is resolved per schema

#### Scenario: Duplicate registration for same (register, schema) pair is silently ignored
@e2e exclude a registry rule (first-come-first-served duplicate, debug log) with no screen of its own; asserted by PHPUnit
- **GIVEN** Procest has already registered a deep link for `case-management::case`
- **WHEN** a second app attempts to register for the same `case-management::case` pair
- **THEN** the duplicate registration is silently ignored (first-come-first-served)
- **AND** a debug log message is emitted: `[DeepLinkRegistry] Ignoring duplicate registration for {key} from {appId} (already claimed by {existing})`

#### Scenario: App that is disabled stops registering deep links
@e2e exclude a boot-time listener of a disabled leaf app (Procest) with no screen of its own; needs a leaf app absent from the CI instance
- **GIVEN** Procest was previously registered for `case-management::case`
- **WHEN** Procest is disabled by the admin
- **THEN** on the next request, Procest's boot listener does not fire
- **AND** the `case-management::case` pair has no registration, so search results fall back to OpenRegister's default URL

#### Scenario: Listener obtains the registry service from the event
@e2e exclude a PHP event contract (DeepLinkRegistrationEvent::getRegistry() returns the live service) with no screen of its own; asserted by PHPUnit
- **GIVEN** a consuming app's `DeepLinkRegistrationListener` receives a `DeepLinkRegistrationEvent`
- **WHEN** the listener calls `getRegistry()` on the event
- **THEN** it MUST receive the live `DeepLinkRegistryService` instance
- **AND** calling `register()` on that service MUST be equivalent to calling the event's convenience `register()` method

#### Scenario: App registers deep links declaratively via its manifest
@e2e exclude a boot-time listener (GenericDeepLinkRegistrationListener reading src/manifest.json) with no screen of its own; asserted by PHPUnit
- **GIVEN** an app registers `OCA\OpenRegister\AppHost\Listener\GenericDeepLinkRegistrationListener` (constructed with its own `$appId`) on `DeepLinkRegistrationEvent`, and its `src/manifest.json` declares `"deepLinks": [{"registerSlug": "pipelinq", "schemaSlug": "lead", "urlTemplate": "/apps/pipelinq/#/leads/{uuid}"}]`
- **WHEN** OpenRegister dispatches `DeepLinkRegistrationEvent` during `Application::boot()`
- **THEN** the generic listener reads the manifest and calls `$event->register(appId: 'pipelinq', registerSlug: 'pipelinq', schemaSlug: 'lead', urlTemplate: '/apps/pipelinq/#/leads/{uuid}', icon: '', displayName: null)`
- **AND** the resulting registration is indistinguishable from one made by a bespoke, hand-written listener

#### Scenario: Missing or invalid manifest degrades to no registrations, not a boot failure
@e2e exclude a boot-time listener degrading on a missing or invalid manifest with no screen of its own; asserted by PHPUnit
- **GIVEN** an app registers `GenericDeepLinkRegistrationListener` but its `src/manifest.json` is missing, unreadable, contains invalid JSON, or has no `deepLinks` block
- **WHEN** `DeepLinkRegistrationEvent` is dispatched
- **THEN** the listener registers zero deep links for that app
- **AND** no exception propagates out of the event dispatch

### Requirement: Deep link registry SHALL resolve URLs for unified search results

The `ObjectsProvider` search provider SHALL use the deep link registry to generate URLs for `SearchResultEntry` objects. When a registered deep link exists for an object's (register, schema) combination, the search result URL MUST point to the consuming app's route. When no registration exists, it MUST fall back to OpenRegister's `openregister.ui.objectDetail` route via `IURLGenerator::linkToRoute()`.

#### Scenario: Search result with registered deep link
@e2e exclude a search URL rule for a Procest-claimed pair; needs a leaf app absent from the CI instance, asserted by PHPUnit
- **GIVEN** Procest has registered a deep link for `case-management::case` with template `/apps/procest/#/cases/{uuid}`
- **WHEN** a user searches in Nextcloud's unified search and a result matches an object with UUID `abc-123` in schema `case` of register `case-management`
- **THEN** the `SearchResultEntry` URL is `/apps/procest/#/cases/abc-123`

#### Scenario: Search result without registered deep link
- **GIVEN** no consuming app has registered a deep link for schema `audit-log` in register `case-management`
- **WHEN** a user searches and a result matches an object in `case-management::audit-log`
- **THEN** the `SearchResultEntry` URL falls back to `IURLGenerator::linkToRoute('openregister.ui.objectDetail', ['register' => $registerId, 'schema' => $schemaId, 'id' => $uuid])`
- @e2e exclude {a unified search result URL with no screen of its own; asserted by phpunit:Service\Search\ObjectSearchResultFormatterTest::testWithoutARegisteredDeepLinkTheHitLinksToTheObjectPage (with no registration the hit's resourceUrl comes from linkToRoute openregister.ui.objectDetail with register, schema and uuid)}

#### Scenario: Search result icon reflects the owning app
@e2e exclude a search result icon (icon-{appId}) for a Pipelinq-claimed pair; needs a leaf app absent from the CI instance, asserted by PHPUnit
- **GIVEN** Pipelinq has registered a deep link for `pipelinq::client` without specifying a custom icon
- **WHEN** a search result matches a client object
- **THEN** the `SearchResultEntry` icon is `icon-pipelinq` (derived from `icon-{appId}`)
- **AND** if Pipelinq had specified a custom icon during registration, that custom icon is used instead

#### Scenario: Mixed search results from multiple apps
@e2e exclude a search URL rule across Procest and Pipelinq claims; needs leaf apps absent from the CI instance, asserted by PHPUnit
- **GIVEN** Procest owns `case-management::case` and Pipelinq owns `pipelinq::client`
- **WHEN** a unified search returns results from both schemas
- **THEN** case results link to Procest, client results link to Pipelinq, and any unregistered schema results link to OpenRegister

### Requirement: Registration SHALL use slugs not database IDs

Deep link registrations SHALL use register and schema **slugs** (string identifiers) rather than internal database IDs. This ensures registrations are portable across environments (development, staging, production) and do not break when IDs change due to data migration or reimport. At resolution time, `DeepLinkRegistryService` lazily builds ID-to-slug reverse maps from the database via `RegisterMapper` and `SchemaMapper`.

#### Scenario: Registration by slug with lazy ID resolution
@e2e exclude a PHP service call (DeepLinkRegistryService::resolveUrl() slug-to-ID mapping) with no screen of its own; asserted by PHPUnit
- **GIVEN** Procest registers a deep link with `registerSlug: "case-management"` and `schemaSlug: "case"`
- **WHEN** `ObjectsProvider` calls `resolveUrl(registerId: 42, schemaId: 17, objectData: [...])`
- **THEN** the registry loads all registers and schemas from the database (once per request), builds an `ID -> slug` map, resolves `42 -> "case-management"` and `17 -> "case"`, constructs the key `"case-management::case"`, and returns the matching registration

#### Scenario: Slug not found at resolution time
@e2e exclude a PHP service call (DeepLinkRegistryService::resolve() with a stale slug) with no screen of its own; asserted by PHPUnit
- **GIVEN** a deep link is registered for slug `old-register` that no longer exists in the database
- **WHEN** `resolve()` is called with an ID that maps to a different slug
- **THEN** no registration is found and the search result falls back to OpenRegister's default URL

#### Scenario: ID maps are cached within a single request
@e2e exclude a performance property (ensureIdMaps() queries once per request) not observable in a page; asserted by PHPUnit
- **GIVEN** 50 search results need deep link resolution
- **WHEN** `resolveUrl()` is called 50 times in the same request
- **THEN** `ensureIdMaps()` loads registers and schemas from the database only once (static cache)
- **AND** subsequent calls use the cached maps without additional database queries

### Requirement: URL templates SHALL support placeholder-based URL generation

Each deep link registration SHALL include a `urlTemplate` string with `{placeholder}` tokens. The `DeepLinkRegistration::resolveUrl()` method replaces placeholders with values from the object data array using `strtr()`. This approach supports hash-based Vue Router routes natively without requiring `IURLGenerator`.

Supported built-in placeholders: `{uuid}`, `{id}`, `{register}`, `{schema}`. Additionally, any top-level key from the object data array (from `@self` metadata) can be used as a placeholder. Only scalar values are substituted.

#### Scenario: UUID-based URL template
@e2e exclude a PHP service call (DeepLinkRegistration::resolveUrl() with {uuid}) with no screen of its own; asserted by PHPUnit
- **GIVEN** a deep link registration specifies `urlTemplate: "/apps/procest/#/cases/{uuid}"`
- **WHEN** `resolveUrl()` is called with `objectData: ['uuid' => 'abc-123', 'register' => 42, 'schema' => 17]`
- **THEN** the resolved URL is `/apps/procest/#/cases/abc-123`

#### Scenario: URL template with multiple placeholders
@e2e exclude a PHP service call (DeepLinkRegistration::resolveUrl() with {register}, {schema}, {uuid}) with no screen of its own; asserted by PHPUnit
- **GIVEN** a registration uses `urlTemplate: "/apps/myapp/#/registers/{register}/schemas/{schema}/objects/{uuid}"`
- **WHEN** `resolveUrl()` is called with object data containing `uuid`, `register`, and `schema`
- **THEN** all three placeholders are replaced with the corresponding values

#### Scenario: Custom object property as placeholder
@e2e exclude a PHP service call (DeepLinkRegistration::resolveUrl() with a custom {title} property) with no screen of its own; asserted by PHPUnit
- **GIVEN** a registration uses `urlTemplate: "/apps/myapp/#/{title}/detail"`
- **WHEN** `resolveUrl()` is called with `objectData: ['uuid' => 'x', 'title' => 'my-case']`
- **THEN** the resolved URL is `/apps/myapp/#/my-case/detail`

#### Scenario: Non-scalar values are not substituted
@e2e exclude a PHP service rule (non-scalar values left unsubstituted by resolveUrl()) with no screen of its own; asserted by PHPUnit
- **GIVEN** a registration uses `urlTemplate: "/apps/myapp/#/{metadata}/view"`
- **WHEN** `objectData` contains `'metadata' => ['key' => 'value']` (an array, not scalar)
- **THEN** `{metadata}` is NOT replaced and remains as a literal string in the URL

### Requirement: Registry SHALL be in-memory only without database persistence

The deep link registry SHALL store all registrations in memory using PHP `static` arrays without requiring database migrations or tables. Registrations are populated fresh on every HTTP request via each app's boot cycle. A `reset()` method exists for testing purposes.

#### Scenario: No database tables needed
@e2e exclude a pure data rule (no migration or table for the registry) with no screen of its own
- **GIVEN** OpenRegister is installed or upgraded
- **THEN** the deep link registry requires no database migrations or tables

#### Scenario: Registrations reset per request
@e2e exclude a per-request lifecycle property (static registry starts empty each request) not observable in a page; asserted by PHPUnit
- **GIVEN** a previous request populated the registry with Procest and Pipelinq registrations
- **WHEN** a new HTTP request arrives
- **THEN** the registry starts empty and is repopulated when OpenRegister dispatches `DeepLinkRegistrationEvent` during its `boot()` phase

#### Scenario: Static state persists within a single request
@e2e exclude a per-request lifecycle property (static registry state shared within one request) not observable in a page; asserted by PHPUnit
- **GIVEN** OpenRegister's boot phase populates the registry
- **WHEN** the search provider queries the registry later in the same request
- **THEN** all registrations from the boot phase are available (PHP `static` array scope)

### Requirement: Registry MUST maintain backward compatibility

The deep link registry MUST be fully backward compatible. OpenRegister's existing search behavior SHALL remain unchanged when no consuming apps register deep links. The feature has zero impact on installations without consuming apps.

#### Scenario: No apps register deep links
- **GIVEN** no consuming app has registered any deep link patterns
- **WHEN** a user performs a unified search
- **THEN** all search results continue to link to `openregister.ui.objectDetail` with the object UUID, exactly as before
- @e2e exclude {a search-provider contract with no screen of its own; asserted by phpunit:Service\Search\ObjectSearchResultFormatterTest::testWithoutARegisteredDeepLinkTheHitLinksToTheObjectPage (an unclaimed hit links to openregister.ui.objectDetail with the object's register, schema and uuid) and Service\DeepLinkRegistryServiceTest::testResolveUrlReturnsNullWhenNoRegistration}

#### Scenario: OpenRegister installed standalone
@e2e exclude a boot-time property (hasRegistrations() false with no listeners) with no screen of its own; asserted by PHPUnit
- **GIVEN** OpenRegister is installed without Procest, Pipelinq, OpenCatalogi, or any other consuming app
- **WHEN** `DeepLinkRegistrationEvent` is dispatched during boot
- **THEN** no listeners respond, `hasRegistrations()` returns false, and the search provider skips registry resolution entirely

#### Scenario: Partial registration
@e2e exclude a search URL rule for a partially Procest-claimed register; needs a leaf app absent from the CI instance, asserted by PHPUnit
- **GIVEN** Procest registers deep links for `case` and `task` schemas but the register also contains `document` and `note` schemas
- **WHEN** search results include objects from all four schemas
- **THEN** case and task results link to Procest, while document and note results fall back to OpenRegister's default URL

### Requirement: Canonical object URLs SHALL follow a predictable format

OpenRegister's default deep link format for objects SHALL follow the pattern `/index.php/apps/openregister/objects` with query parameters or route parameters identifying the register, schema, and object UUID. This canonical URL is the fallback when no consuming app has claimed the (register, schema) pair.

#### Scenario: Default object URL via IURLGenerator
@e2e exclude a PHP service call (IURLGenerator::linkToRoute('openregister.ui.objectDetail') fallback) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with UUID `abc-123` in register ID `42` and schema ID `17`
- **WHEN** no deep link registration exists for this combination
- **THEN** the canonical URL is generated via `IURLGenerator::linkToRoute('openregister.ui.objectDetail', ['register' => 42, 'schema' => 17, 'id' => 'abc-123'])`

#### Scenario: History-mode SPA routes for OpenRegister's own UI
- **GIVEN** OpenRegister uses Vue Router in history mode with base path `/index.php/apps/openregister/`
- **WHEN** a user navigates to `/index.php/apps/openregister/registers/5`
- **THEN** the backend `UiController::registersDetails()` serves the SPA template and Vue Router handles client-side routing

#### Scenario: Backend page routes mirror frontend SPA routes
- **GIVEN** OpenRegister defines page routes in `appinfo/routes.php` (e.g., `ui#registers`, `ui#registersDetails`, `ui#schemas`, `ui#objects`)
- **WHEN** a user directly navigates to any of these URLs (bookmark, shared link, browser refresh)
- **THEN** the backend serves the SPA template via `UiController::makeSpaResponse()` and Vue Router picks up the path for client-side rendering
- @e2e exclude covered by tests/Unit/Architecture/SpaPageRoutesMirrorTest.php::testEveryUiRouteResolvesToAPageMethod (phpunit)

### Requirement: Cross-app deep linking SHALL work with hash-based and history-mode routing

The deep link registry SHALL support both hash-based routing (e.g., `/apps/procest/#/cases/{uuid}`) used by consuming apps and history-mode routing (e.g., `/apps/openregister/registers/{id}`) used by OpenRegister itself. URL templates are plain strings processed by `strtr()`, so they are routing-mode agnostic.

#### Scenario: Hash-based route from Pipelinq
@e2e exclude a search URL rule for a Pipelinq hash route; needs a leaf app absent from the CI instance, asserted by PHPUnit
- **GIVEN** Pipelinq registers `urlTemplate: "/apps/pipelinq/#/clients/{uuid}"`
- **WHEN** the unified search resolves a client object
- **THEN** the URL `/apps/pipelinq/#/clients/abc-123` is generated
- **AND** clicking this URL in the Nextcloud search results navigates to Pipelinq's Vue Router client detail view

#### Scenario: History-mode route from a hypothetical app
- **GIVEN** an app registers `urlTemplate: "/apps/myapp/objects/{uuid}"`
- **WHEN** the unified search resolves an object
- **THEN** the URL `/apps/myapp/objects/abc-123` is generated
- **AND** this requires the consuming app to have a matching backend page route in its `routes.php`
- @e2e exclude {a resolver contract with no screen of its own; asserted by phpunit:Service\DeepLinkRegistryServiceTest::testResolveUrlFillsAHistoryModeRoute (/apps/myapp/objects/{uuid} resolves to /apps/myapp/objects/abc-123)}

#### Scenario: Absolute URL template with external system
@e2e exclude a search URL rule for an absolute external template; needs a leaf app absent from the CI instance, asserted by PHPUnit
- **GIVEN** an app registers `urlTemplate: "https://external-system.example.com/objects/{uuid}"`
- **WHEN** the unified search resolves an object
- **THEN** the URL `https://external-system.example.com/objects/abc-123` is generated
- **AND** the Nextcloud search UI opens this as an external link

### Requirement: Notification deep links SHALL use the deep link registry

OpenRegister's `Notifier` class generates notification links pointing to object detail views. Notifications SHALL consult the deep link registry to generate links to the owning app's view when a registration exists. Currently, notification links use `IURLGenerator::linkToRouteAbsolute()` with a hash fragment for configurations (e.g., `openregister.dashboard.page` + `#/configurations/{id}`). This pattern SHOULD be extended to object notifications.

#### Scenario: Notification links to registered consuming app
@e2e exclude no screen exists yet for Notifier links to a consuming app (not implemented, and needs Procest absent from the CI instance)
- **GIVEN** a notification is generated for an object in `case-management::case` (owned by Procest)
- **WHEN** the `Notifier` resolves the notification link
- **THEN** the link SHOULD point to `/apps/procest/#/cases/{uuid}` instead of OpenRegister's generic view

#### Scenario: Notification links without registered deep link
- **GIVEN** a notification is generated for an object with no deep link registration
- **WHEN** the `Notifier` resolves the notification link
- **THEN** the link falls back to OpenRegister's object view `/apps/openregister/objects/{register}/{schema}/{uuid}` (a path, no hash fragment: the origin app's `#/registers/...` hash was never a route there)
- @e2e exclude behaviour with no screen of its own, asserted by the unit test of the fallback link; asserted by phpunit:Service\Notification\DispatcherObjectDetailFallbackTest::testAnUnclaimedSchemaOpensTheObjectInOpenRegister

#### Scenario: Configuration update notification uses existing pattern
- **GIVEN** a configuration update notification is created
- **WHEN** the `Notifier::prepareConfigurationUpdate()` generates the link
- **THEN** the link uses `linkToRouteAbsolute('openregister.dashboard.page') . '#/configurations/' . $configurationId`
- **AND** this existing pattern demonstrates the hash-fragment approach used for deep linking

### Requirement: API responses SHALL include self-referencing links

Object API responses SHALL include `_self` metadata that provides enough information for clients to construct deep links. The `ObjectEntity::jsonSerialize()` method already returns `@self` metadata containing `id` (UUID), `register`, `schema`, `name`, `slug`, and other fields. API consumers can use this metadata to construct deep links.

#### Scenario: Object API response includes @self metadata
@e2e exclude an HTTP contract (@self metadata on GET /api/objects/{register}/{schema}/{id}) with no screen of its own; asserted by PHPUnit
- **GIVEN** an API client fetches an object via `GET /api/objects/{register}/{schema}/{id}`
- **WHEN** the response is serialized via `ObjectEntity::jsonSerialize()`
- **THEN** the response includes `@self` with fields: `id`, `slug`, `name`, `register`, `schema`, `organisation`, `created`, `updated`, and `uri`

#### Scenario: OAS schema documents the _self structure
@e2e exclude an HTTP contract (_self $ref in the OasService-generated OpenAPI document) with no screen of its own; the API check is Newman's job
- **GIVEN** the OpenAPI specification is generated via `OasService`
- **WHEN** a client reads the schema definition
- **THEN** `_self` is documented as a `$ref` to `#/components/schemas/_self` with `readOnly: true`

#### Scenario: Client constructs a deep link from API response
- **GIVEN** a client receives an object with `@self: { id: "abc-123", register: 42, schema: 17 }`
- **WHEN** the client wants to link to this object in the UI
- **THEN** the client can construct `/index.php/apps/openregister/objects?register=42&schema=17&id=abc-123` or use a registered consuming app's URL pattern

### Requirement: Deep link registry SHALL be discoverable via ICapability

The deep link registry SHALL expose registered deep link patterns via Nextcloud's `ICapability` interface. This allows frontend applications to discover which schemas have registered deep links and generate correct URLs client-side without additional API calls. The capabilities response includes a map of `{registerSlug}::{schemaSlug}` to URL template patterns.

#### Scenario: Frontend discovers deep link patterns via capabilities
@e2e exclude an HTTP contract (openregister.deepLinks in /ocs/v2.php/cloud/capabilities) with no screen of its own; needs leaf apps absent from the CI instance
- **GIVEN** Procest and Pipelinq have registered deep link patterns
- **WHEN** a frontend app fetches capabilities from `/ocs/v2.php/cloud/capabilities`
- **THEN** the response includes `openregister.deepLinks` with entries like `{"case-management::case": {"appId": "procest", "urlTemplate": "/apps/procest/#/cases/{uuid}", "icon": "icon-procest"}}`

#### Scenario: No deep links registered in capabilities
@e2e exclude an HTTP contract (empty openregister.deepLinks in /ocs/v2.php/cloud/capabilities) with no screen of its own; asserted by PHPUnit
- **GIVEN** no consuming apps have registered deep links
- **WHEN** capabilities are fetched
- **THEN** `openregister.deepLinks` is an empty object `{}`

#### Scenario: Frontend generates deep links without API round-trip
@e2e exclude no screen exists yet for client-side deep link generation from capabilities (src/ never reads them)
- **GIVEN** the frontend has fetched capabilities containing deep link patterns
- **WHEN** the frontend needs to link to an object with known register slug, schema slug, and UUID
- **THEN** the frontend performs client-side `strtr()`-equivalent placeholder replacement on the URL template

### Requirement: Deep link resolution SHALL handle circular DI gracefully

The `DeepLinkRegistryService` SHALL use `ContainerInterface` for lazy resolution of `RegisterMapper` and `SchemaMapper` instead of direct constructor injection. This avoids circular dependency issues during the Nextcloud DI container bootstrap phase, where `RegisterMapper` depends on `MagicMapper` which may transitively depend on services being constructed.

#### Scenario: Lazy mapper resolution avoids circular DI
@e2e exclude a DI property (RegisterMapper and SchemaMapper resolved lazily via ContainerInterface) with no screen of its own; asserted by PHPUnit
- **GIVEN** `DeepLinkRegistryService` is constructed during `Application::boot()`
- **WHEN** `RegisterMapper` and `SchemaMapper` are needed for ID-to-slug resolution
- **THEN** they are resolved lazily from the container only when `ensureIdMaps()` is first called (during search result generation), not during construction

#### Scenario: Mapper resolution failure is gracefully handled
@e2e exclude a PHP service call (ensureIdMaps() logging and degrading on a mapper failure) with no screen of its own; asserted by PHPUnit
- **GIVEN** `RegisterMapper` fails to load (e.g., database connection issue)
- **WHEN** `ensureIdMaps()` catches the exception
- **THEN** a warning is logged: `[DeepLinkRegistry] Failed to load registers for slug resolution: {error}`
- **AND** the registry returns null for all resolve calls (graceful degradation to OpenRegister's default URLs)

#### Scenario: Deep link registration is deferred in Application::boot()
@e2e exclude a boot-time property (deferred DeepLinkRegistrationEvent dispatch in Application::boot()) with no screen of its own
- **GIVEN** OpenRegister's `Application::boot()` dispatches `DeepLinkRegistrationEvent`
- **WHEN** the event is dispatched
- **THEN** the registration is deferred to avoid circular DI resolution (comment in `Application.php` line 764: "Deep link registration is deferred to avoid circular DI resolution")

### Requirement: Deep link context SHALL support pre-selected views via query parameters

URL templates SHALL support query parameters and hash fragments that encode UI context such as pre-selected tabs, active filters, or scroll positions. Since URL templates use plain `strtr()` replacement, any valid URL syntax including query strings and fragments is supported.

#### Scenario: Deep link with pre-selected tab
- **GIVEN** a consuming app registers `urlTemplate: "/apps/myapp/#/cases/{uuid}?tab=documents"`
- **WHEN** the search resolves an object
- **THEN** the URL `/apps/myapp/#/cases/abc-123?tab=documents` is generated
- **AND** the consuming app's Vue Router reads the query parameter to pre-select the documents tab
- @e2e exclude {a resolver contract with no screen of its own; asserted by phpunit:Service\DeepLinkRegistryServiceTest::testResolveUrlKeepsTheQueryThatPreSelectsATab (the template's ?tab=documents survives: /apps/myapp/#/cases/abc-123?tab=documents)}

#### Scenario: Deep link with filter context
@e2e exclude a PHP service call (DeepLinkRegistration::resolveUrl() with {uuid} and {status} in a query string) with no screen of its own; asserted by PHPUnit
- **GIVEN** a consuming app registers `urlTemplate: "/apps/myapp/#/cases/{uuid}?status={status}"`
- **WHEN** `resolveUrl()` is called with `objectData: ['uuid' => 'abc-123', 'status' => 'open']`
- **THEN** both `{uuid}` and `{status}` are replaced, producing `/apps/myapp/#/cases/abc-123?status=open`

#### Scenario: Deep link with hash sub-fragment
@e2e exclude a search URL rule for a consuming app's hash sub-fragment; needs a leaf app absent from the CI instance, asserted by PHPUnit
- **GIVEN** a consuming app registers `urlTemplate: "/apps/myapp/#/cases/{uuid}/timeline"`
- **WHEN** the search resolves an object
- **THEN** the URL points directly to the timeline section of the case detail view

### Requirement: Link preview metadata SHALL be available for shared deep links

When deep links to OpenRegister objects are shared (via chat, email, or social media), the server SHALL return OpenGraph metadata (`og:title`, `og:description`, `og:url`) so that link previews render meaningful information. This requires the backend page routes to inject metadata into the HTML template response.

#### Scenario: Shared object link generates preview
@e2e exclude no screen exists yet for OpenGraph link-preview metadata (not implemented, and a crawler-facing HTML head is not a rendered page)
- **GIVEN** a user shares a link `/index.php/apps/openregister/objects?id=abc-123`
- **WHEN** a chat application or social media platform fetches the URL for a link preview
- **THEN** the HTML response SHOULD include `<meta property="og:title" content="Case: Omgevingsvergunning Kerkstraat">` and `<meta property="og:description" content="Case object in register case-management">`

#### Scenario: Deep link to consuming app generates preview from that app
@e2e exclude an external system's responsibility (Procest's own OpenGraph metadata) with no screen in OpenRegister
- **GIVEN** a user shares a link `/apps/procest/#/cases/abc-123`
- **WHEN** a platform fetches the URL for a link preview
- **THEN** the consuming app (Procest) is responsible for providing OpenGraph metadata in its own template response

#### Scenario: API endpoint returns link preview data
@e2e exclude an HTTP contract (@self name, register, schema, updated on GET /api/objects/{register}/{schema}/{id}) with no screen of its own; the API check is Newman's job
- **GIVEN** a client wants to generate a rich link preview without parsing HTML
- **WHEN** the client fetches `GET /api/objects/{register}/{schema}/{id}`
- **THEN** the `@self` metadata in the response provides `name`, `register`, `schema`, and `updated` fields sufficient for constructing a preview

### Requirement: Deep link registrations SHALL carry an optional display name

`DeepLinkRegistration` SHALL accept an optional `displayName` (string,
default null) alongside appId, registerSlug, schemaSlug, urlTemplate,
and icon. `DeepLinkRegistryService::register()` and the
`DeepLinkRegistrationEvent::register()` convenience SHALL accept the
same optional trailing parameter. `DeepLinkRegistration::label()` SHALL
return the registration's `displayName`, falling back to its `appId`
when no display name was provided; `resolve()` SHALL return `null` for
unclaimed (register, schema) pairs, so a caller reading
`resolve()?->label()` gets `null` for them.

#### Scenario: Registration with a display name
@e2e exclude a PHP service call (resolve()->label() returning the registered displayName) with no screen of its own; asserted by PHPUnit
- GIVEN pipelinq registers `pipelinq::client` with `displayName: 'Pipelinq'`
- WHEN `resolve()?->label()` is read for that register/schema pair
- THEN it returns `'Pipelinq'`

#### Scenario: Registration without a display name falls back to the app id
- GIVEN procest registers `case-management::case` without a display name
- WHEN `resolve()?->label()` is read for that pair
- THEN it returns `'procest'`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\DeepLinkRegistryServiceTest::testResolveDisplayNameFallsBackToAppId

#### Scenario: Unclaimed pair resolves to null
@e2e exclude a PHP service call (resolve() returning null for an unclaimed pair) with no screen of its own; asserted by PHPUnit
- GIVEN no registration exists for `case-management::audit-log`
- WHEN `resolve()?->label()` is read for that pair
- THEN it returns `null`

#### Scenario: Existing listeners remain source-compatible
@e2e exclude a PHP source-compatibility property (pre-extension register() argument list on DeepLinkRegistrationEvent) with no screen of its own; asserted by PHPUnit
- GIVEN a consuming app's listener calls the event's `register()` with the pre-extension argument list
- WHEN OpenRegister dispatches `DeepLinkRegistrationEvent` during boot
- THEN the registration succeeds with `displayName = null` and no deprecation or error

### Requirement: The instance publishes a capability block, with one block per claiming app (REQ-PCA-001)

The system SHALL publish a capability block carrying the app version, the
API versions served with their status, the registered deep link patterns,
the limits an integrator needs, and which platform integrations are
enabled. Each app that claims a (register, schema) pair SHALL appear as
its own nested block carrying its id, display name and enabled
integrations.

#### Scenario: a client learns the limits before it tries
@e2e exclude an HTTP contract (API versions and upload limit in the platform capability block) with no screen of its own; the API check is Newman's job

- **GIVEN** an instance with an upload limit and two API versions
- **WHEN** a client reads the platform capabilities
- **THEN** both versions with their status and the upload limit are present

#### Scenario: a leaf app is discoverable by its own name

- **GIVEN** an app claiming a register and schema
- **WHEN** the capabilities are read
- **THEN** a block named for that app is present
- @e2e exclude {needs a leaf app that registers deep links; the hermetic CI instance runs OpenRegister alone, so PlatformCapabilityTest covers it}

### Requirement: The capability block names no register and no secret, and agrees with the API answer (REQ-PCA-002)

The capability block SHALL carry no register name, no schema name and no
secret value. The versions and limits it publishes SHALL be read from the
same source as the API capabilities endpoint, so the two answers cannot
differ.

#### Scenario: capabilities are not an enumeration of the data model
@e2e exclude a security property (no register or schema name in the unauthenticated capability block) with no screen of its own; the API check is Newman's job

- **GIVEN** an instance holding many registers
- **WHEN** the capability block is read
- **THEN** no register or schema name appears in it

#### Scenario: one source, one answer
@e2e exclude an HTTP contract (capability block and API capabilities endpoint report the same upload limit) with no screen of its own; the API check is Newman's job

- **GIVEN** an upload limit
- **WHEN** the capability block and the API capabilities endpoint are both read
- **THEN** they report the same value

### Requirement: A search hit's deep link can name the object's own properties

When the unified search formats a hit, the object data handed to the deep-link registry MUST include the object's own declared scalar properties, URL-encoded, so a template can name one (for example `/apps/dossiq/cases/{case}`). `@self` metadata and the resolved `uuid`, `register` and `schema` MUST win over an own property of the same name. Keys starting with `_` (attached by the pipeline, not declared by the schema), non-scalar values, booleans, and empty or blank strings MUST NOT be passed, so a property that holds nothing leaves its placeholder unfilled instead of being filled with nothing. When the resolved link still contains an unfilled `{placeholder}`, the hit MUST link to OpenRegister's own object page instead.

#### Scenario: A case-owned record opens its case
@e2e exclude a search URL rule (own property {case} from an app-registered template); needs a leaf app absent from the CI instance, asserted by PHPUnit
- **GIVEN** an app registered `/apps/dossiq/cases/{case}` for schema `caseDocument`
- **WHEN** a search hit is a `caseDocument` whose `case` is `c-1`
- **THEN** the hit's URL is `/apps/dossiq/cases/c-1`

#### Scenario: An own property cannot spoof the uuid
@e2e exclude a security property (an own uuid property cannot override @self.id in {uuid}) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with an own property `uuid: "spoofed"` and `@self.id: "u1"`
- **WHEN** the hit is formatted
- **THEN** `{uuid}` resolves to `u1`

#### Scenario: A value cannot walk out of the path
@e2e exclude a security property (URL-encoding {case} so ../settings cannot leave the path) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object whose `case` is `../settings`
- **WHEN** the hit is formatted
- **THEN** `{case}` resolves to `..%2Fsettings`

#### Scenario: An unfilled placeholder falls back
@e2e exclude a search URL rule (unfilled {case} falls back to openregister.ui.objectDetail); needs a leaf app absent from the CI instance, asserted by PHPUnit
- **GIVEN** the `{case}` template and an object with no `case`, or one whose `case` is `""` or blank
- **WHEN** the hit is formatted
- **THEN** the hit's URL is OpenRegister's `openregister.ui.objectDetail` route for the object

### Requirement: A file hit opens in the app that registered a file route

A deep link registration MAY carry a file route (`fileUrlTemplate`, also readable from an app manifest's `deepLinks` entry) with the placeholders `{fileId}`, `{objectUuid}`, `{register}` and `{schema}`, each URL-encoded. A unified-search file hit SHALL link to the file route of the registration that claims its owning object's register and schema. Without such a route, when a placeholder is left unfilled, or when the registry fails, the hit SHALL link to its owning object as before. The route SHALL NOT change which file hits a user sees.

#### Scenario: a document hit opens in filinq
@e2e exclude a search file-hit URL rule for filinq's fileUrlTemplate; needs a leaf app absent from the CI instance, asserted by PHPUnit

- **GIVEN** filinq registers `/apps/filinq/my-documents?file={fileId}` as the file route of its dossier schema
- **AND** a readable dossier holds a file whose text contains "waterschapsheffing"
- **WHEN** the user searches "waterschapsheffing" in Nextcloud's search bar
- **THEN** the file hit links to `/apps/filinq/my-documents?file=<that file's id>`

#### Scenario: no file route keeps the object link
@e2e exclude a search file-hit URL rule for a claiming app with no file route; needs a leaf app absent from the CI instance, asserted by PHPUnit

- **GIVEN** the owning object's schema is claimed by an app that registered no file route
- **WHEN** a file hit of that object is found
- **THEN** the hit links to the object, as it did before this change

## Current Implementation Status

- **Fully implemented:**
  - `DeepLinkRegistryService` (`lib/Service/DeepLinkRegistryService.php`) -- In-memory registry with `register()`, `resolve()`, `resolveUrl()`, `resolveIcon()`, `hasRegistrations()`, `reset()` methods
  - `DeepLinkRegistration` DTO (`lib/Dto/DeepLinkRegistration.php`) -- Value object with `resolveUrl(array $objectData)` using `strtr()` placeholder replacement
  - `DeepLinkRegistrationEvent` (`lib/Event/DeepLinkRegistrationEvent.php`) -- Event dispatched during `Application::boot()` with convenience `register()` method
  - `ObjectsProvider` (`lib/Search/ObjectsProvider.php`) -- Search provider integrated with deep link resolution for URL and icon generation (lines 340-357)
  - Registration dispatched in `Application::boot()` (`lib/AppInfo/Application.php`, line 764+)
  - `UiController` (`lib/Controller/UiController.php`) -- Backend page routes for history-mode SPA deep links
  - Slug-based registration with lazy ID-to-slug mapping via `RegisterMapper` and `SchemaMapper` (lazy via `ContainerInterface`)
  - In-memory only (static PHP arrays, no database tables), resets per request
  - Backward compatible: falls back to `openregister.ui.objectDetail` when no deep link is registered
  - `OCA\OpenRegister\AppHost\Listener\GenericDeepLinkRegistrationListener` (`lib/AppHost/Listener/GenericDeepLinkRegistrationListener.php`) -- manifest-driven alternative to a bespoke per-app listener, reading `src/manifest.json`'s `deepLinks` block
  - **Consumer implementations:** Pipelinq (4 schemas) and Procest (2 schemas) have migrated from their original bespoke `lib/Listener/DeepLinkRegistrationListener.php` classes to the manifest-driven `GenericDeepLinkRegistrationListener` path
  - `ICapability` exposure of deep link patterns: `OCA\OpenRegister\Capabilities\PlatformCapability` (change `platform-capability`) publishes them under `openregister.platform`, per claiming app (`apps.<appId>.deepLinks`) and as one deduplicated list (`deepLinks`). The patterns are not keyed by `{registerSlug}::{schemaSlug}` and a pattern that spells out its register or schema slug is left out, because the capability block is readable without authentication and must not enumerate the data model (REQ-PCA-002)

- **NOT implemented:**
  - `Notifier` integration with deep link registry for notification links (currently uses hardcoded `openregister.dashboard.page` + hash fragment)
  - OpenGraph metadata injection in template responses
  - Deep link context with query parameters (supported by architecture but no consuming app uses it yet)
  - Link preview API endpoint

## Standards & References
- **Nextcloud ISearchProvider** (`OCP\Search\IProvider`) -- Unified search provider interface that `ObjectsProvider` implements
- **Nextcloud IEventDispatcher** (`OCP\EventDispatcher\IEventDispatcher`) -- Event system for inter-app communication during boot
- **Nextcloud IURLGenerator** (`OCP\IURLGenerator`) -- Used for fallback URL generation via `linkToRoute('openregister.ui.objectDetail', ...)` and `linkToRouteAbsolute()` in notifications
- **Nextcloud ICapability** (`OCP\Capabilities\ICapability`) -- Recommended for exposing deep link patterns to frontends
- **Vue Router** -- Both hash mode (`/#/path`) and history mode (`/path`) URL patterns are supported by URL templates
- **`appinfo/routes.php`** -- Backend page routes (`ui#registers`, `ui#schemas`, `ui#objects`, etc.) that mirror frontend SPA routes for history-mode deep linking

## Cross-References
- **urn-resource-addressing** -- URN identifiers provide system-independent addressing; deep links provide system-specific navigation. URN resolution could use the deep link registry to generate navigable URLs from URNs.
- **no-code-app-builder** -- No-code apps built on OpenRegister will need to register deep link patterns dynamically for their custom schemas, potentially extending the event-based registration to a database-backed approach.

## Specificity Assessment
- This spec is highly specific and the core functionality is fully implemented with working consumer examples (Procest, Pipelinq).
- The slug-based registration with lazy ID-to-slug mapping, `strtr()` placeholder replacement, and first-come-first-served duplicate handling are all documented and match the implementation.
- Enhancement areas (ICapability, Notifier integration, OpenGraph metadata) are clearly marked as not implemented and provide concrete scenarios for future work.
- The circular DI avoidance strategy (ContainerInterface + lazy resolution) is architecturally significant and documented.

## Nextcloud Integration Analysis

**Status**: Core functionality fully implemented. `DeepLinkRegistryService`, `DeepLinkRegistration` DTO, `DeepLinkRegistrationEvent`, and `ObjectsProvider` integration are all in place and actively used by Procest and Pipelinq.

**Nextcloud Core Interfaces Used**:
- `IEventDispatcher` (`OCP\EventDispatcher\IEventDispatcher`): Dispatches `DeepLinkRegistrationEvent` during `Application::boot()`. Consumer apps register listeners via `$context->registerEventListener(DeepLinkRegistrationEvent::class, DeepLinkRegistrationListener::class)`.
- `ISearchProvider` (`OCP\Search\IProvider`): `ObjectsProvider` calls `DeepLinkRegistryService::resolveUrl()` and `resolveIcon()` to generate search result URLs and icons. Falls back to `IURLGenerator::linkToRoute('openregister.ui.objectDetail', ...)` when no registration exists.
- `IURLGenerator` (`OCP\IURLGenerator`): Used for fallback URL generation in `ObjectsProvider` and for absolute notification links in `Notifier`. The deep link registry intentionally does NOT use `IURLGenerator` for registered templates -- `strtr()` is used instead to support hash-based Vue Router routes.
- `ContainerInterface` (`Psr\Container\ContainerInterface`): Used for lazy resolution of `RegisterMapper` and `SchemaMapper` to avoid circular DI during bootstrap.

**Recommended Enhancements**:
- Expose registered deep links via `ICapability` so frontends can discover URL templates without API calls.
- Integrate `Notifier` with `DeepLinkRegistryService` so notification links point to the correct consuming app.
- Support dynamic registration from no-code apps (database-backed patterns loaded during boot alongside event-based patterns).
- Consider `IURLGenerator::linkToRouteAbsolute()` as an optional URL generation strategy for server-side route generation alongside the current `strtr()` approach.

**Dependencies on Existing OpenRegister Features**:
- `DeepLinkRegistryService` (`lib/Service/DeepLinkRegistryService.php`) -- in-memory registry with static arrays.
- `DeepLinkRegistrationEvent` (`lib/Event/DeepLinkRegistrationEvent.php`) -- boot-time event for consuming app registration.
- `DeepLinkRegistration` (`lib/Dto/DeepLinkRegistration.php`) -- value object with `resolveUrl()` method.
- `ObjectsProvider` (`lib/Search/ObjectsProvider.php`) -- unified search integration point.
- `UiController` (`lib/Controller/UiController.php`) -- backend page routes for SPA deep linking.
- `Application.php` -- dispatches the registration event during `boot()` phase.
- `RegisterMapper` / `SchemaMapper` -- ID-to-slug mapping for key resolution (lazily loaded).
- `ObjectEntity::jsonSerialize()` -- provides `@self` metadata used for deep link data extraction.
- `Notifier` (`lib/Notification/Notifier.php`) -- notification links (enhancement target).

### Requirement: The registry MUST fill itself in a process that never booted OpenRegister

`DeepLinkRegistryService` SHALL dispatch `DeepLinkRegistrationEvent` itself the
first time it is read while empty, once per process, so a background worker
that does not load apps resolves the same deep links as a web request.
`GenericDeepLinkRegistrationListener` SHALL log a warning when the leaf app it
reads ships no `src/manifest.json`.

#### Scenario: a background worker resolves a pipelinq deep link

- **GIVEN** a process in which OpenRegister's `boot()` never ran
- **AND** pipelinq listens for `DeepLinkRegistrationEvent`
- **WHEN** the dispatcher resolves the deep link for a pipelinq client
- **THEN** the registry asks the apps once and returns `/apps/pipelinq/clients/{uuid}`
- @e2e exclude covered by tests/Unit/Service/DeepLinkRegistryBackgroundTest.php::testAnUnbootedProcessStillResolvesTheAppsDeepLink (phpunit; without boot() the registry dispatches the event once and resolves /apps/pipelinq/clients/c-1) and tests/Unit/Service/DeepLinkRegistryBackgroundTest.php::testABootedProcessDoesNotAskTwice (phpunit)

#### Scenario: a released app without a manifest is reported

- **GIVEN** a leaf app whose package has no `src/manifest.json`
- **WHEN** its deep link listener handles the event
- **THEN** it registers nothing and logs a warning naming the app
- @e2e exclude covered by tests/Unit/Service/DeepLinkRegistryBackgroundTest.php::testAPackageWithoutAManifestIsReported (phpunit; nothing resolves and one warning names pipelinq and src/manifest.json)
