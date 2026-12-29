# Tasks: declarative-pages-own-gap-1

- [x] 1.1 Write this OpenSpec change.
- [x] 1.2 nc-vue: register and schema chosen at runtime on the index page (`@route.<param>` remount and source picker), ConductionNL/nextcloud-vue#3799 into `development`.
- [x] 1.3 nc-vue organisation columns: nothing to build. App cell widgets (`cellWidgets`), the built-in `badge` and registry-filled `below-header` slots already exist.
- [ ] 1.4 `objects`: declare as index on `/objects/:register?/:schema?` with `@route` register and schema; `objectDetail` as its detail page.
- [x] 1.5 `organisation`: register a quota cell widget and an active-organisation banner, and declare the page as index over the organisations source with `status` (`badge`) and `quota` columns, the switch as a row action and the banner in `below-header`.
- [ ] 1.6 Delete `ObjectsIndex`, `OrganisationsIndex` and their CSS, or reduce them to the widget a page mounts; update registry entries and specs.
- [ ] 1.7 Tests: manifest assertions for both pages, unit tests for the new widgets, a Playwright check per page; screenshots in the PR.

## Notes for 1.5 (dd-7, 29 Dec 2026)

Built on this branch, with unit tests: `OrganisationQuotaCell` (cell widget `organisationQuota`, handed to CnAppRoot through `src/cellWidgets.js`), `ActiveOrganisationBanner` (for `slots["below-header"]`, not yet in `src/registry.js`, because its spec expects only `kind: "page"` entries), and the row handlers `setActiveOrganisation`, `addUserToOrganisation` and `goToOrganisation` in `src/organisationRowActions.js`, registered in `customComponents.js`.

Points to settle before the manifest entry:
- The `organisations` entity source (nc-vue `indexSources.js`) gives rows with `name`, `status`, `type` and `created`, but no flag for the viewer's active organisation. "Set as active" must hide on the active row (`visibleWhen`), and the active row is highlighted today, so the source needs an `isActive` field. ConductionNL/nextcloud-vue#3801 adds it from the list endpoint's `active`; use `visibleWhen: { field: "isActive", op: "eq", value: false }`.
- The source sets `showAdd: false` and says OpenRegister has no delete for an organisation, yet the page offers "Create organisation" and a delete gated by `canDeleteOrganisation`. Checked: create (`POST /api/organisations`) exists, but delete does not. The store's `DELETE /api/v1/organisations/{uuid}` has no route, so Delete answers 404 on main today; that is #21798. Keep Create as a header action. Leave Delete out of the manifest until #21798 decides.
- Edit and delete are gated per row (`canEditOrganisation`, `canDeleteOrganisation`): map them to `visibleWhen` on a row field, or keep the check in the handler.
- The lifecycle actions (`lifecycleActionsFor`) and the usage section belong to the selected organisation, which suits the organisation detail page (`entitySource: "organisations"` on a `detail` page).

## State after dd-7's run (29 Dec 2026)

`organisation` is declared as an index over the organisations source, with the quota cell widget, the banner in `below-header` (registered as `kind: "widget"`), Create and Add user as header actions, and Set as active, Edit, Go to organisation and Add user as row actions. `OrganisationsIndex` is still registered and unused, and is deleted in 1.6. Before a PR:
- Set as active depends on `isActive` from nextcloud-vue#3801. Until OpenRegister's nc-vue dependency includes it, `isActive` is undefined and the action stays hidden. Bump the dependency first.
- The lifecycle actions and the usage panel need the organisation detail page (`entitySource: "organisations"` on `detail`); today they exist only in the old component.
- The manifest PHP tests (`tests/Unit/Architecture/AppManifestShellTest.php` and its neighbours) have not been run in this sandbox. The full jest suite passes.

## State after dd-7's second run (29 Dec 2026)

The organisation detail page exists: `organisationDetail` on `/organisation/:id`, a `detail` page over the `organisations` entity source, with a Details facts widget and the usage panel as a `type: "custom"` widget filled through the page's `widget-usage` slot. That slot hands the widget the record as `object`, so `OrganisationUsagePanel` takes `object` beside `organisation`, and after a lifecycle action it emits `cn:page:refresh` on `@nextcloud/event-bus` (now a direct dependency, at the version the lock already had), which makes the page re-read the organisation. The index's `rowRoute` opens it. The panel is registered as a `kind: "widget"` entry, and `AppManifestShellTest::testEveryRegistryEntryIsAKindPageEntry` now accepts exactly the two slot widgets; it passes, as do all 11 tests of that class.

Still open: 1.4 (`objects`, waits for nextcloud-vue#3799 in a release), 1.6 (delete `OrganisationsIndex` and `ObjectsIndex`), the nc-vue bump for `isActive` (#3801), Playwright checks and screenshots.

1.6, organisation half (same run): `OrganisationsIndex.vue`, its two spec files and its snapshot are deleted, with its registry entry and its cases in the list-actions and name-cell goldens. The documentation-link spec now checks `organisation` and `organisationDetail` as manifest pages with a `documentationUrl`. The full jest suite passes (943 suites, 11,467 tests). `ObjectsIndex` stays until 1.4.
