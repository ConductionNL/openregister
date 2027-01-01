## ADDED Requirements

### Requirement: The objects and organisations pages are declared index pages

The `objects` and `organisation` pages SHALL be declared in `src/manifest.json` as `index` pages, and SHALL NOT be `type: "custom"` pages with their own component. Every function either page offered SHALL stay reachable on the same route with the same rights check.

#### Scenario: The objects page takes its register and schema from the address
- **GIVEN** the page `objects` on `/objects/:register?/:schema?`
- **WHEN** it loads with a register and schema in the address
- **THEN** the manifest declares it as `index` with `register: "@route.register"` and `schema: "@route.schema"`, and it lists that schema's objects
- **AND** the registry has no `ObjectsIndex` page component
- @e2e exclude {the manifest declaration is the scenario; asserted by jest:src/manifest.objectDetail.spec.js 'is an index page whose register and schema come from the address', and the registry by jest:src/registry.spec.js 'registers exactly the expected page and widget keys'}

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
- @e2e exclude {the reload on an address change is nextcloud-vue's index page (nextcloud-vue#3799); this repository only declares the @route tokens, asserted by jest:src/manifest.objectDetail.spec.js 'is an index page whose register and schema come from the address'. No Playwright check of the reload exists yet}

#### Scenario: An object row can be locked and unlocked from the list
- **GIVEN** the objects page listing a register and schema
- **WHEN** a row is not locked
- **THEN** its row actions offer Lock, which opens the lock dialog for that object
- **AND** on a locked row they offer Unlock instead, which unlocks the object and says whether it worked
- @e2e exclude {a row action of the shared index; the offer is asserted by jest:src/manifest.objectDetail.spec.js 'offers lock on an unlocked row and unlock on a locked one', the handlers by jest:src/objectRowActions.spec.js 'opens the lock dialog for the row' and 'unlocks the row under its register-schema type and says so'}

#### Scenario: A row opens the object's detail page
- **GIVEN** the objects page listing a register and schema
- **WHEN** a row is clicked
- **THEN** the `objectDetail` page opens on `/objects/<register>/<schema>/<id>`
- @e2e exclude {the row route is manifest config; asserted by jest:src/manifest.objectDetail.spec.js 'is the page a row of the objects index opens (#21665)'}

#### Scenario: The organisations page is an index with quota and status columns
- **GIVEN** the page `organisation` on `/organisation`
- **WHEN** it loads
- **THEN** the manifest declares it as `index` over the organisations source, with a `status` column drawn by the built-in `badge` cell widget and a `quota` column drawn by a cell widget OpenRegister registers
- **AND** switching the active organisation is a row action, and the active organisation shows in the page's `below-header` slot
- **AND** the registry has no `OrganisationsIndex` page component
- @e2e exclude {components with their own contracts; asserted by jest:src/components/organisation/OrganisationQuotaCell.spec.js 'shows the highest share in use from the row itself', jest:src/components/organisation/ActiveOrganisationBanner.spec.js 'names the active organisation and marks the default one', jest:src/organisationRowActions.spec.js 'makes the row active and reloads the app data', and the manifest by jest:src/manifest.documentationUrl.spec.js}

#### Scenario: A record the reader may not see shows the shared not-found state
- **GIVEN** an object or organisation id that does not exist, or that the reader may not see
- **WHEN** its detail page loads
- **THEN** the shared not-found state renders
- @e2e exclude {the not-found state is the shared detail page's (nextcloud-vue); this change declares `notFoundRoute` on the organisation page and a register and schema from the route on `objectDetail`, asserted by jest:src/manifest.objectDetail.spec.js 'is a detail page whose register and schema come from the route'. No Playwright check of the not-found state exists yet}
