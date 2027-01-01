# Tasks: declarative-pages-own-gap-1

- [x] 1.1 Write this OpenSpec change.
- [x] 1.2 nc-vue: register and schema chosen at runtime on the index page (`@route.<param>` remount and source picker), ConductionNL/nextcloud-vue#3799 into `development`.
- [x] 1.3 nc-vue organisation columns: nothing to build. App cell widgets (`cellWidgets`), the built-in `badge` and registry-filled `below-header` slots already exist.
- [x] 1.4 `objects`: declare as index on `/objects/:register?/:schema?` with `@route` register and schema; `objectDetail` as its detail page.
- [x] 1.5 `organisation`: register a quota cell widget and an active-organisation banner, and declare the page as index over the organisations source with `status` (`badge`) and `quota` columns, the switch as a row action and the banner in `below-header`.
- [ ] 1.6 Delete `ObjectsIndex`, `OrganisationsIndex` and their CSS, or reduce them to the widget a page mounts; update registry entries and specs.
- [x] 1.7 Tests: manifest assertions for both pages, unit tests for the new widgets, a Playwright check per page (`tests/e2e/ci/objects-and-organisation-pages.spec.ts`, every scenario tagged `@e2e`). Screenshots are not attached: this session cannot upload images to the PR.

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

## State after rc-7's run (1 Jan 2027)

- main merged in; `@conduction/nextcloud-vue` bumped to 2.313.0-dev.56, which carries nextcloud-vue#3799 (register and schema from the address, with the picker) and #3801 (`isActive` on organisation rows).
- 1.4 done: `objects` is an index page on `/objects/:register?/:schema?` with `@route` register and schema and `rowRoute: "objectDetail"`. The objects list's Lock and Unlock became row actions (`lockObject`, `unlockObject` in `src/objectRowActions.js`, shown by `@self.locked`), with unit tests and manifest assertions. Search, paging, add, edit and delete come from the index page itself.
- 1.6, objects half: `ObjectsIndex.vue`, its spec and its registry entry were removed here, then restored for the PR split below; the follow-up branch deletes them again. `ObjectsList.vue` and `ObjectDetails.vue` are now unrouted. Before deleting them, check each `ObjectDetails` function (lock banner, follow, relations, tasks, translation, PDF, handoffs, file drop, upload) against the `objectDetail` page and its sidebar, and name any gap as its own story.
- Found outside this story: the lock dialog (`src/modals/object/LockObject.vue`) calls `objectStore.lockObject(id, process, duration)`, but the library's lifecycle plugin takes `(type, objectId, options)`; opened as #23463.

First pass of the `ObjectDetails` audit (rc-7, same run, not yet verified on the stack). Its tabs and actions are: Data, Metadata, Files, Audit trails, Relations (Uses, Used by, Referenced by), Syncs, Shares, Access links, Drafts, Tasks, Contacts, Emails, Events, Deck, Runs, Integrations, Translate, Lock, Unlock, Edit, Delete. On the `objectDetail` page, these likely come from the library: the sidebar's registry tabs (files, audit trail, tasks, notes, tags, contacts, email, calendar, deck), the related-objects widget, the metadata action, the lock banner (`subscribe`) and the flow-runs body widget. Check on the stack whether Syncs, Shares, Access links, Drafts and Translate are reachable there. Each one that is not needs its own story before `ObjectDetails.vue` is deleted.

Screenshots: the stack serves the converted pages (`/organisation` shows the banner, Status and Quota; `/objects` shows the picker), but the app's setup dialog still covers them. It did not go away after setting `setup_completed_version` with occ. Dismiss it in the Playwright session before taking the PR screenshots.

Checked on the stack (rc-7, same run). `/objects/4/8` lists the objects, and a row's menu offers Lock, Edit, Copy and Delete, with Unlock hidden on an unlocked row. A row opens `objectDetail`, which has Follow, Edit, the Data and Related widgets, and sidebar tabs including Files, Notes, Tags, Tasks, Audit trail, Version history, Shares, Contacts and Emails. Its Actions menu has only Refresh, Documentation, Request a feature and Report a bug. These `ObjectDetails` functions are not reachable on `objectDetail` yet: Lock and Unlock on the page itself, Delete, Syncs, Access links, Drafts and Translate. Each needs a story, or a page action over the handlers in `src/objectRowActions.js`, before `ObjectDetails.vue` is deleted.

The banner on `/organisation` showed the active organisation's name in white on its light background. It now uses `--color-primary-light-text`. The same bug is in the old view on main.

Reverted the `objectDetail` Lock and Unlock header actions in the same run. `CnActionButtons` hands the page's record to the dispatcher only for `type: "object-op"` actions (`recordObjectOpContext`), so a named-handler header action gets no `item`, and the lock dialog opened with no object. That also explains the `{name}` above. The options are a nextcloud-vue story that passes the record as `item` to named handlers on a detail page, or an `object-op` for lock and unlock if the library has one. Check the dispatcher's object-op list first.

## Gap check for ObjectDetails (rc-7, 1 Jan 2027, second run)

`objectDetail` today declares `register`, `schema`, `sidebar: true` and one body widget (`object-flow-runs`); it has no header actions. `ObjectDetails.vue` (2,696 lines, unrouted) still carries these functions, each to be checked against the library's detail page and sidebar before the file is deleted:

- Lock banner and Unlock (`lockInfo`, `lockNotice`, `unlockRecord`): needs the record passed to named header actions on a detail page (nextcloud-vue), see the correction comment on #21665.
- Follow and mark unread (`followToggle`, `loadFollowContext`, `markUnread`, `unreadBadges`).
- Handoffs (`loadHandoffs`, `executeHandoff`, `runHandoff`).
- Translation (`openTranslate`, `saveTranslations`, `loadTranslationFacts`).
- PDF export (`exportPdf`).
- Open task count (`countOpenTasks`).
- Live updates (`subscribeLive` and its helpers).
- Files, audit trail and relations tabs (`getFiles`, `getAuditTrails`, relations paging): expected to be covered by `CnObjectSidebar`; verify.

Next: confirm each against the sidebar and the detail page in a browser on the reference stack, open one story per real gap under the declarative-pages epic, then delete `ObjectsList.vue` and `ObjectDetails.vue` with their specs.

## Split for review (rc-7, 1 Jan 2027, third run)

The branch was above the 2,000-line PR limit, so it ships in two PRs. This PR (feature/21665/declarative-pages-own-gap-1) carries the organisation and objects pages, their widgets and row actions. `OrganisationsIndex.vue` and `ObjectsIndex.vue` are back on this branch, still registered but routed nowhere, so this PR stays reviewable. The follow-up PR (feature/21665/remove-replaced-index-views, from this branch) deletes both again with their specs, snapshots and registry entries; it is a pure deletion. `ObjectsList.vue` and `ObjectDetails.vue` go in a third PR after the gap stories listed above.

## Scenario tests (rc-5, 1 Jan 2027)

Every scenario of the delta spec now carries an `@e2e` line: the picker points at the Playwright check in `core-list-pages.spec.ts`, the rest are reasoned excludes that name the jest test that asserts them. Two have no test of the runtime behaviour yet (the reload when the address changes schema, and the not-found state); the excludes say so. Task 1.7 stays open for a Playwright check of the organisation pages and the screenshots.

Superseded the same day (rc-7): `tests/e2e/ci/objects-and-organisation-pages.spec.ts` now checks the runtime behaviour of every scenario except the picker, including the schema switch and the not-found state, and all seven tests pass on a reference stack. Those scenarios point at it in place of the excludes. Task 1.7 is ticked above.
