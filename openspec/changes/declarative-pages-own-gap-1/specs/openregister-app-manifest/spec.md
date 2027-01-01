## ADDED Requirements

### Requirement: The objects and organisations pages are declared index pages

The `objects` and `organisation` pages SHALL be declared in `src/manifest.json` as `index` pages, and SHALL NOT be `type: "custom"` pages with their own component. Every function either page offered SHALL stay reachable on the same route with the same rights check.

#### Scenario: The objects page takes its register and schema from the address
- **GIVEN** the page `objects` on `/objects/:register?/:schema?`
- **WHEN** it loads with a register and schema in the address
- **THEN** the manifest declares it as `index` with `register: "@route.register"` and `schema: "@route.schema"`, and it lists that schema's objects
- **AND** the registry has no `ObjectsIndex` page component
- @e2e tests/e2e/ci/objects-and-organisation-pages.spec.ts

#### Scenario: The objects page asks for a register and schema
- **GIVEN** the page `objects`
- **WHEN** it loads on `/objects` with no register or schema in the address
- **THEN** a register and schema picker shows in place of the list
- **AND** choosing a schema opens `/objects/<register>/<schema>`
- @e2e tests/e2e/spec-coverage/core-list-pages.spec.ts (opens /objects with no register or schema and asserts the picker renders; choosing a schema is nextcloud-vue's picker, not asserted here)

#### Scenario: Another schema in the address lists that schema
- **GIVEN** the objects page open on one register and schema
- **WHEN** the address changes to another schema
- **THEN** the list reloads with that schema's columns and objects, not the previous ones
- @e2e tests/e2e/ci/objects-and-organisation-pages.spec.ts

#### Scenario: An object row can be locked and unlocked from the list
- **GIVEN** the objects page listing a register and schema
- **WHEN** a row is not locked
- **THEN** its row actions offer Lock, which opens the lock dialog for that object
- **AND** on a locked row they offer Unlock instead, which unlocks the object and says whether it worked
- @e2e tests/e2e/ci/objects-and-organisation-pages.spec.ts

#### Scenario: A row opens the object's detail page
- **GIVEN** the objects page listing a register and schema
- **WHEN** a row is clicked
- **THEN** the `objectDetail` page opens on `/objects/<register>/<schema>/<id>`
- @e2e tests/e2e/ci/objects-and-organisation-pages.spec.ts

#### Scenario: The organisations page is an index with quota and status columns
- **GIVEN** the page `organisation` on `/organisation`
- **WHEN** it loads
- **THEN** the manifest declares it as `index` over the organisations source, with a `status` column drawn by the built-in `badge` cell widget and a `quota` column drawn by a cell widget OpenRegister registers
- **AND** switching the active organisation is a row action, and the active organisation shows in the page's `below-header` slot
- **AND** the registry has no `OrganisationsIndex` page component
- @e2e tests/e2e/ci/objects-and-organisation-pages.spec.ts

#### Scenario: A record the reader may not see shows the shared not-found state
- **GIVEN** an object or organisation id that does not exist, or that the reader may not see
- **WHEN** its detail page loads
- **THEN** the shared not-found state renders
- @e2e tests/e2e/ci/objects-and-organisation-pages.spec.ts
