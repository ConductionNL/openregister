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

## Gap 2: the tables page is an index page, not a search page

`SearchIndex` is not a faceted text search. It is a CnIndexPage over a register and schema the reader picks, with six presentations (table, map, board, calendar, tree, gallery), column filters, inline editing and row and mass actions. CnSearchPage has none of that, so growing it into a second CnIndexPage was dropped (bb-2's and bb-8's gap analysis on the story, 30 and 31 Dec 2026).

Decision: `tables` becomes a `type: "index"` page. CnIndexPage already draws table, cards, list, map, board, dateAxis, calendar and tree, and has declared `bulkActions`, `bulkEdit`, `bulkTransitions` and the built-in mass copy, delete, export and import. Three pieces were missing, each built in nextcloud-vue:

- ConductionNL/nextcloud-vue#3868 (PR #3870): `config.sourcePicker: true` lets the reader pick the register and schema, kept in the address as `?register=&schema=`.
- ConductionNL/nextcloud-vue#3869 (PR #3873): a `gallery` view mode with `config.gallery` (`coverField`, `titleField`, `cardFields`, `cardSize`); `galleryCards.js` moves into the library.
- ConductionNL/nextcloud-vue#3874 (PR #3875): a saved view opens in its `presentation` (view mode plus its calendar, board and later gallery settings), as `shownPresentation()` does in SearchIndex today (REQ-VIEW-PRES-07).

The actions keep the rights check each has today: each mass action maps to a declared bulk action on the route SearchIndex calls.

## Order

1. nc-vue PR for gap 1 (smaller, self-contained), then the `files` conversion here.
2. nc-vue PRs for gap 2 (#3870, #3873, #3875), then the `tables` conversion here.
3. Delete `FilesIndex.vue`, `FilesSidebar.vue` and `SearchIndex.vue` and their CSS and registry entries. Keep any part a page still mounts as a registered widget.

## Tests

nc-vue: unit tests for the source fetch, filters, `when`-gated row actions and the view switch. OpenRegister: a manifest assertion that `tables` is `index` with `sourcePicker` and `files` is `files`, and a Playwright check that each function in the spec's list is reachable.
