# Objects and organisations are manifest config

## Why

Ruben decided on 29 Dec 2026 that every page in every Conduction app becomes manifest config over shared nc-vue widgets. Two OpenRegister pages are still routed `type: "custom"` pages, each with a gap in the shared index page:

- `objects` on `/objects` (`ObjectsIndex`) lists whichever register and schema the reader picks, and a manifest index page took a fixed register and schema.
- `organisation` on `/organisation` (`OrganisationsIndex`) mounts `CnIndexPage` itself so it can fill the `status` and `quota` columns through slots and show the active-organisation banner and switch.

## What changes

- **nc-vue, register and schema at runtime (ConductionNL/nextcloud-vue#3799).** An index page whose `config.register` and `config.schema` are `@route.<param>` sentinels remounts when the address names another pair. When the address names neither, it shows a register and schema picker (`CnRegisterSchemaSelect`) that goes to the page's own route with both params filled in.
- **`objects`** becomes `type: "index"` on `/objects/:register?/:schema?` with `register: "@route.register"` and `schema: "@route.schema"`. `objectDetail` on `/objects/:register/:schema/:id` becomes the `detail` page its rows open.
- **nc-vue, organisation columns (still to build).** The status and quota-percentage cells, and the active-organisation switch, become registered column and row widgets, so the manifest can name them.
- **`organisation`** becomes `type: "index"` over the organisations source with those columns and the switch as a row action. The active-organisation banner sits in the page's below-header slot.
- **Removal.** `ObjectsIndex`, `OrganisationsIndex` and their CSS go, or are reduced to the widget a page mounts. Their registry entries and specs are updated.

## What does not change

Every function both pages offer today stays reachable on the same route, with the same rights check: adding an object, opening an object by its deep link, switching the active organisation, and the quota and status views.

## Out of scope

The other `type: "custom"` pages from the same audit (#21666, #21667, #21668). #21668 reuses the runtime register and schema built here.
