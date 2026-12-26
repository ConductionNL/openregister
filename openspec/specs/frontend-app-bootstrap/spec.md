---
status: done
---

# frontend-app-bootstrap Specification

## Purpose

@e2e exclude Vue app bootstrap/JS unit patterns — covered by unit tests, not Playwright
TBD - created by archiving change retrofit-2026-05-25-fe-misc. Update Purpose after archive.

## Requirements

### Requirement: REQ-001 — Application data MUST be hot-loaded once at startup

When the app mounts, the bootstrap layer MUST pre-load the stores the app shell
and most pages read (registers, schemas, organisations) in parallel, and set the
active organisation. A list that only one view or modal shows (applications,
views, sources) MUST be loaded by that view or modal when it is shown, not by
the boot. The active organisation MUST be taken from the organisation list
answer when the boot just read the list (it carries `active`, from the same
session lookup), and fetched from `/api/organisations/active` otherwise. The
load MUST be idempotent (skip stores that already hold data) on the normal path
and MUST be forceable on demand (e.g. when switching organisations). A failure
in any single store MUST NOT abort the others or crash the app, and the layer
MUST expose whether the essential data is loaded.

#### Scenario: First mount hot-loads the shell's stores
<!-- @e2e exclude Covered by jest src/services/AppInitializationService.spec.js ('loads the shell stores...' and 'takes the active organisation from the list it just read...'). -->

- **GIVEN** a freshly mounted `App` with empty stores
- **WHEN** `mounted()` calls `initializeAppData()`
- **THEN** registers, schemas and organisations SHALL be requested in parallel
- **AND** applications, views and sources SHALL NOT be requested
- **AND** the active organisation SHALL be set from the organisation list answer,
  without a request to `/api/organisations/active`

#### Scenario: The list does not answer the active organisation

- **GIVEN** organisations already loaded, or a list answer without `active`
- **WHEN** `initializeAppData()` runs with no active organisation set
- **THEN** the active organisation SHALL be fetched from `/api/organisations/active`
- @e2e exclude {the store bootstrap has no screen of its own; asserted by jest:src/services/AppInitializationService.spec.js 'asks for the active organisation when the list answer does not carry it' and 'fetches the active organisation when the list is loaded but none is active' (getActiveOrganisation, the /api/organisations/active read, called once)}

#### Scenario: Already-loaded stores are not re-fetched on the normal path
<!-- @e2e exclude Covered by jest src/services/AppInitializationService.spec.js ('skips stores that are already loaded'). -->

- **GIVEN** stores that already hold data
- **WHEN** `initializeAppData()` runs again
- **THEN** each already-populated store SHALL be skipped rather than re-fetched

#### Scenario: Force reload always refreshes
<!-- @e2e exclude Covered by jest src/services/AppInitializationService.spec.js ('force-refreshes every store even when already loaded'). -->

- **GIVEN** populated stores
- **WHEN** `reloadAppData()` is called (e.g. on organisation switch)
- **THEN** every store SHALL be refreshed regardless of current state

#### Scenario: A single store failure does not abort startup
<!-- @e2e exclude Covered by jest src/services/AppInitializationService.spec.js ('logs, and does not rethrow, a failing store load' and the isAppDataLoaded cases). -->

- **GIVEN** one store load that rejects
- **WHEN** `initializeAppData()` runs
- **THEN** the error SHALL be logged and the remaining loads SHALL still complete
- **AND** `isAppDataLoaded()` SHALL report readiness based on the core entities present

### Requirement: REQ-002 — A cached Nextcloud app install/uninstall client MUST be provided

The app MUST expose a service that installs, force-installs, and uninstalls Nextcloud apps
via the `/index.php/settings/apps/*` endpoints, backed by an in-memory cache of the app
list. The client MUST capture the Nextcloud request token at construction, lazily load and
cache the app list, expose cache invalidation/reload, answer install-state queries from
the cache, skip apps already in the target state, and propagate the HTTP 403
password-confirmation contract to callers.

#### Scenario: Install skips already-installed apps and refreshes the cache

- **GIVEN** a request to install `['calendar', 'contacts']` where `calendar` is active
- **WHEN** `installApp()` runs
- **THEN** only `contacts` SHALL be POSTed to `/settings/apps/enable`
- **AND** the cached app list SHALL be reloaded after the call
- **AND** if every requested app is already installed the call SHALL return `null`

#### Scenario: Install-state queries are answered from the cache

- **GIVEN** an initialised service
- **WHEN** `isAppInstalled(appId)` / `getAppData(appId)` are called
- **THEN** the answer SHALL come from the cached list (loading it first if needed)
- **AND** an unknown `appId` SHALL throw rather than return a falsy result

#### Scenario: Password confirmation is surfaced to the caller

- **GIVEN** an enable/disable request that the server answers with HTTP 403
- **WHEN** the request resolves
- **THEN** a `RequestError` carrying the 403 status and parsed body SHALL be thrown so
  the caller can prompt for password confirmation

### Requirement: REQ-003 — Object file metadata MUST be editable via a typed client

The app MUST expose a typed client for editing the metadata of a file attached to an
object: its labels, and its description/category/labels enrichment. Each operation MUST
target the object-scoped file endpoint and MUST raise on a non-OK HTTP response.

#### Scenario: Labels are replaced via the labels endpoint
<!-- @e2e exclude Covered by jest src/services/fileMetadata.spec.js (updateFileLabels PUT body, empty array clears). -->

