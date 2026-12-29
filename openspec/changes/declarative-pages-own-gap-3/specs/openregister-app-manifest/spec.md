## ADDED Requirements

### Requirement: The deleted-items and AVG pages are declared pages

The `deleted` and `avg` pages SHALL be declared in `src/manifest.json` as shared page types, and SHALL NOT be `type: "custom"` pages with their own component. Every function either page offered SHALL stay reachable on the same route with the same rights check.

#### Scenario: The deleted page is an index over soft-deleted objects
- **GIVEN** the page `deleted` on `/deleted`
- **WHEN** it loads
- **THEN** the manifest declares it as `index` over the endpoint source on `/api/deleted`, with the purge date as a column
- **AND** the registry has no `DeletedIndex` page component

#### Scenario: A deleted object is restored or purged from its row
- **GIVEN** the deleted page listing a soft-deleted object the reader may restore
- **WHEN** the reader chooses Restore, or Delete permanently and confirms
- **THEN** the object is restored through the restore endpoint, or removed through the permanent-delete endpoint, and leaves the list
- **AND** the same two actions are offered for a selection of rows

#### Scenario: Restoring with related objects shows what comes back
- **GIVEN** a soft-deleted object whose related objects were deleted with it
- **WHEN** the reader chooses Restore with related
- **THEN** a confirm dialog lists the objects the restore preview returns before anything is restored

#### Scenario: The AVG page shows its five tabs
- **GIVEN** the page `avg` on `/avg`
- **WHEN** it loads
- **THEN** the manifest declares it as a tabbed page with the tabs Activities, Accountability, DSAR, Cases and Compliance, in that order
- **AND** the Activities tab is an index over the `processingActivities` source with create, edit and delete
- **AND** the registry has no `AvgIndex` page component

#### Scenario: The AVG downloads stay reachable
- **GIVEN** the AVG page
- **WHEN** the reader opens the tab that offers the accountability document or the portability export today
- **THEN** that download is offered there, through the same endpoint

#### Scenario: A record the reader may not see shows the shared not-found state
- **GIVEN** a processing activity id that does not exist, or that the reader may not see
- **WHEN** its detail page loads
- **THEN** the shared not-found state renders
