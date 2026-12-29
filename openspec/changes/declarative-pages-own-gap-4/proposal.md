# Master entities is manifest config over an index page with a detail panel

## Why

Ruben decided on 29 Dec 2026 that every page in every Conduction app becomes manifest config over shared nc-vue widgets. The `masterEntities` page on `/master-entities` is still a routed `type: "custom"` page. Its component, `MasterEntitiesIndex`, draws its own table, sort bar and side panel inside `NcAppContent`, so it does not share the fleet's header, actions and empty states.

The fleet audit names one gap: an index detail panel for the row a reader picks. nextcloud-vue has since shipped it. An index page declares `config.splitView` (`enabled`, `breakpoint`, `paneWidth`) and `config.rowRoute`, naming a detail page. Picking a row then mounts that detail page's component beside the list, and below the breakpoint it mounts instead of the list. The detail page may be `type: "custom"`. So this change needs no new panel in nc-vue.

What the page does still need is something the shared index page lacks: a register and schema chosen at runtime. Master entities lists whichever survivorship-enabled register and schema the steward picks. #21665 builds that piece for `/objects` ("index with register/schema chosen at runtime"), and this page reuses it. This change therefore waits on that part of #21665.

## What changes

- **OpenRegister manifest.** `masterEntities` becomes `type: "index"` on the same route and title. Its register and schema come from the runtime selection #21665 adds. It has `qualityScore` and `qualityStatus` columns, sorted worst first by default, with best first available. It sets `splitView.enabled`, and its `rowRoute` names a new detail page `masterEntity` on `/master-entities/:id` that mounts `GoldenRecordDetail`.
- **Removal.** `MasterEntitiesIndex.vue` and its CSS are deleted. Its `registry.js` entry and its part of `qualityPages.dom.golden.spec.js` go with it, replaced by a manifest assertion and a test of `GoldenRecordDetail` as the pane's component.

## What does not change

- The data. The list reads the same object-list endpoint as before, now through the index page's object store instead of `qualityStore`. The panel still calls `fetchGoldenRecord` with the selected register, schema and id.
- The rights check. The page reads the same object-list endpoint, with the same RBAC, as it does today.
- The behaviour in `mdm-frontend`: the quality columns, provenance per attribute, the panel not being a modal, and the explicit message when provenance is missing.

## Out of scope

The other `type: "custom"` pages from the same audit, which are covered by #21665, #21666 and #21667.
