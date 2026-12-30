# Tasks: declarative-pages-own-gap-3

- [x] 1.1 Write this OpenSpec change.
- [x] 1.2 nc-vue for `deleted`: nothing to build. The endpoint source, `api-call` with `method: "DELETE"`, `open-modal` on `CnActionDialog` and handler-valued `bulkActions` already exist.
- [x] 1.4 `deleted`: declare as index over the endpoint source on `/api/deleted` with restore and purge row and bulk actions.
  - [x] 1.4a The manifest entry over `/apps/openregister/api/deleted`, with the title, register, schema, deleted date, deleted by and destroyable-from columns.
  - [x] 1.4b Restore, Delete permanently and Restore with related records as row actions, Restore and Purge as bulk actions (`src/deletedRowActions.js`), opening the old page's review dialogs; a finished dialog triggers `cn:page:refresh`.
  - [x] 1.4c The sidebar's filters (register, schema, deleted by, deleted since) and search reach the endpoint from the declared page (`sourceConfig.searchFields`, or DeletedSideBar publishing to the page), and its statistics stay.
    - Done: register and schema. The deleted endpoint answers `facets.register` and `facets.schema` (`DeletedFacetTally`), and the page declares them as source facets with `searchFields`. The pickers show ids with counts until nextcloud-vue can label a source facet through a formatter.
    - Done: the deleted list takes `deletedUntil` (ISO 8601; a bare date means the end of that day) beside `deletedSince`, so a `date-range` field can map to `range: ['deletedSince', 'deletedUntil']`.
    - Done: the page's own index sidebar (`config.sidebar`) offers the deletion date as a `date-range` field, mapped by `searchFields.deleted` to `deletedSince` and `deletedUntil`. `SideBars.vue` no longer mounts the hand-written `DeletedSideBar` on `/deleted`, so the page shows one sidebar.
    - Done in the filter: `DeletedFilter::by()` admits only rows a given user deleted, read from the marker's `deletedBy` (`DeletionMoment::deleter()`).
    - Done: the deleted list takes `deletedBy` (one user id; anything else is a 400 naming it) and answers `facets.deletedBy`, so the page offers a Deleted by picker over the users who deleted something.
    - Done: the four deletion statistics (total, today, this week, oldest in days) are four `stats-block` widgets side by side in the page's `footer` slot, each reading its field from `GET /api/v1/deleted/statistics` through `endpointSource`. Checked on the sandbox instance: the four values render.
    - Done: the top deleters are an `object-table` widget under the statistics, read from `GET /api/v1/deleted/top-deleters`. Every function of `DeletedSideBar` now lives on the declared page.
  - [x] 1.4d Register and schema names instead of ids, and the title fallback the old page had, as column formatters (`src/deletedCellFormatters.js`, passed to CnAppRoot as `formatters`).
- [x] 1.6 Delete `DeletedIndex` and its CSS; update registry entries and specs.
  - Done for `deleted`: `DeletedSideBar`, its unit spec and its `deleted-filters-changed` bus event are gone, with its cases in the routeSidebars and trailQuery goldens and its eslint-suppression and unit-baseline entries. The files-sidebar-tabs delta keeps the register cascade on `DashboardSideBar` and removes the route-query requirement; the two cascade scenarios in `tests/e2e/spec-coverage/files-sidebar-tabs.spec.ts` now drive the dashboard sidebar (both pass on the sandbox instance), and the two DeletedSideBar-only tests are removed with their scenarios.
  - Done for `deleted`: `src/views/deleted/` (DeletedIndex and its three specs) is gone, with its registry entry and its cases in the storePaging and listActions goldens.
- [ ] 1.7 Tests: manifest assertions, a Playwright check of the page; a screenshot in the PR.
  - Done for `deleted`: `tests/e2e/ci/deleted-page-declared.spec.ts` drives the declared page: a soft-deleted object is listed with its register and schema titles, the statistics and the top deleters render in the footer, and picking a register in the page facet asks `/api/v1/deleted?register=<id>` and lists only that register's object. Both tests pass on the sandbox instance with this branch built.

The `avg` half (old tasks 1.3, 1.5 and its parts of 1.6 and 1.7) moved to the change `declarative-pages-avg` and story #21926.
