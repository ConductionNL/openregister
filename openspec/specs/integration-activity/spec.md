---
status: done
---

# integration-activity Specification

## Purpose
Surfaces Nextcloud Activity events alongside OpenRegister cross-integration events as a blended, scope-filtered feed on an object, with event-type filter chips that persist the user's selection. Registers an Activity integration provider using a query-time storage strategy — listing is read directly from NC Activity, mutations return HTTP 501 — and renders the standard widget surfaces plus a single-event reference chip. Per-user visibility defers entirely to NC Activity's own filtering.
## Requirements
### Requirement: Activity Provider Registration

The system SHALL register `ActivityProvider` with id='activity', group='workflow', requiredApp='activity', storage='query-time' (new storage strategy value).

#### Scenario: Activity provider is registered

- **WHEN** the integration registry is enumerated
- **THEN** the system MUST include a provider with id='activity', group='workflow', requiredApp='activity', and storage='query-time'
- @e2e exclude the provider registry is server wiring with no screen; covered by LeafProvidersMetadataTest::testGreenfieldProviderContract (activity row: id, group workflow, requiredApp activity, storage query-time)

### Requirement: Query-Time Storage Strategy

The provider SHALL implement `list()` by querying NC Activity filtered by object + linked entities. Mutation methods SHALL throw `NotImplementedException`.

#### Scenario: Mutation attempt returns 501

