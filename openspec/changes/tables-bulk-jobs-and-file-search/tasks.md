# Tasks: tables-bulk-jobs-and-file-search

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 8. -->

## 1. Cross-repo prerequisite

- [x] 1.1 nextcloud-vue builds `index-bulk-edit-and-transitions` and `index-export-follows-the-page`, plus the query selection and the `searchInFiles` option of design D-1. Bump `@conduction/nextcloud-vue` to that release.
  > BLOCKED 5 Dec (or-08): `index-search-in-files` and `index-export-follows-the-page` are in nextcloud-vue, but `index-bulk-edit-and-transitions` is not built there (0 of 14 tasks on development), so 2.1 and 2.2 wait on it. Queued in COORDINATOR-QUEUE.md.
  > Done 5 Dec (or-x4): nextcloud-vue archived `index-bulk-edit-and-transitions` on development (`useBulkJob`, `CnBulkEditDialog` field and step modes, the query selection "Select all N matching", `bulkEdit` / `bulkTransitions` / `listQuery` on `CnIndexPage`); `2.312.0-dev.21` carries it (checked in the published tarball) and OpenRegister now locks it.

## 2. Tables page (`src/views/search/SearchIndex.vue`)

- [ ] 2.1 Turn on the bulk actions from `GET /api/bulk-actions` and the job dialog for the selected schema (D-2); "1 job running" link to `/operations` (D-3). Verify: unit test that the bar lists the registry's actions for one schema.
  > 5 Dec (or-x4): built. `SearchIndex.vue` passes `bulkEdit` (the listed schema's plain, writable properties: `src/views/search/bulkEdit.js`), `bulkTransitions` and `listQuery` once a register and schema are chosen; `CnIndexPage` shows Change a field / Run a step only when `/api/bulk-actions` lists `openregister:set-properties` / `openregister:transition`. `bulkEdit.spec.js` 7 green. Open: the "1 job running" link to `/operations` (D-3): the dialog closes over a running job without telling the page, so it needs nextcloud-vue to emit that first.
- [ ] 2.2 Turn the mass export on, through the export action as a job (`showMassExport` true, `:676`). Verify: same unit test file.
  > Open (or-x4, 5 Dec): `openregister:export-whole-set` is the datawarehouse extract over every register; no bulk action exports a selection or a filtered set yet, so the mass export as a job needs that action first.
  > 5 Dec (or-x6): built. `openregister:export-selection` (`lib/BulkAction/ExportSelectionAction.php`, `ExportSelectionActionTest` 8 green) appends each record of a job to one CSV under `Exports/` in the actor's Files (uuid plus the schema's properties, export right per row). `SearchIndex.vue` turns `showMassExport` on for one listed register and schema; Export creates the job over the ticked ids, or over the page's query once "Select all N matching" is on (`src/views/search/exportJob.js`), commits it and says where the file fills. `exportJob.spec.js` 11 green.
- [ ] 2.3 `tests/e2e/ci/tables-bulk-jobs.spec.ts`: select forty, Set properties, read the preview with skips, commit, watch progress, download the outcome; select all matching and export.
  > 5 Dec (or-x4, live NC 34.0.6 + PostgreSQL 16.14, OpenRegister on this branch with nextcloud-vue 2.312.0-dev.21): the spec exists and is green for Change a field: six records, two already `hoog`; the dialog offers only `title` and `prioriteit` (not the uuid); the preview writes nothing; one POST to the bulk job, commit, the job finishes (on Nextcloud's background jobs) and every record reads `hoog`; no save per row. Open: select all matching and export (waits on 2.2), the outcome download.
- [x] 2.4 `searchInFiles` on; `lib/Service/Object/ContentSearchHandler.php` adds `@self.matchedFile` (name only) for a chunk-entered row (D-4), unit test beside `ContentSearchHandlerTest` asserting the name is there and no chunk text. `tests/e2e/ci/tables-search-in-files.spec.ts`: a word only in an attached text file is found with the switch on and not with it off.
  > Backend half built: `ContentSearchHandler` sets `@self.matchedFile` (the file name only) on a row that entered through a file chunk (`ObjectEntity::setMatchedFile()`, a transient render field), proven by `tests/Unit/Service/Object/ContentSearchMatchedFileTest.php`. Left: turning `searchInFiles` on in `SearchIndex.vue` (waits on 1.1) and the e2e spec.
  > 5 Dec (or-08, live NC 34 + PostgreSQL 16): `searchInFiles` is on (the Tables page shows "Also search inside files"; `handleContentSearch` sends `_content_search`). `tests/e2e/ci/tables-search-in-files.spec.ts` green: the word only in the attached file finds nothing with the switch off, the row with "Found in" the file name with it on, and nothing again once it is off. Row `srch-file-content` set to built.
  > 5 Dec (or-08): the nextcloud-vue half of this task is already in the pinned 2.284.0 (`searchInFiles`, the `content-search` event, "Found in {file}" in `CnDataTable`). `SearchIndex.vue` now passes `searchInFiles` and `handleContentSearch` adds `_content_search=true` from the first page (`SearchIndex.handlers.spec.js`). Left: the e2e spec, in the lane's TESTING pass.

## 3. Close

- [x] 3.1 `docs/`: "Change many records at once" and "Search inside files".
  > 5 Dec (or-x4): "Change many records at once" written beside "Search inside files" in `docs/features/search-and-faceting.md` (Change a field, Run a step, the preview, the background job, Select all matching).
  > 5 Dec (or-08): "Search inside files" is written (`docs/features/search-and-faceting.md`, "Search inside files on the Tables page"). "Change many records at once" waits on 2.1/2.2 (blocked on nextcloud-vue `index-bulk-edit-and-transitions`).
- [ ] 3.2 `@spec` tags; `openspec validate tables-bulk-jobs-and-file-search --strict`.
- [ ] 3.3 Set rows `rec-bulk` and `srch-file-content` to built once 2.3 and 2.4 pass.
