# Tasks: declarative-pages-own-gap-3

- [x] 1.1 Write this OpenSpec change.
- [x] 1.2 nc-vue for `deleted`: nothing to build. The endpoint source, `api-call` with `method: "DELETE"`, `open-modal` on `CnActionDialog` and handler-valued `bulkActions` already exist.
- [ ] 1.3 nc-vue: tabbed composition of index widgets and a `processingActivities` source, in ConductionNL/nextcloud-vue, PR into `development`.
- [ ] 1.4 `deleted`: declare as index over the endpoint source on `/api/deleted` with restore and purge row and bulk actions.
  - [x] 1.4a The manifest entry over `/apps/openregister/api/deleted`, with the title, register, schema, deleted date, deleted by and destroyable-from columns.
  - [x] 1.4b Restore, Delete permanently and Restore with related records as row actions, Restore and Purge as bulk actions (`src/deletedRowActions.js`), opening the old page's review dialogs; a finished dialog triggers `cn:page:refresh`.
  - [ ] 1.4c The sidebar's filters (register, schema, deleted by, deleted since) and search reach the endpoint from the declared page (`sourceConfig.searchFields`, or DeletedSideBar publishing to the page), and its statistics stay.
    - Done: register and schema. The deleted endpoint answers `facets.register` and `facets.schema` (`DeletedFacetTally`), and the page declares them as source facets with `searchFields`. The pickers show ids with counts until nextcloud-vue can label a source facet through a formatter.
    - Done: the deleted list takes `deletedUntil` (ISO 8601; a bare date means the end of that day) beside `deletedSince`, so a `date-range` field can map to `range: ['deletedSince', 'deletedUntil']`.
    - Done: the page's own index sidebar (`config.sidebar`) offers the deletion date as a `date-range` field, mapped by `searchFields.deleted` to `deletedSince` and `deletedUntil`. `SideBars.vue` no longer mounts the hand-written `DeletedSideBar` on `/deleted`, so the page shows one sidebar.
    - Done in the filter: `DeletedFilter::by()` admits only rows a given user deleted, read from the marker's `deletedBy` (`DeletionMoment::deleter()`).
    - Done: the deleted list takes `deletedBy` (one user id; anything else is a 400 naming it) and answers `facets.deletedBy`, so the page offers a Deleted by picker over the users who deleted something.
    - Open: the deletion statistics and top deleters, which only `DeletedSideBar` drew. The declared index sidebar takes no extra tab from the manifest, so they need either a registered widget slot in nextcloud-vue's `CnIndexSidebar` or a home on the page itself.
  - [x] 1.4d Register and schema names instead of ids, and the title fallback the old page had, as column formatters (`src/deletedCellFormatters.js`, passed to CnAppRoot as `formatters`).
- [ ] 1.5 `avg`: declare as the tabbed page; cut the Accountability, DSAR, Cases and Compliance content that is not an index into registered widgets.
- [ ] 1.6 Delete `DeletedIndex`, `AvgIndex` and their CSS, or reduce them to the widgets a tab mounts; update registry entries and specs.
  - Done for `deleted`: `src/views/deleted/` (DeletedIndex and its three specs) is gone, with its registry entry and its cases in the storePaging and listActions goldens. `DeletedSideBar` stays until its statistics have a home on the declared page (1.4c).
- [ ] 1.7 Tests: manifest assertions for both pages, unit tests for the new widgets, a Playwright check per page; screenshots in the PR.
