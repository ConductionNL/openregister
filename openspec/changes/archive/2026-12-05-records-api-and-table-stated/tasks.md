# Tasks: records-api-and-table-stated

The behaviour is built; these tasks tie the code to the requirements and add the checks that keep it true.

## 1. Tags

- [x] 1.1 Add `@spec openspec/changes/records-api-and-table-stated/specs/objects-crud/spec.md#REQ-RAT-001` to `ObjectsController::index()`, `show()`, `create()`, `update()`, `patch()` and `destroy()` in `lib/Controller/ObjectsController.php`.
- [x] 1.2 Add `#REQ-RAT-002` to `handleSort()` in `src/views/search/SearchIndex.vue` and to the column chooser in `src/sidebars/search/SearchSideBar.vue` (`setSearchVisibleColumns`).

## 2. Checks

- [x] 2.1 Add a folder to the Newman collection under `tests/integration/` that creates a schema, then runs list, create, read, replace, patch and delete on it, plus a 403 on delete for a caller without the right (REQ-RAT-001).
      > 2026-12-05 (or-01): `tests/integration/openregister-records-api.postman_collection.json`, folder `Records API (REQ-RAT-001)`, a collection of its own so it runs without the CRUD collection's organisation and multitenancy setup. It creates a caller, a schema (`delete: [admin]`; an action a schema does not list is open to everyone) and a register, then create, list, read, replace (drops the value it does not carry), patch (keeps the rest), a 403 on delete by the caller with the record still there, delete and a 404 after it, and cleans up. Run on a sandbox Nextcloud 34 on PostgreSQL 16 with OpenRegister main: 15 requests, 23 assertions, 0 failed. Note for whoever adds a second caller to a collection: the administrator's session cookie wins over a request's basic auth, so the collection clears the cookie jar around the caller's request.
- [x] 2.2 `tests/e2e/ci/records-table.spec.ts`: sort on a header twice across two pages, pick columns in the sidebar and reload (REQ-RAT-002). If the column choice does not survive a reload, store it per schema in the object store's persisted state and fix it in the same PR.
      > 2026-11-13: it did not survive (the library's `setSearchVisibleColumns` keeps it in memory only). Fixed: `src/sidebars/search/searchColumnMemory.js` keeps the choice per schema in the browser and `SearchSideBar` restores it when the schema is opened; jest specs `searchColumnMemory.spec.js` and `SearchSideBar.columnMemory.spec.js`. The e2e spec itself is still to write, so the task stays open.
      > 2026-12-05 (or-01): the spec is written. Thirty records over two pages of twenty: Nummer sorts ascending, then descending (`aria-sort`), and page 2 continues at Paal 10; picking Naam and Nummer in the Columns tab leaves Wijk out, and a reload keeps that. Run on a sandbox Nextcloud 34 on PostgreSQL 16: 2 passed.

## 3. Matrix

- [x] 3.1 When the tasks are done, archive this change into `objects-crud` and `zoeken-filteren` and repoint `api-rest` and `rec-table` in `openspec/parity/capabilities.json` to the main spec requirement.
      > 2026-12-05 (or-01): archived with the OpenSpec CLI (delta specs merged into `objects-crud` and `zoeken-filteren`), `api-rest` and `rec-table` repointed to `openspec/specs/...`.
