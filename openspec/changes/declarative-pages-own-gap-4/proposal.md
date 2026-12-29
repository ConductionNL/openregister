# Master entities is manifest config over an index page with a detail panel

## Why

Ruben decided on 29 Dec 2026 that every page in every Conduction app becomes manifest config over shared nc-vue widgets. The `masterEntities` page on `/master-entities` is still a routed `type: "custom"` page. Its component, `MasterEntitiesIndex`, draws its own table, sort bar and side panel inside `NcAppContent`, so it does not share the fleet's header, actions and empty states.

The fleet audit names one gap. The shared index page cannot open a detail side panel for the row a reader picks, and the golden-record panel needs exactly that.

## What changes

- **nc-vue (ConductionNL/nextcloud-vue, PR into `development`).** The index page type gets an optional detail panel. A manifest index page may declare `config.detailPanel` with the registered widget to mount and the record fields to pass it. Picking a row opens the panel beside the list, not as a modal. Closing it, or loading a different register or schema, clears the selection. A page without `detailPanel` behaves exactly as it does now.
- **OpenRegister manifest.** `masterEntities` becomes `type: "index"` on the same route and title. It lists the objects of the selected survivorship-enabled register and schema, with `qualityScore` and `qualityStatus` columns, sorted worst first by default, with best first available. Its `detailPanel` mounts `GoldenRecordDetail`, registered as a widget.
- **Removal.** `MasterEntitiesIndex.vue` and its CSS are deleted. Its `registry.js` entry and its part of `qualityPages.dom.golden.spec.js` go with it, replaced by a manifest assertion and a test of the panel widget.

## What does not change

- The data. The list still reads through `qualityStore`, and the panel still calls `fetchGoldenRecord` with the selected register, schema and id.
- The rights check. The page reads the same object-list endpoint, with the same RBAC, as it does today.
- The behaviour in `mdm-frontend`: the quality columns, provenance per attribute, the panel not being a modal, and the explicit message when provenance is missing.

## Out of scope

The other `type: "custom"` pages from the same audit, which are covered by #21665, #21666 and #21667.
