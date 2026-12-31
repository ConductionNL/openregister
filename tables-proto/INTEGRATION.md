# proto/integration

Every prototype whose insight note says `STATE: done` (on the state branch, tables-proto/insights/) merged into one branch from `proto/base`, for the case-management and asset-management screencasts (ConductionNL/.github#1335). Updated 2026-12-29 by dd-1 at fork head 82940bfb.

## Merged

- `proto/3420-json-column`
- `proto/3420-json-schema`
- `proto/3421-file-column`
- `proto/3422-data-widget-rows-listing`
- `proto/3424-rows-benchmark`
- `proto/3425-divider-widget`
- `proto/3426-image-video-widgets`
- `proto/3427-link-widgets`
- `proto/3428-container-widget`
- `proto/3429-data-widget-on-store`
- `proto/3429-rows-store`
- `proto/3429-table-view-on-store`
- `proto/3430-table-view-server-paging`
- `proto/3431-stat-widgets`
- `proto/3432-chart-widgets` (whole as of 2cb51c26; before that only through 3433, which was built on it)
- `proto/3433-page-filter`
- `proto/3434-detail-form-design`
- `proto/3435-detail-page`
- `proto/3438-public-form`
- `proto/3439-row-audit-trail`
- `proto/3440-row-locks`
- `proto/3441-calendar-item-column`
- `proto/3442-contact-column`
- `proto/3443-application-settings`
- `proto/3444-group-visibility`
- `proto/3445-object-table-card-grid`
- `proto/3446-map-widget` (through 3447)
- `proto/3447-related-rows`
- `proto/3448-detail-audit-lock`
- `proto/3449-settings-page`
- `proto/3450-manifest-export`
- `proto/3451-manifest-import`
- `proto/3452-manifest-rows`
- `proto/3453-visibility-editor`
- `proto/3455-sidebar-editor`
- `proto/3457-app-templates`
- `proto/3458-application-zip`
- `proto/3459-buildiq-manifest`
- `proto/3461-application-app-zip`
- `proto/3470-data-adapter-utilities` (AddWidget ported to useWidgetForm, keeping groups, source columns and the row guard)
- `proto/3470-save-schema`
- `proto/3473-stages`

## Not merged yet

Conflict lists taken at fork head 339108e3 (3433 merged since, at c93edadf) with `git merge-tree`.

- `proto/3465-rename-context-to-application`: merged at fdfeb812 (dd-1, 29 Dec). The merged prototypes got 3465's rename first (6a360e3a; the app's `Application` class is imported as `AppInfo` where both are used; migrations dated before Version3000Date20261218000000 keep `tables_contexts_*`, and their tests rename the tables back through `tests/unit/Database/PreRenameApplicationTables.php`), then 3465 was merged keeping a later prototype's line wherever 3465 only renamed it; version 3.0.0-dev.20. A fresh dev.19 install upgraded to it renames all seven tables and keeps their rows.
- `proto/3466-application-routes`: merged at ed80ba9b (dd-1, 29 Dec). Its `api/2/applications` twins cover the routes 3466 knew; routes added by later prototypes (detail and form pages, manifest, templates, widget sources, sidebar, page filter, menu, settings, preferences, form shares, app package) got their `api/2/applications` twins at cfe127bf (bb-8, 30 Dec), with openapi.json and the TypeScript types regenerated. `ApplicationRouteAliasesTest` now checks every controller that has context routes (28 attribute routes, plus every routes.php entry); before this its routes.php check failed on the manifest routes.
- `proto/3479-widget-form-helpers`: merged at 2c345a4b (dd-1, 29 Dec). The two filter shapes stay apart: the stat widgets keep the flat `filter` setting (`[{field, operator, value}]`), and 3479's filter groups (`[[{columnId, operator, value}]]`) became a setting kind of their own, `filterGroups`, which no widget type uses yet. The stages widget's column select stays, so 3479's `ColumnPicker` is left out (its widget-sources routes stay; the filter editor uses them), and a column id stays a positive integer, refused as a digit string. Widgets answer both `groups` and `style`.
- `proto/3473-week-strip`: left out on purpose. Its insight covers the stages part only; the week strip declares a server type and has no widget to show it.

