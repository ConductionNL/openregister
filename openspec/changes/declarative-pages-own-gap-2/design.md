# Design: declarative-pages-own-gap-2

## What exists

nc-vue (`development`) already has both page types. `CnPageRenderer/pageTypes.js` maps `files` to CnFilesPage and `search` to CnSearchPage, and `app-manifest-v2.schema.json` lists both in the page `type` enum. So no new page type is needed, only the parts below.

## Gap 1: CnFilesPage reads a declared source

Today CnFilesPage lists a WebDAV folder from a `files` prop that the consumer fills in. A manifest page cannot pass an array, so the files page cannot draw OpenRegister's extraction list. `FilesIndex` reads `GET /apps/openregister/api/v1/files`, with paging, order and the filters `search`, `status` and `riskLevel`, and retries with `POST /apps/openregister/api/v1/files/{id}/extract`.

Decision: CnFilesPage gains three optional props, each with a default that keeps today's behaviour:

- `source`: `{ url, params? }`, an app-relative URL that answers `{ results, total, page, pages }`. When it is set, the page fetches the rows itself, pages them with CnPagination and ignores `files`.
- `columns`: the column list as CnDataTable takes it, with `format` (`size`, `datetime`, `status`) for the extraction columns (status, extracted at, chunks, entities, risk level).
- `filters`: declared filters (`search`, and enums such as `status` and `riskLevel` with labelled options), drawn in the shared index sidebar and sent as query parameters.
- `rowActions`: declared actions `{ id, label, method, url, when }`. `url` takes `{id}`. `when` is a simple field test such as `{ "status": "failed" }`, so Retry only shows on a failed extraction. The page reloads after the action. `View error` is a `when`-gated action that opens the row's `error` field in a dialog.

The rights check stays on the server: the page only calls the routes FilesIndex calls today.

## Gap 2: CnSearchPage has the tables page's views and actions

`SearchIndex` already builds on CnIndexPage, CnObjectCalendar and CnObjectKanban. CnSearchPage is a faceted text search with a result slot. It has no register and schema choice, no view modes and no actions.

Decision: rather than grow CnSearchPage into a second CnIndexPage, the `search` page config gains:

- `objectSource: { chooseRegister: true, chooseSchema: true }`: the register and schema picker SearchIndex draws in its sidebar.
- `views: ["table", "cards", "calendar", "kanban"]`: CnSearchPage renders the results through CnIndexPage (table, cards) or CnObjectCalendar and CnObjectKanban, with the reader's choice kept in the address. The calendar and kanban read their date and status property from the schema, as SearchIndex does today.
- `actions` and `massActions`: names of the shared object actions (edit, copy, delete, change status, merge, migrate, validate, calculate, save as template, export, show on map). Each maps to the shared dialog CnIndexPage already has, or to the OpenRegister action handler in the registry. The rights check is the one each action has today.

## Order

1. nc-vue PR for gap 1 (smaller, self-contained), then the `files` conversion here.
2. nc-vue PR for gap 2, then the `tables` conversion here.
3. Delete `FilesIndex.vue`, `FilesSidebar.vue` and `SearchIndex.vue` and their CSS and registry entries. Keep any part a page still mounts as a registered widget.

## Tests

nc-vue: unit tests for the source fetch, filters, `when`-gated row actions and the view switch. OpenRegister: a manifest assertion that `tables` is `search` and `files` is `files`, and a Playwright check that each function in the spec's list is reachable.
