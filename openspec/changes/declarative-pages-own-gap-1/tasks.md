# Tasks: declarative-pages-own-gap-1

- [x] 1.1 Write this OpenSpec change.
- [x] 1.2 nc-vue: register and schema chosen at runtime on the index page (`@route.<param>` remount and source picker), ConductionNL/nextcloud-vue#3799 into `development`.
- [x] 1.3 nc-vue organisation columns: nothing to build. App cell widgets (`cellWidgets`), the built-in `badge` and registry-filled `below-header` slots already exist.
- [ ] 1.4 `objects`: declare as index on `/objects/:register?/:schema?` with `@route` register and schema; `objectDetail` as its detail page.
- [ ] 1.5 `organisation`: register a quota cell widget and an active-organisation banner, and declare the page as index over the organisations source with `status` (`badge`) and `quota` columns, the switch as a row action and the banner in `below-header`.
- [ ] 1.6 Delete `ObjectsIndex`, `OrganisationsIndex` and their CSS, or reduce them to the widget a page mounts; update registry entries and specs.
- [ ] 1.7 Tests: manifest assertions for both pages, unit tests for the new widgets, a Playwright check per page; screenshots in the PR.

## Notes for 1.5 (dd-7, 29 Dec 2026)

Built on this branch, with unit tests: `OrganisationQuotaCell` (cell widget `organisationQuota`, handed to CnAppRoot through `src/cellWidgets.js`), `ActiveOrganisationBanner` (for `slots["below-header"]`, not yet in `src/registry.js`, because its spec expects only `kind: "page"` entries), and the row handlers `setActiveOrganisation`, `addUserToOrganisation` and `goToOrganisation` in `src/organisationRowActions.js`, registered in `customComponents.js`.

Points to settle before the manifest entry:
- The `organisations` entity source (nc-vue `indexSources.js`) gives rows with `name`, `status`, `type` and `created`, but no flag for the viewer's active organisation. "Set as active" must hide on the active row (`visibleWhen`), and the active row is highlighted today, so the source needs an `isActive` field or the handler has to refuse the active row.
- The source sets `showAdd: false` and says OpenRegister has no delete for an organisation, yet the page offers "Create organisation" and a delete gated by `canDeleteOrganisation`. Check the API. Keep both as a header action and a row action with handlers (`editOrganisation`, `deleteOrganisation` modals) if they exist, or drop them in the spec if they don't.
- Edit and delete are gated per row (`canEditOrganisation`, `canDeleteOrganisation`): map them to `visibleWhen` on a row field, or keep the check in the handler.
- The lifecycle actions (`lifecycleActionsFor`) and the usage section belong to the selected organisation, which suits the organisation detail page (`entitySource: "organisations"` on a `detail` page).
