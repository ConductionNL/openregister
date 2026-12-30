## ADDED Requirements

### Requirement: The deleted-items page is a declared page

The `deleted` page SHALL be declared in `src/manifest.json` as a shared page type, and SHALL NOT be a `type: "custom"` page with its own component. Every function the page offered SHALL stay reachable on the same route with the same rights check.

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

#### Scenario: The deleted page filters by register, schema, who deleted and when
- **GIVEN** the deleted page
- **WHEN** the reader picks a register, a schema or a user in the page's facets, or a deletion date range in its sidebar
- **THEN** the page asks `GET /api/deleted` with `register`, `schema`, `deletedBy` or `deletedSince` and `deletedUntil`, and lists only the matching objects
- **AND** the deletion statistics and the top deleters show in the page's footer