### Re-merge of 30 Dec (bb-7, fork head 1891b87c)

Prototype branches that got commits after their merge, checked with the compare API against `proto/integration`:

- Merged again: `proto/3433-page-filter` (kept integration's two filter tests beside its new size test), `proto/3442-contact-column`, `proto/3431-stat-widgets` (its test change was already in), `proto/3455-sidebar-editor` (kept integration's `form` key in PageTest), `proto/3448-detail-audit-lock` (kept integration's fuller activity value text and the Sidebar button).
- Not yet, because they conflict with the rename and later work on this branch: `proto/3438-public-form` (RowOCSController, storing column defaults on create), `proto/3441-calendar-item-column` (CalendarItemService), `proto/3453-visibility-editor` (about 40 files), `proto/3466-application-routes` and `proto/3457-app-templates` (openapi, routes). Other done prototypes are 2 to 21 commits ahead as well; the next run takes them one by one.

The whole PHP unit suite passed on Nextcloud 35 with SQLite at f64758f7 (3,689 tests), and `npm run build` passes at 6fd551e7.

### Re-merge of 30 Dec, second pass (bb-7, fork head 63832b1e)

Every done prototype branch checked against `proto/integration` at 2e50f944. Most of the commits they had gained since their merge were already on this branch in another form, so each merge was checked for what it actually adds beyond screenshots, and a merge that would only duplicate code (a second `inTableOrder`, a second `scrollToTop` block, a repeated constructor argument, a second `leaflet` entry) keeps this branch's files.

- Merged, adding nothing beyond screenshots and notes: `proto/3434-detail-form-design`, `proto/3420-json-schema`, `proto/3438-public-form` (the column defaults were already in), `proto/3466-application-routes` (the contexts deprecation was already in), `proto/3457-app-templates`, `proto/3450-manifest-export`, `proto/3445-object-table-card-grid`, `proto/3470-data-adapter-utilities`, `proto/3453-visibility-editor`, `proto/3458-application-zip`, `proto/3435-detail-page`, `proto/3470-save-schema`, `proto/3459-buildiq-manifest`, `proto/3479-widget-form-helpers`, `proto/3449-settings-page`, `proto/3440-row-locks`, `proto/3446-map-widget`, `proto/3452-manifest-rows`, `proto/3430-table-view-server-paging`, `proto/3439-row-audit-trail`.
- Merged with new work: `proto/3441-calendar-item-column` (any RFC 5545 UID, pickers named by their column), `proto/3464-application-upgrade-repair` (the upgrade test of an application made on Tables 2.5.0, with its workflow), `proto/3421-file-column` (wider toast selector), `proto/3420-json-column` (the row update description names data keyed by column id), `proto/3447-related-rows` (related rows are written through the ordinary row update: RelationCellService and the PUT and DELETE `rows/{rowId}/relations/{columnId}` routes are gone, openapi regenerated), `proto/3473-stages` (a stages widget takes only a selection column of its source, a row moves by its stage, the manifest carries the stage column by technical name; PageService takes ViewMapper and ApplicationService ColumnMapper as their last arguments).
- Still to merge, each with real work not on this branch: `proto/3456-page-list` (21 commits, about 26 files), `proto/3471-grid-pages` (14), `proto/3427-manifest-links` (conflicts in the manifest schema, ManifestService, ManifestImportService and their tests, and GridWidgetTypesTest). `proto/3473-timeline` has no done insight and stays out with the week strip.
- Merged at 63832b1e: `proto/3463-generated-app-shell` (the generated app's own address and page title, its app menu entry, keyboard-reachable page tabs, named table search fields, a pagination row that wraps at 360 px), without conflicts.
- Merged at 52524d94: `proto/3444-group-visibility`, which carries `proto/3427-link-widgets` (a link whose target is gone is kept as `broken: true` instead of emptied, so the page still saves; a member gets no link to a page limited to other groups). git paired 3444's changed tests with unrelated tests of this branch, so the four tests whose behaviour changed were taken from 3444 and adapted to the rename.

Found and fixed while merging: `Version3000Date20261228000000` (from 3464) runs after the rename but named the `tables_contexts_*` tables, so an upgrade failed on it; it now uses the `tables_applications_*` names (767e9920). At 767e9920's parent the whole PHP unit suite on Nextcloud 35 with SQLite and the scoped vendor build ran 3,708 tests with that one error, which the fix clears. At 52524d94 the whole suite passes (3,715 tests) and `npm run build` passes.

## Tests

Run with tables-proto/tools/unit-bootstrap.php (state branch) pointed at the checkout, adding `OCA\Tables\Tests\Unit\ => tests/unit/` to its prefixes. At c93edadf these pass: PageFilterServiceTest, and at 339108e3 and since: GridWidgetTypesTest, ContextPageControllerTest, PageServiceTest, AggregateServiceTest, RowLockServiceTest, RowAuditServiceTest, CellChangesTest, PageSidebarServiceTest, PageSidebarTest, PublicFormServiceTest, FormConfigTest, FormPageShareControllerTest, PublicRowOCSControllerPageShareTest, FileBusinessTest, MapTileServiceTest, RelationCellServiceTest, ManifestControllerTest, ApplicationArchiveServiceTest, ApplicationArchiveLayoutTest, ColumnServiceAuditLogTest and ColumnServiceCreatePermissionTest. RowOCSControllerTest passes apart from its ten tests that need `\OC`. Tests that extend Nextcloud's `Test\TestCase` or need `\OC` (ContextServiceTest, ContextPagesRoundTripTest, ContextMapperTest, PageTest, the repair-step tests) need a server checkout and are not run in this sandbox; ColumnServiceJsonSchemaTest and ApplicationTemplateServiceTest need the scoped vendor build (php-scoper). `npm run build` passes at every merge commit from db45b41e on.

Whole suite at 47ab6a0f, file by file, without the files that extend `Test\TestCase` (161 files): every file passes except tests that need `\OC` (AppPackageControllerTest, MenuControllerTest, PublicSharePageControllerTest, LegacyRowMapperTest, UuidBackfillOnSqliteTest), tests that need the scoped vendor build (Symfony Uid, Opis JSON Schema, PhpSpreadsheet: RowSleeveTest, FederationProviderTest, SelectionOptionUuidTest, JsonBusinessTest, JsonSchemaCheckTest, ColumnServiceJsonSchemaTest, ImportServiceAuditLogTest, ImportServiceUpsertRowTest, ManifestServiceTest, RowServiceUuidTest, TableServiceAuditLogTest, ViewServiceAuditLogTest). At 11de6ee5 the three tests that built PageService, ImportService and RowService with too few arguments are fixed: PageServiceGroupsTest and RowServiceUpdateAliasTest pass (and at 82940bfb PermissionMiddlewareTest, whose ContextPageController lacked the permission and sidebar services), and ImportServiceInlineStringTest now needs only the scoped vendor build.

openapi.json and src/types/openapi are regenerated with the openapi extractor from 48680e9b on (`cd vendor-bin/openapi-extractor && composer install`, then `vendor-bin/openapi-extractor/vendor/bin/generate-spec` and `npm run typescript:generate`), which replaced the earlier hand-merged unions.

## Migrations

Two pairs of prototypes created a migration with the same class name. The first one merged keeps the name; the later one moved: the detail page's `node_rel_id` to Version3000Date20261229100000 and the file cell table to Version3000Date20261229110000. Both keep their idempotent checks. The app version is 3.0.0-dev.19.

From c93edadf the aggregate service takes the column service, a row query resolver and the user manager (from 3432), and the stat and chart widgets share AGGREGATE_WIDGET_TYPES in the registry.

## Known gap

On a detail page the data widget narrows the server page it read to the open row, so a row past the first page of its table does not show there yet.

## Example applications

Started at 5fe787b (bb-8, 30 Dec) in the shipped templates `templates/applications/case-management` and `asset-management`. Cases gain Documents (file), Parties (contact) and Department (groups); assets gain Photo (file, images only), Documents (file) and Category (selection). Both open on a Home page: a header, a stat widget (number of cases, total asset value) and the case list or the asset cards, with a menu to Home and the tables. Columns, pages and menus validate against the manifest schema; the import itself is not run yet (ApplicationTemplateServiceTest needs the scoped vendor build).

At 6883c55 (bb-8, 30 Dec) the manifest format carries detail and form pages: a detail or form page names its table under `source`, a form page lists its steps under `form` with columns by technical name; export writes them, import creates them (ManifestServiceTest, ManifestImportServiceTest). Each template gained a detail page (Case, Asset: a data widget on the row) and a three-step form (New case, New asset) in the menu; all three templates validate against the schema.

Then (bb-8, 30 Dec, up to e0a9f0f): a case type lists its cases and a location its assets (`relatedrows`; `relationField` is a technical name, so it needs no remap); Home charts cases per status and asset value per category; the case Home counts open cases only (selection option ids stay as the template writes them on import, so the filter `status is-not-equal 3` needs no remap). The live import on the sandbox Nextcloud 35 creates both applications and exports them again with every page, form, related-rows and chart widget (examples/case-management.manifest.json, examples/asset-management.manifest.json). It found one defect, fixed: the schema allowed hyphens in page slugs, which the page service refuses.

**The scoped vendor build runs in this sandbox:** `COMPOSER_ALLOW_SUPERUSER=1 composer run-script post-install-cmd` after a `composer install --no-scripts` builds lib/Vendor (php-scoper), and then ApplicationTemplateServiceTest, ManifestServiceTest (all 17) and ApplicationTemplateControllerTest pass. The earlier "needs the scoped vendor build" notes are only a missing step.

Up to a13fd78 (bb-8, 30 Dec): each template's Home fills the application's start page (one Home tab instead of two), the exports in `examples/` were re-taken, and screenshots are in `screenshots/proto-1335/`. Detail pages no longer show as page-bar tabs until a row has opened them (bb-3, tables 2c58996c). The card grid's `imageField` takes a file column too, shown as its preview (bb-3, tables 5c926d30).

From 2cb51c26 (bb-3, 30 Dec): the four commits of `proto/3432-chart-widgets` that were missing are picked onto `proto/integration` (the table of values on NcTable, line and pie charts as plain SVG, the screenshots, the SVG e2e case); one conflict in `ChartWidget.vue`, kept both the page-filter injection and `request` from 3433 and the SVG sizes and `shape`/`pieSlices` from 3432. `npm run build` passes; no component spec covers ChartWidget, and the e2e case was not run (no stack with the app's Playwright config here). Still to list: #3436 and #3437 are fully contained in the head (no commits to carry), #3469, #3477 and #3481 have no branch yet.

From 800c664c (rn-7, 30 Dec, branch `feature/1371/integration-suite`, not merged yet): a data widget reads its page again when a row of its table is created, changed or deleted through the store, so a new row shows on an application's start page without a reload. The whole Playwright suite (205 tests) on Nextcloud 35 with SQLite and two workers: 174 passed, 18 failed; 10 still fail alone. Four come from an application created through the API that answers without `nodes` (context-detail-page, context-form-page), two read `/api/1/tables/undefined/rows` (context-example-walk), two hit SQLite "database is locked" (calendar-item, contact), and detail-page-audit-lock and row-edit's row count are not looked into yet. Details on ConductionNL/.github#1371.

## proto/base merged in (bb-7, 30 Dec 2026, fork head 896124c3)

`proto/base` is in `proto/integration` up to 05d679b0 (#153 aggregation, #162 its proof), so the draft pull request #161 now has `proto/base` as its base again. On top of it the seven branches cc-7 rebuilt on `proto/base` are merged at these heads: `proto/3428-container-widget` (f56e41ab), `proto/3426-image-video-widgets` (f4a6dde2), `proto/3433-page-filter` (065d5e6d, which holds `proto/3432-chart-widgets` bce294a5), `proto/3443-application-settings` (f2d961b3), `proto/3451-manifest-import` (572a035a) and `proto/3438-public-form` (ad0c7619).

What the merges decided:
- Columns: the json and file column endpoints of this branch sit next to the array column endpoint of base. A row update answers 409 for an outdated `@self.updatedAt` and 423 for a row locked by someone else.
- Aggregates read through Robert's AggregationService (the 3432/3433 side). Two things from this branch are kept on it: a sum, average, lowest or highest needs a number column, and a relation group is labelled by its target row.
- Admin settings: both sides added `Settings\Admin`. The paging threshold stays `Admin` (additional section); the public-form switch is `SharingAdmin` (sharing section). Both are registered and each has its own script.
- The slug row routes of base (`api/2/contexts/{slug}/{node}`) got their `api/2/applications/...` twins, as the route rule on this branch asks.
- Base code that still said Context (ContextService, ContextSetting, Context::isDefaultSlug, RowObjectInputConverter::nameOf) now uses the Application names and `Column::objectShapeName()`.

Checks: `npm run build` passes. The PHP unit files that need no database and no server container pass; what fails without a Nextcloud server tree (`Class "OC" not found`, the database test case) was not run here. psalm is clean on the touched controllers and services.

## Integration screenshots (bb-7, 30 Dec 2026, fork head 4ff99c7)

Both example applications were imported from the shipped templates on the sandbox Nextcloud 35 and photographed at 1280 and 360 px: `screenshots/integration/` on `proto/integration`, with a README that maps every need of the use-case table to its files and says what is faked.

- Case management gained a public intake form: a Description and a Reporter's email column and a "Report a case" form page with no user, group or relation column, so it can be shared by link. A logged-out visitor submitted it and the report arrived as a case (ApplicationTemplateServiceTest checks the form's columns are public-safe).
- A card grid never showed a file column's photo: the rows listing gives a file cell as `{id, name, mimetype}` and the card only took a bare id. Fixed in `listWidget.js` (`cardOf.cy.js` +1, passes), and the asset template's cards now name the photo column.
- `examples/*.manifest.json` re-exported from the imported templates (slugs now use underscores, as base's slug rule writes them).
- Still open: access by department is a view filtered on the user's groups, while the application share still reaches the whole Cases table. The open-case count (ConductionNL/.github#1394) is fixed and merged at 4cc6e29f, and Parties shows contacts once the Contacts app is installed (bb-7, 30 Dec).
- Access by department (bf3b038): the case template ships the view "My department's cases" (Department contains @me, sorted by deadline); a member of Permits sees only the permit cases. The application share still reaches the whole table.

## 3427-manifest-links, 3456-page-list and 3471-grid-pages merged (cc-7, 31 Dec 2026, fork head ebc489a6)

- `proto/3427-manifest-links` at 671d8d69: links, column settings and page groups now travel with an application. Export maps a widget's links and column settings first, then writes a stat or chart filter with technical names as before. Import creates every missing page before any widget is saved, so a link may name a later page, and still creates detail, form and settings pages with their source, form and sidebar. Page groups are imported after each page is saved. The schema keeps source, form and sidebar on a page and gains groups. Its tests were adapted to the Application names.
- `proto/3456-page-list` at 9871388d: list pages sit next to form, settings and detail pages in the entity, service, controller and page form (one select: a table for detail and form pages, a table or view for a list page). The list routes got their `api/2/applications` twins. Found and fixed while merging: the list settings migration `Version3000Date20261227210000` named `tables_contexts_page`, so after the 18 December rename it would have skipped without adding `list_settings`; it now names `tables_applications_page`. Deleting a column clears it from forms and from list pages. openapi.json, openapi-full.json and the TypeScript types are regenerated with the extractor.
- Checks: ManifestServiceTest, ManifestImportServiceTest, GridWidgetTypesTest, ManifestControllerTest, ApplicationTemplateServiceTest, ContextPageControllerTest, PageServiceTest, PageServiceGroupsTest, PageListServiceTest, PageListSettingsTest, RepairListPageSettingsTest and ColumnServiceAuditLogTest pass; psalm is clean on the touched classes; `npm run build` passes. Not checked: the list page with the server-paged rows listing of the data widget in a browser (the list page sorts and filters on the client side, the data widget reads one server page at a time).
- `proto/3471-grid-pages` at ebc489a6: a user's own layout of a grid page (drag, resize, hide, reset, also by keyboard), the header's button and background image, small tables in the text widget. Widget settings keep this branch's types: a `file` setting is a Files id, so the header's background image is a file id picked with the existing file field and previewed by id (3471's path picker is not taken over); a header with an image is left out of an application import like the other file widgets. The text widget stays Markdown always (3471's plain/Markdown format setting is not taken over) and takes from 3471 small tables, no link previews and images shown as links. The text, header and settings-form component specs follow these decisions; they were not run here (no Cypress runner). GridWidgetTypesTest and the manifest, page and controller tests pass, eslint is clean, `npm run build` passes.
- `proto/3476-application-shell` at bb8efb4b (fork head 474849a1 after a concurrent screenshot commit): the application shell and menu, row counts in the menu, the missing-apps admin section and the features and roadmap page type. Roadmap sits next to settings, detail, form and list pages; a page update takes a node binding, a form and roadmap settings together. 3476's page renderer renders grid, start, detail and roadmap pages, while settings, form and list pages keep their components in Context.vue. The missing-apps section moved to its own template (`settings-integration-apps.php`) so `settings-admin.php` keeps mounting the public-forms switch. Found and fixed while merging: the list page binding of the scheme import (from 3456) named the node type constants on the Application entity, which psalm reports and which would fail at runtime; and a doubled docblock opener above `createListPage`. ContextServiceTest needs a server tree and was not run.
- The Playwright acceptance paths of #3423: path 1 (d5de6c4f), path 2 with path 4 (e46db873), path 4's screenshots, and path 5 (297c2da1). Path 5 built a second files tab in the detail sidebar; this branch already has one (RowFiles), so path 5's tab is not taken over and its spec reads `data-cy="rowFiles"`. `proto/3423-path-3` sits on an older base whose merge conflicts in 23 files, so its own commits are picked instead: the path 3 spec, the json schema and file types carried in a manifest (e46603d0) and `unique` left out when it is off (0585557a); its file-column schema fix and imported-slug fix were already here in another form. None of the five specs was run here (no Nextcloud stack with the app's Playwright config).
- After the merges (689a4db6): openapi.json gets its `deprecated` marks on the `/api/2/contexts` operations again (`build/openapi-deprecate-context-routes.php`, the step of `composer openapi` the regeneration had left out), ApplicationRouteAliasesTest counts the two new list-page twins, and four ColumnService tests pass the new PageListService.
- Unit suite at 180408c7, file by file: all 253 test files pass. 198 run with tables-proto/tools/unit-bootstrap.php; the 55 that need a server tree run inside the sandbox's Nextcloud 35.0.4 (SQLite) with the server's `tests/` directory fetched sparsely from nextcloud/server at v35.0.4 into /opt/nextcloud-35/tests, a copy of the app in /opt/nextcloud-35/apps/tables and the app enabled (`occ app:enable --force tables`, which also ran every migration: `oc_tables_applications_page` has both `list_settings` and `settings`). Two expectations were fixed on the way (180408c7: a page answers its roadmap `settings`, null on a grid page). `npm run build` passes. Every prototype whose insight says done is merged, except `proto/3473-timeline` and `proto/3473-week-strip`, left out as above.

## Re-merge check (cb-7, 31 Dec 2026, fork head 40d4cde5)

Every `proto/*` branch was checked against `proto/integration` with `git merge-base --is-ancestor`. Every prototype whose insight says `STATE: done` is in, except `proto/3473-timeline` and `proto/3473-week-strip` (left out as above) and `proto/3423-path-3` (its own commits were picked, as above).

- Merged at 40d4cde5: the one later commit of `proto/3432-chart-widgets` (0b8c26a0), so the parts of a chart use the theme's element colours instead of pale background tints. The chart widget itself was already here through `proto/3433-page-filter`. The change is CSS variables only plus its Playwright check; `npm run build` was not run here (no node_modules in this run).
- Still out because their insight says `STATE: partial`: 3437-form-page, 3454-page-actions, 3462-app-package-install-test, 3468-object-links, 3474-location, 3474-page-widgets, 3474-quick-log, 3475-files-page, 3475-more-page-types, 3478-row-tags, and `proto/fix-reader-row-actions-cell` (no insight). `proto/review-map` holds review notes only.
