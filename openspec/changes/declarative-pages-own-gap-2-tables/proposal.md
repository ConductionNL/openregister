# Proposal: declarative-pages-own-gap-2-tables

## Why

The page `tables` on `/tables` is still a routed `type: "custom"` entry that renders `SearchIndex` (1,803 lines). It was split out of `declarative-pages-own-gap-2` (story ConductionNL/openregister#21666) into story ConductionNL/openregister#23585, because that change held two pages and was too large for one session. The shared pieces this page was waiting on are now in `@conduction/nextcloud-vue` `development`: `CnIndexSourcePage` (an `index` page with `config.sourcePicker: true` draws the register and schema picker and keeps the pick in the address), the `gallery` view mode of CnIndexPage, and the saved-view presentation dialog.

## What changes

1. `src/manifest.json`: `tables` becomes `type: "index"` with `config.sourcePicker: true`, its view modes (table, cards, board, calendar, tree, map, gallery) and its row and mass actions declared as config, each with the rights check it has today.
2. `SearchIndex.vue` is deleted, or reduced to a registered widget the page mounts for a function the shared page cannot declare. Its CSS and its specs go with it, and the component registry drops the entry.
3. `@conduction/nextcloud-vue` is raised to a release that carries `CnIndexSourcePage` when the pinned one does not.

## Out of scope

The `files` page (done in `declarative-pages-own-gap-2`). Other `type: "custom"` pages.

## Impact

- `src/manifest.json`, `src/views/search/SearchIndex.vue` and its specs, the component registry, `package.json`.
- The spec `openregister-app-manifest`: the requirement added by `declarative-pages-own-gap-2` already names this page; this change adds the tables-only scenarios below.
