# Tasks: tables-bulk-jobs-and-file-search

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 8. -->

## 1. Cross-repo prerequisite

- [ ] 1.1 nextcloud-vue builds `index-bulk-edit-and-transitions` and `index-export-follows-the-page`, plus the query selection and the `searchInFiles` option of design D-1. Bump `@conduction/nextcloud-vue` to that release.
  > BLOCKED 5 Dec (or-08): `index-search-in-files` and `index-export-follows-the-page` are in nextcloud-vue, but `index-bulk-edit-and-transitions` is not built there (0 of 14 tasks on development), so 2.1 and 2.2 wait on it. Queued in COORDINATOR-QUEUE.md.

## 2. Tables page (`src/views/search/SearchIndex.vue`)

- [ ] 2.1 Turn on the bulk actions from `GET /api/bulk-actions` and the job dialog for the selected schema (D-2); "1 job running" link to `/operations` (D-3). Verify: unit test that the bar lists the registry's actions for one schema.
- [ ] 2.2 Turn the mass export on, through the export action as a job (`showMassExport` true, `:676`). Verify: same unit test file.
- [ ] 2.3 `tests/e2e/ci/tables-bulk-jobs.spec.ts`: select forty, Set properties, read the preview with skips, commit, watch progress, download the outcome; select all matching and export.
- [x] 2.4 `searchInFiles` on; `lib/Service/Object/ContentSearchHandler.php` adds `@self.matchedFile` (name only) for a chunk-entered row (D-4), unit test beside `ContentSearchHandlerTest` asserting the name is there and no chunk text. `tests/e2e/ci/tables-search-in-files.spec.ts`: a word only in an attached text file is found with the switch on and not with it off.
  > Backend half built: `ContentSearchHandler` sets `@self.matchedFile` (the file name only) on a row that entered through a file chunk (`ObjectEntity::setMatchedFile()`, a transient render field), proven by `tests/Unit/Service/Object/ContentSearchMatchedFileTest.php`. Left: turning `searchInFiles` on in `SearchIndex.vue` (waits on 1.1) and the e2e spec.
  > 5 Dec (or-08, live NC 34 + PostgreSQL 16): `searchInFiles` is on (the Tables page shows "Also search inside files"; `handleContentSearch` sends `_content_search`). `tests/e2e/ci/tables-search-in-files.spec.ts` green: the word only in the attached file finds nothing with the switch off, the row with "Found in" the file name with it on, and nothing again once it is off. Row `srch-file-content` set to built.
  > 5 Dec (or-08): the nextcloud-vue half of this task is already in the pinned 2.284.0 (`searchInFiles`, the `content-search` event, "Found in {file}" in `CnDataTable`). `SearchIndex.vue` now passes `searchInFiles` and `handleContentSearch` adds `_content_search=true` from the first page (`SearchIndex.handlers.spec.js`). Left: the e2e spec, in the lane's TESTING pass.

## 3. Close

- [ ] 3.1 `docs/`: "Change many records at once" and "Search inside files".
  > 5 Dec (or-08): "Search inside files" is written (`docs/features/search-and-faceting.md`, "Search inside files on the Tables page"). "Change many records at once" waits on 2.1/2.2 (blocked on nextcloud-vue `index-bulk-edit-and-transitions`).
- [ ] 3.2 `@spec` tags; `openspec validate tables-bulk-jobs-and-file-search --strict`.
- [ ] 3.3 Set rows `rec-bulk` and `srch-file-content` to built once 2.3 and 2.4 pass.
