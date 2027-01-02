# Proposal: declarative-pages-own-gap-2

## Why

Ruben decided on 29 Dec 2026 that every page in every Conduction app becomes manifest config over shared nc-vue page types. Two OpenRegister pages are still routed as `type: "custom"`:

- `tables` on `/tables` renders `SearchIndex` (1,803 lines). It already builds on CnIndexPage, CnObjectCalendar and CnObjectKanban, but it chooses its own register and schema, switches between table, cards, calendar and kanban, and carries its own row and mass actions.
- `files` on `/files` renders `FilesIndex` (737 lines). It hand-rolls NcAppContent and NcAppSidebar around the list of extracted files, with a retry for failed extractions and an error view.

Both page types already exist in nc-vue: `search` mounts CnSearchPage and `files` mounts CnFilesPage (`src/components/CnPageRenderer/pageTypes.js`, `app-manifest-v2.schema.json`). What is missing is what these two pages do and the shared types do not.

## What changes

1. **nc-vue, CnIndexPage:** the register and schema picker (`config.sourcePicker`), a gallery view mode, and a saved view opening in the presentation it was saved with. CnIndexPage already has the other view modes and declared bulk actions, so the tables page becomes an `index` page, not a `search` page (design.md, gap 2). Each action keeps the rights check it has today.
2. **nc-vue, CnFilesPage:** the extraction columns (status, extracted at, chunks, entities, risk level), a retry action for a failed extraction, the extraction error view, and a file sidebar.
3. **OpenRegister:** `tables` becomes `type: "search"` and `files` becomes `type: "files"` in `src/manifest.json`. `SearchIndex.vue` and `FilesIndex.vue`, their CSS and their registry entries are deleted, or reduced to a registered widget the page mounts.

## Out of scope

Other `type: "custom"` pages. Editors for these page types.

## Impact

- `src/manifest.json`, `src/views/search/SearchIndex.vue`, `src/views/files/FilesIndex.vue` and the component registry in OpenRegister.
- CnIndexPage and CnFilesPage in nextcloud-vue (PRs into `development`).
- The spec `openregister-app-manifest` gains the requirement below. REQ-OR-MAN-003 says every OR page is `type: "custom"`. These two pages become the first exceptions, because their data is served by the shared object and file APIs that the shared types read.