- **WHEN** `POST /api/objects/{register}/{schema}/{id}/activity` is called
- **THEN** the system MUST return HTTP 501 Not Implemented
- **AND** an explanatory message MUST reference NC Activity as the source of truth
- @e2e exclude an API status with no screen (API contracts are Newman's); covered by ObjectIntegrationsControllerTest::testNotImplementedFromRegisteredProviderReturns501 and QueryTimeContractTest::testHttpStatusForNotImplementedIs501

### Requirement: Blended Feed

Tab SHALL show a unified feed of NC Activity events + OR cross-integration events (files linked, notes added, deck cards moved, etc.) filtered to the object's scope.

#### Scenario: Tab shows blended feed

- **WHEN** the Activity tab renders for an object
- **THEN** the system MUST show a unified feed of NC Activity events and OR cross-integration events filtered to the object's scope

### Requirement: Filter Chips

Tab SHALL provide event-type filter chips with persistence of the user's last selection.

#### Scenario: Filter chip selection persists

- **WHEN** a user selects event-type filter chips in the Activity tab
- **THEN** the system MUST persist the user's last selection

### Requirement: Widget Surfaces

The system SHALL render the standard four surfaces; the detail-page surface MUST mirror the tab.

#### Scenario: Detail-page surface mirrors the tab

- **WHEN** the Activity widget renders on the detail-page surface
- **THEN** the system MUST mirror the tab feed
- @e2e tests/e2e/ci/integration-activity-tab.spec.ts

### Requirement: Reference-Property (Niche)

`referenceType: 'activity'` SHALL render a single-event chip. Use cases are rare — activity events aren't typically referenced by schemas — but the contract is preserved for completeness.

#### Scenario: Activity reference renders a chip

- **WHEN** a schema property declares `referenceType: 'activity'`
- **THEN** the system MUST render a single-event chip

### Requirement: Permission Inheritance

The provider SHALL declare `requiresPermission() === null`; NC Activity's filtering governs per-user visibility.

#### Scenario: NC Activity governs visibility

- **WHEN** a user lists an object's activity events
- **THEN** the system MUST defer per-user visibility to NC Activity's own filtering
- @e2e exclude visibility is decided by the NC Activity app's own query, not by an OpenRegister screen; covered by ActivityProviderTest::testPublicOnlyReadReturnsNothing and ::testInternalReadKeepsEveryRow

### Requirement: Every merged feed row carries a visibility and the feed filters on it

Each row of the merged feed SHALL carry `visibility`. Audit rows and NC
Activity rows SHALL be `internal`; notes SHALL carry their own flag; file and
mail rows SHALL carry the visibility their source declares, `internal` when
it declares none. The feed SHALL accept `visibility=public` and SHALL serve
only public rows to a caller without `update` on the object, whatever the
caller asks for.

#### Scenario: a citizen's view holds only public rows

- **GIVEN** an object with two internal notes, one public note and four audit rows
- **WHEN** a caller with `read` only requests the feed without a filter
- **THEN** the feed holds the one public note

#### Scenario: a handler filters to what the citizen sees

- **GIVEN** the same object and a caller with `update`
- **WHEN** the caller requests `visibility=public`
- **THEN** the feed holds the one public note, and without the filter it holds all seven rows

### Requirement: The activity leaf merges an object's feed from five sources

The activity leaf SHALL offer a merged feed for one object drawn from the
object's audit trail, its file events, its notes, mail linked to it and NC
Activity rows, in one reverse chronological list where each row carries a
kind, actor, time, summary and a deep link when the item has one. Each
source SHALL be bounded to the page size and merged on a shared cursor.

#### Scenario: three kinds of write appear as three rows in order

- **GIVEN** an object that was edited, then got a file, then got a note
- **WHEN** the user opens the merged feed
- **THEN** the feed shows the note, the file and the edit in that order with their kinds and actors
- @e2e exclude covered by tests/Unit/Service/Integration/ActivityFeedServiceTest.php::testThreeKindsOfWriteAppearAsThreeRowsInOrderWithTheirActors (phpunit; the note, the file and the edit come back newest first with their kinds and actors); the feed's list is the generic activity list

### Requirement: Reads are hidden unless asked for

The merged feed SHALL exclude audit entries of kind read unless the user
turns on the reads toggle, and SHALL remember the toggle per user.

#### Scenario: a page of reads does not bury one write

- **GIVEN** an object with fifteen read entries and one update entry
- **WHEN** the feed opens with the toggle off
- **THEN** the update entry is the only audit row shown
- @e2e exclude covered by tests/Unit/Service/Integration/ActivityFeedMergeTest.php::testAPageOfReadsDoesNotBuryOneWrite (phpunit)

### Requirement: The feed filters by kind and period and exports

The merged feed SHALL offer filter chips per kind and a date range, and
SHALL export the filtered feed as CSV: exactly the rows on screen, nothing
re-queried. A PDF of the feed is not offered; it needs a feed renderer of its
own and is out of scope here.

#### Scenario: a filtered export holds the filtered rows

- **GIVEN** a feed with two file rows and three note rows
- **WHEN** the user filters on kind note and exports as CSV
- **THEN** the file holds three rows, all of kind note
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Integration\ActivityFeedExportTest::testTheFileHoldsTheFilteredRowsAndNoOthers

### Requirement: The merged feed is a tab and a widget surface

The activity leaf SHALL expose the merged feed as a `tab` surface and a
`widget` surface so that a manifest places it on a detail page in place of
separate audit and version tabs.

#### Scenario: a manifest replaces two tabs with the feed

- **GIVEN** a consuming app whose detail page declares the activity leaf's `tab` surface and no audit tab
- **WHEN** a user opens an object's detail page
- **THEN** one Activity tab renders the merged feed
- @e2e exclude {leaf placement is asserted by the manifest parity gate and the consuming app's e2e}

### Requirement: An ActivityProvider MUST be exposed as an OpenRegister integration provider for the NC Activity app

In addition to the NC Activity `IProvider` (which parses raw activity events into rich subjects), OpenRegister MUST expose a second-surface `ActivityProvider` that participates in the OR integration-provider registry. This surface lets OR objects show their related NC Activity rows in the registry tab UI. The class MUST extend `AbstractIntegrationProvider` and use the `MarkerLookupTrait`.

#### Scenario: ActivityProvider declares its integration contract
- **GIVEN** an instance of `OCA\OpenRegister\Service\Integration\Providers\ActivityProvider`
- **WHEN** the integration-provider registry queries its contract methods
- **THEN** the methods SHALL return:
  - `getId()` = `'activity'`
  - `getLabel()` = `$l10n->t('Activity')`
  - `getIcon()` = `'Timeline'` (Material Design icon name)
  - `getGroup()` = `'workflow'`
  - `getRequiredApp()` = `'activity'`
  - `getStorageStrategy()` = `'query-time'`
  - `isEnabled()` = `$appManager->isInstalled('activity')`
- @e2e exclude a PHP contract with no screen; covered by LeafProvidersMetadataTest::testGreenfieldProviderContract

### Requirement: ActivityProvider MUST list NC Activity rows linked to an OR object via a `[or:{uuid}]` marker

`ActivityProvider::list($register, $schema, $objectId, $filters = [])` MUST return the NC Activity rows whose `oc_activity.subject` column contains the marker `[or:{objectId}]`. The marker convention is the "link-table-on-upstream" variant of the registry storage strategy — the marker lives in the NC Activity table, not in an OR-owned link table. When the NC Activity app is disabled, the method MUST return `[]` instead of querying the DB.

#### Scenario: Disabled NC Activity app returns empty list
- **GIVEN** the NC Activity app is not installed
- **WHEN** `ActivityProvider::list('reg', 'sch', '<uuid>')` is called
- **THEN** the method SHALL return `[]` without querying the database
- @e2e exclude a PHP method with no screen (the app cannot be uninstalled from a browser test); covered by ActivityProviderTest::testListEmptyWhenAppMissing

#### Scenario: Marker query returns mapped leaf rows
- **GIVEN** the NC Activity app is enabled
- **AND** `oc_activity` contains rows whose `subject` column includes the substring `[or:abc-123]`
- **WHEN** `ActivityProvider::list('reg', 'sch', 'abc-123')` is called
- **THEN** the method SHALL invoke `MarkerLookupTrait::findByMarker(db: ..., table: 'activity', markerColumn: 'subject', marker: '[or:abc-123]', extraColumns: ['type', 'affecteduser', 'timestamp', 'object_id'], idColumn: 'activity_id')`
- **AND** SHALL return one entry per matched row shaped as `{id: <activity_id>, title: <subject>, url: '/index.php/apps/activity/<activity_id>', data: <full row>}`
- @e2e exclude a PHP query shape with no screen; covered by ActivityProviderTest::testListWidenedPayloadFlattensFields and ::testListHandlesEmptyResult

### Requirement: ActivityProvider::health() MUST report NC Activity app availability

`ActivityProvider::health()` MUST return a registry-health response that reflects whether the upstream NC Activity app is installed. Because no per-user authentication is required to query `oc_activity`, the `authStatus` SHALL always be `'configured'`.

#### Scenario: Health response when NC Activity is installed
- **GIVEN** the NC Activity app is installed
- **WHEN** `ActivityProvider::health()` is called
- **THEN** it SHALL return `['status' => 'ok', 'authStatus' => 'configured', 'message' => null]`
- @e2e exclude a PHP method with no screen; covered by ActivityProviderTest::testHealthReportsOk

#### Scenario: Health response when NC Activity is missing
- **GIVEN** the NC Activity app is not installed
- **WHEN** `ActivityProvider::health()` is called
- **THEN** it SHALL return `['status' => 'unavailable', 'authStatus' => 'configured', 'message' => 'NC Activity app is not installed']`
- @e2e exclude a PHP method with no screen (the app cannot be removed from a browser test); covered by ActivityProviderTest::testHealthReportsUnavailable
