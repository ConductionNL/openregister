# proto/integration

Every prototype whose insight note says `STATE: done` (on the state branch, tables-proto/insights/) merged into one branch from `proto/base`, for the case-management and asset-management screencasts (ConductionNL/.github#1335). Updated 2026-12-29 by dd-1 at fork head 47ab6a0f.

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
- `proto/3432-chart-widgets` (partial; through 3433, which was built on it)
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
- `proto/3473-stages`

## Not merged yet

Conflict lists taken at fork head 339108e3 (3433 merged since, at c93edadf) with `git merge-tree`.

- `proto/3465-rename-context-to-application`: the rename touches the Application entity, mapper and service, ContextController, ShareService, the user migrator and fourteen unit tests; it needs a real merge with page groups, detail pages and forms, not a union
- `proto/3466-application-routes` (on 3465): the same files plus appinfo/routes.php, ContextPageController and src/store/store.js
- `proto/3470-data-adapter-utilities`: not a union. It moves AddWidget's state into `useWidgetForm` (`form.settings`) and gives the data widget a `settings` prop for `titleField`, while the merged AddWidget keeps groups, the source columns of the stages picker and the row widget guard, and the merged data widget takes `pageSize` and pages through the server. The new `field` setting type and `titleField` themselves are a union. Merging it means porting the groups, source columns and row guard into `useWidgetForm`, and adding `titleField` next to `pageSize`; tried and aborted at c93edadf.
- `proto/3470-save-schema`: the same plus lib/Db/ColumnMapper.php lib/Service/ColumnService.php and two more unit tests
- `proto/3479-widget-form-helpers`: not a union. It defines the `column` and `filter` setting types differently from what is merged: its `filter` is the rows listing's filter groups (`[[{columnId, operator, value}]]`), the stat widgets' `filter` is a flat list of `{field, operator, value}`, and its `column` picker asks the server for the source's columns while the stages widget lists them from AddWidget. It also adds widget styles next to the widget groups (Widget, WidgetService, GridPage, AddWidget). Merging it means choosing one filter shape for every widget that filters (stat widgets and 3479's), then one column picker; tried and aborted at 339108e3.
- `proto/3473-week-strip`: left out on purpose. Its insight covers the stages part only; the week strip declares a server type and has no widget to show it.

## Tests

Run with tables-proto/tools/unit-bootstrap.php (state branch) pointed at the checkout, adding `OCA\Tables\Tests\Unit\ => tests/unit/` to its prefixes. At c93edadf these pass: PageFilterServiceTest, and at 339108e3 and since: GridWidgetTypesTest, ContextPageControllerTest, PageServiceTest, AggregateServiceTest, RowLockServiceTest, RowAuditServiceTest, CellChangesTest, PageSidebarServiceTest, PageSidebarTest, PublicFormServiceTest, FormConfigTest, FormPageShareControllerTest, PublicRowOCSControllerPageShareTest, FileBusinessTest, MapTileServiceTest, RelationCellServiceTest, ManifestControllerTest, ApplicationArchiveServiceTest, ApplicationArchiveLayoutTest, ColumnServiceAuditLogTest and ColumnServiceCreatePermissionTest. RowOCSControllerTest passes apart from its ten tests that need `\OC`. Tests that extend Nextcloud's `Test\TestCase` or need `\OC` (ContextServiceTest, ContextPagesRoundTripTest, ContextMapperTest, PageTest, the repair-step tests) need a server checkout and are not run in this sandbox; ColumnServiceJsonSchemaTest and ApplicationTemplateServiceTest need the scoped vendor build (php-scoper). `npm run build` passes at every merge commit from db45b41e on.

Whole suite at 47ab6a0f, file by file, without the files that extend `Test\TestCase` (161 files): every file passes except tests that need `\OC` (AppPackageControllerTest, MenuControllerTest, PublicSharePageControllerTest, LegacyRowMapperTest, UuidBackfillOnSqliteTest), tests that need the scoped vendor build (Symfony Uid, Opis JSON Schema, PhpSpreadsheet: RowSleeveTest, FederationProviderTest, SelectionOptionUuidTest, JsonBusinessTest, JsonSchemaCheckTest, ColumnServiceJsonSchemaTest, ImportServiceAuditLogTest, ImportServiceUpsertRowTest, ManifestServiceTest, RowServiceUuidTest, TableServiceAuditLogTest, ViewServiceAuditLogTest), and two that build their service with too few arguments: ImportServiceInlineStringTest (ImportService) and RowServiceUpdateAliasTest (RowService). Neither service nor test changed since a5601d08, so those two were already failing before this run's merges; they need their constructor calls updated.

openapi.json and src/types/openapi are regenerated with the openapi extractor from 48680e9b on (`cd vendor-bin/openapi-extractor && composer install`, then `vendor-bin/openapi-extractor/vendor/bin/generate-spec` and `npm run typescript:generate`), which replaced the earlier hand-merged unions.

## Migrations

Two pairs of prototypes created a migration with the same class name. The first one merged keeps the name; the later one moved: the detail page's `node_rel_id` to Version3000Date20261229100000 and the file cell table to Version3000Date20261229110000. Both keep their idempotent checks. The app version is 3.0.0-dev.19.

From c93edadf the aggregate service takes the column service, a row query resolver and the user manager (from 3432), and the stat and chart widgets share AGGREGATE_WIDGET_TYPES in the registry.

## Known gap

On a detail page the data widget narrows the server page it read to the open row, so a row past the first page of its table does not show there yet.

## Example applications

Not built yet. Everything they need from bucket A and the demo items is now merged (detail page, sidebar, lock and activity, form page, stages, stat widgets, file column, related rows, links); the two applications are next.