- **GIVEN** `updateFileLabels({ registerId, schemaId, objectId, fileId, labels })`
- **WHEN** the client runs
- **THEN** it SHALL `PUT { labels }` to
  `/api/objects/{register}/{schema}/{id}/files/{fileId}/labels`
- **AND** an empty array SHALL clear all labels

#### Scenario: Partial metadata update skips unspecified fields
<!-- @e2e exclude Covered by jest src/services/fileMetadata.spec.js ('null fields are NOT sent', 'explicit empty values are sent'). -->

- **GIVEN** `updateFileMetadata({ ..., description, category, labels })` where some
  fields are `null`
- **WHEN** the client runs
- **THEN** only the non-null fields SHALL be included in the PUT body to
  `/api/objects/{register}/{schema}/{id}/files/{fileId}`
- **AND** an empty string / empty array SHALL explicitly clear that field

#### Scenario: HTTP failure raises
<!-- @e2e exclude Covered by jest src/services/fileMetadata.spec.js ('throws on non-OK response', HTTP status in message). -->

- **GIVEN** any of the file-metadata calls receiving a non-OK response
- **WHEN** the response resolves
- **THEN** the client SHALL throw an `Error` carrying the HTTP status

### Requirement: No shipped view renders a silent-empty stub

A view registered in the app navigation SHALL NOT ship with its data fetch
stubbed out to always render empty while swallowing errors. It SHALL either fetch
real data or present an explicit "coming soon"/unavailable state.

#### Scenario: Templates view shows real data or an explicit empty state

- **WHEN** a user opens the Templates view
- **THEN** it either lists templates from the backend
- **OR** shows an explicit "coming soon" state
- **AND** it does not silently render an empty list with error handling disabled

### Requirement: UI colors use NL Design System CSS variables

User-facing components SHALL use Nextcloud CSS custom properties for colors, not
hardcoded hex values, so theming and dark mode work and WCAG AA contrast holds.

#### Scenario: Recolored views respect the theme

- **WHEN** a user views a recolored component in dark mode
- **THEN** text and borders use theme variables and remain legible (WCAG AA)

### Requirement: User-facing strings are translatable

User-facing strings SHALL be wrapped in `t('openregister', …)`/`n(...)` with
English source keys.

#### Scenario: Cache management strings are translatable

- **WHEN** the Cache Management settings section renders
- **THEN** its headings, labels, and dialog text resolve through the i18n layer

### Requirement: Dialogs are isolated in their own files

`NcDialog`/`NcModal` markup SHALL live in a dedicated file under `src/dialogs/`
(or `src/modals/`), not inline in a parent view.

#### Scenario: Chat and cache dialogs are extracted

- **WHEN** the chat and cache-management dialogs are defined
- **THEN** each lives in its own file under `src/dialogs/`, imported by the parent

### Requirement: A route sidebar SHALL load when its route shows it

The app MUST load the code of the search, deleted, entities, audit trail and
search trail sidebars when a route that shows one is first shown, not with
every page. The dashboard, registers and register sidebars MAY load with the
app, since they show with the first render of the most used pages. Which
sidebar a route shows MUST NOT change.

#### Scenario: A page does not load the sidebars of other routes

- **GIVEN** the registers list route
- **WHEN** the page renders
- **THEN** the registers sidebar SHALL be shown
- **AND** the search, deleted, entities, audit trail and search trail sidebars
  SHALL NOT be part of the code the page loads

#### Scenario: A route without a sidebar loads none

- **GIVEN** the schemas list route
- **WHEN** the page renders
- **THEN** no route sidebar SHALL be shown

### Requirement: The boot list reads are revalidated, not resent

The schema list (`GET /api/schemas`) and the register list
(`GET /api/registers`) MUST answer with an ETag computed over the final
payload as the caller receives it, and with `Cache-Control: private,
no-cache`, so a browser may keep the answer but MUST revalidate it. A request
whose `If-None-Match` matches the current tag MUST be answered with HTTP 304
and no body. The answer MUST still be computed on every request, so any change
in the data, the caller or the request parameters gives a different tag and a
full answer. An answer that cannot be encoded MUST go out without a tag and
with the default `no-store` header.

#### Scenario: An unchanged list is answered with a 304

- **GIVEN** a caller who read `GET /api/schemas` and kept its ETag
- **WHEN** the caller asks again with `If-None-Match` set to that tag and no
  schema changed
- **THEN** the response SHALL be HTTP 304 without a body

#### Scenario: A changed list is answered in full

- **GIVEN** a caller who kept the ETag of `GET /api/registers?_extend[]=@self.stats`
- **WHEN** a register or one of its counts changed before the next request
- **THEN** the response SHALL be HTTP 200 with the new list and a new ETag

#### Scenario: Shared caches do not keep the answer

- **WHEN** either list is answered
- **THEN** its `Cache-Control` SHALL be `private, no-cache`

### Requirement: REQ-004 — A view or modal loads its reads when it is shown

A component that is part of the main bundle or is always mounted (a sidebar, a
modal host's child) MUST NOT send a read at import or on mount when it is not
shown. It MUST send the read when it is created as a shown view or when its
modal opens.

#### Scenario: The upload modal is closed

- **GIVEN** an OpenRegister page with the upload modal closed
- **WHEN** the page loads
- **THEN** no request to `/api/tags` SHALL be sent
- **AND** opening the upload modal SHALL load the tags

#### Scenario: A page without the registers sidebar

- **GIVEN** an OpenRegister page other than Registers
- **WHEN** the page loads
- **THEN** no request to `/api/dashboard` SHALL be sent
