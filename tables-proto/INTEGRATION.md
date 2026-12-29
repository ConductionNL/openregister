# proto/integration

Every prototype whose insight note says `STATE: done` (on the state branch, tables-proto/insights/) merged into one branch from `proto/base`, for the case-management and asset-management screencasts (ConductionNL/.github#1335). Updated 2026-12-29 by dd-1 at fork head f4930901.

## Merged

- `proto/3420-json-column`
- `proto/3422-data-widget-rows-listing`
- `proto/3424-rows-benchmark`
- `proto/3426-image-video-widgets`
- `proto/3428-container-widget`
- `proto/3429-data-widget-on-store`
- `proto/3429-rows-store`
- `proto/3434-detail-form-design`
- `proto/3440-row-locks`
- `proto/3442-contact-column`
- `proto/3443-application-settings`
- `proto/3444-group-visibility`
- `proto/3445-object-table-card-grid`
- `proto/3449-settings-page`
- `proto/3450-manifest-export`
- `proto/3451-manifest-import`
- `proto/3452-manifest-rows`
- `proto/3453-visibility-editor`
- `proto/3457-app-templates`
- `proto/3459-buildiq-manifest`
- `proto/3461-application-app-zip`

## Not merged yet

Each conflicts with prototypes already merged. Most conflicts are two prototypes adding to the same list (widget registry, routes, the app version in info.xml, openapi.json); those are resolved one branch at a time, with the generated openapi.json and TypeScript types regenerated rather than merged by hand.

- `proto/3420-json-schema`: conflicts in composer.lock
- `proto/3421-file-column`: conflicts in appinfo/info.xml appinfo/routes.php lib/Constants/ColumnType.php lib/Controller/ApiColumnsController.php lib/Db/Column.php lib/Helper/ColumnsHelper.php openapi.json src/modules/main/partials/ColumnFormComponent.vue src/modules/main/partials/ColumnTypeSelection.vue src/modules/modals/CreateColumn.vue src/modules/modals/EditColumn.vue src/shared/components/ncTable/mixins/columnHandler.js src/shared/components/ncTable/mixins/columnParser.js src/shared/components/ncTable/partials/TableCell.js src/types/openapi/openapi.ts
- `proto/3425-divider-widget`: conflicts in lib/ResponseDefinitions.php lib/Service/GridWidgetTypes.php openapi.json playwright/e2e/context-grid-pages.spec.ts src/modules/grid/GridWidget.vue src/modules/grid/widgetRegistry.js src/types/openapi/openapi.ts tests/unit/Controller/ContextPageControllerTest.php tests/unit/Service/GridWidgetTypesTest.php
- `proto/3427-link-widgets`: conflicts in appinfo/info.xml lib/Controller/ContextPageController.php lib/ResponseDefinitions.php lib/Service/GridWidgetTypes.php openapi.json src/modules/grid/SchemaForm.vue src/modules/grid/widgetRegistry.js src/types/openapi/openapi.ts tests/unit/Controller/ContextPageControllerTest.php tests/unit/Service/ContextServiceTest.php
- `proto/3429-table-view-on-store`: conflicts in src/store/data.js
- `proto/3430-table-view-server-paging`: conflicts in src/store/data.js
- `proto/3431-stat-widgets`: conflicts in lib/Controller/RowOCSController.php lib/ResponseDefinitions.php lib/Service/GridWidgetTypes.php openapi.json src/modules/grid/GridWidget.vue src/modules/grid/SchemaForm.vue src/modules/grid/widgetRegistry.js src/types/openapi/openapi.ts tests/unit/Controller/ContextPageControllerTest.php tests/unit/Controller/RowOCSControllerTest.php tests/unit/Service/ContextPagesRoundTripTest.php tests/unit/Service/ContextServiceTest.php
- `proto/3433-page-filter`: conflicts in lib/Controller/RowOCSController.php lib/ResponseDefinitions.php lib/Service/ContextService.php lib/Service/GridWidgetTypes.php lib/Service/PageService.php openapi.json src/modules/grid/GridWidget.vue src/modules/grid/SchemaForm.vue src/modules/grid/widgetRegistry.js src/types/openapi/openapi.ts tests/unit/Controller/ContextPageControllerTest.php tests/unit/Controller/RowOCSControllerTest.php tests/unit/Service/ContextPagesRoundTripTest.php tests/unit/Service/ContextServiceTest.php tests/unit/Service/MenuServiceTest.php tests/unit/Service/PageServiceTest.php
- `proto/3435-detail-page`: conflicts in appinfo/info.xml lib/Db/Page.php lib/Service/GridWidgetTypes.php lib/Service/PageService.php src/modules/grid/GridPage.vue src/modules/grid/gridLayout.js src/modules/grid/widgetRegistry.js src/modules/grid/widgets/DataWidget.vue src/modules/modals/AddWidget.vue src/modules/modals/ContextPageForm.vue src/pages/Context.vue tests/unit/Controller/ContextPageControllerTest.php tests/unit/Db/ContextMapperTest.php tests/unit/Service/ContextServiceTest.php
- `proto/3438-public-form`: conflicts in appinfo/info.xml lib/Db/Page.php lib/Service/GridWidgetTypes.php lib/Service/PageService.php openapi.json src/modules/grid/GridPage.vue src/modules/grid/gridLayout.js src/modules/grid/widgetRegistry.js src/modules/grid/widgets/DataWidget.vue src/modules/modals/AddWidget.vue src/modules/modals/ContextPageForm.vue src/pages/Context.vue src/store/store.js src/types/openapi/openapi.ts tests/unit/Controller/ContextPageControllerTest.php tests/unit/Db/ContextMapperTest.php tests/unit/Service/ContextServiceTest.php tests/unit/Service/MenuServiceTest.php tests/unit/Service/PageServiceTest.php
- `proto/3439-row-audit-trail`: conflicts in appinfo/info.xml lib/Controller/RowOCSController.php lib/ResponseDefinitions.php openapi.json src/types/openapi/openapi.ts tests/unit/Controller/RowOCSControllerTest.php
- `proto/3441-calendar-item-column`: conflicts in lib/Controller/ApiColumnsController.php lib/Controller/RowOCSController.php lib/Db/Column.php lib/ResponseDefinitions.php lib/Service/RowObjectSerializer.php openapi.json src/modules/main/partials/ColumnFormComponent.vue src/modules/main/partials/ColumnTypeSelection.vue src/modules/modals/CreateColumn.vue src/modules/modals/EditColumn.vue src/shared/components/ncTable/mixins/columnHandler.js src/shared/components/ncTable/mixins/columnParser.js src/shared/components/ncTable/partials/TableCell.js src/types/openapi/openapi.ts tests/unit/Controller/RowOCSControllerTest.php tests/unit/Service/RowObjectInputConverterTest.php tests/unit/Service/RowObjectSerializerTest.php tests/unit/Service/RowRelationExtenderDatabaseTest.php tests/unit/Service/RowServiceObjectShapeTest.php
- `proto/3446-map-widget`: conflicts in lib/Service/GridWidgetTypes.php package-lock.json package.json src/modules/grid/GridWidget.vue src/modules/grid/widgetRegistry.js tests/unit/Controller/ContextPageControllerTest.php tests/unit/Service/ContextServiceTest.php tests/unit/Service/GridWidgetTypesTest.php
- `proto/3447-related-rows`: conflicts in lib/Controller/RowOCSController.php lib/Service/GridWidgetTypes.php openapi.json package-lock.json package.json src/modules/grid/GridWidget.vue src/modules/grid/widgetRegistry.js src/types/openapi/openapi.ts tests/unit/Controller/ContextPageControllerTest.php tests/unit/Controller/RowOCSControllerTest.php tests/unit/Service/ContextServiceTest.php tests/unit/Service/GridWidgetTypesTest.php
- `proto/3448-detail-audit-lock`: conflicts in appinfo/info.xml lib/Db/Page.php lib/Migration/Version3000Date20261218110000.php lib/Service/PageService.php src/modules/grid/GridPage.vue src/modules/grid/gridLayout.js src/modules/grid/widgets/DataWidget.vue src/modules/modals/ContextPageForm.vue src/pages/Context.vue tests/unit/Db/ContextMapperTest.php tests/unit/Service/ContextServiceTest.php
- `proto/3455-sidebar-editor`: conflicts in appinfo/info.xml lib/Db/Page.php lib/Migration/Version3000Date20261218110000.php lib/Service/PageService.php src/modules/grid/GridPage.vue src/modules/grid/gridLayout.js src/modules/grid/widgets/DataWidget.vue src/modules/modals/ContextPageForm.vue src/pages/Context.vue tests/unit/Db/ContextMapperTest.php tests/unit/Service/ContextServiceTest.php
- `proto/3458-application-zip`: conflicts in appinfo/info.xml appinfo/routes.php lib/Constants/ColumnType.php lib/Controller/ApiColumnsController.php lib/Controller/ManifestController.php lib/Db/Column.php lib/Helper/ColumnsHelper.php openapi.json src/modules/main/partials/ColumnFormComponent.vue src/modules/main/partials/ColumnTypeSelection.vue src/modules/modals/CreateColumn.vue src/modules/modals/EditColumn.vue src/shared/components/ncTable/mixins/columnHandler.js src/shared/components/ncTable/mixins/columnParser.js src/shared/components/ncTable/partials/TableCell.js src/types/openapi/openapi.ts tests/unit/Controller/ManifestControllerTest.php
- `proto/3465-rename-context-to-application`: conflicts in appinfo/info.xml lib/Controller/ContextController.php lib/Db/Application.php lib/Db/ApplicationNodeRelation.php lib/Listener/UserDeletedListener.php lib/Service/ApplicationService.php lib/UserMigration/TablesMigrator.php tests/unit/Db/ContextMapperTest.php tests/unit/Listener/UserDeletedListenerTest.php tests/unit/Migration/FixApplicationNodesWithoutPermissionsTest.php tests/unit/Service/ContextPagesRoundTripTest.php tests/unit/Service/MenuServiceLockTest.php tests/unit/Service/MenuServiceTest.php tests/unit/Service/MenuServiceWritesTest.php tests/unit/Service/WidgetServiceTest.php tests/unit/TablesMigratorTest.php
- `proto/3466-application-routes`: conflicts in appinfo/info.xml appinfo/routes.php lib/Controller/ContextController.php lib/Controller/ContextPageController.php lib/Db/Application.php lib/Db/ApplicationNodeRelation.php lib/Listener/UserDeletedListener.php lib/Service/ApplicationService.php lib/UserMigration/TablesMigrator.php openapi.json src/types/openapi/openapi.ts tests/unit/Db/ContextMapperTest.php tests/unit/Listener/UserDeletedListenerTest.php tests/unit/Migration/FixApplicationNodesWithoutPermissionsTest.php tests/unit/Service/ContextPagesRoundTripTest.php tests/unit/Service/MenuServiceLockTest.php tests/unit/Service/MenuServiceTest.php tests/unit/Service/MenuServiceWritesTest.php tests/unit/Service/WidgetServiceTest.php tests/unit/TablesMigratorTest.php
- `proto/3470-data-adapter-utilities`: conflicts in cypress/component/DataWidget.cy.js lib/ResponseDefinitions.php lib/Service/GridWidgetTypes.php openapi.json src/modules/grid/GridWidget.vue src/modules/grid/widgets/DataWidget.vue src/modules/modals/AddWidget.vue src/types/openapi/openapi.ts tests/unit/Controller/ContextPageControllerTest.php tests/unit/Service/ContextServiceTest.php tests/unit/Service/GridWidgetTypesTest.php
- `proto/3470-save-schema`: conflicts in cypress/component/DataWidget.cy.js lib/ResponseDefinitions.php lib/Service/GridWidgetTypes.php openapi.json src/modules/grid/GridWidget.vue src/modules/grid/widgets/DataWidget.vue src/modules/modals/AddWidget.vue src/types/openapi/openapi.ts tests/unit/Controller/ContextPageControllerTest.php tests/unit/Service/ContextServiceTest.php tests/unit/Service/GridWidgetTypesTest.php
- `proto/3473-stages`: conflicts in lib/ResponseDefinitions.php lib/Service/GridWidgetTypes.php openapi.json src/modules/grid/GridWidget.vue src/modules/grid/widgetRegistry.js src/modules/modals/AddWidget.vue src/types/openapi/openapi.ts
- `proto/3473-week-strip`: conflicts in lib/ResponseDefinitions.php lib/Service/GridWidgetTypes.php openapi.json src/modules/grid/GridWidget.vue src/modules/grid/widgetRegistry.js src/modules/modals/AddWidget.vue src/types/openapi/openapi.ts
- `proto/3479-widget-form-helpers`: conflicts in lib/Db/Widget.php lib/ResponseDefinitions.php lib/Service/WidgetService.php openapi.json src/modules/grid/GridPage.vue src/modules/grid/GridWidget.vue src/modules/grid/SchemaForm.vue src/modules/grid/gridLayout.js src/modules/modals/AddWidget.vue src/types/openapi/openapi.ts tests/unit/Service/ContextPagesRoundTripTest.php

## Tests

Run with tables-proto/tools/unit-bootstrap.php (state branch) pointed at the checkout, adding `OCA\Tables\Tests\Unit\ => tests/unit/` to its prefixes. GridWidgetTypesTest and ContextPageControllerTest pass on this head; RowOCSControllerTest passes apart from its ten tests that need `\OC`. openapi.json and src/types/openapi were merged by git where they did not conflict and have not been regenerated (the openapi-extractor vendor-bin does not install as root here); regenerate them before relying on them. Tests that extend Nextcloud's `Test\TestCase` or need `\OC` (ContextServiceTest, PermissionsServiceTest) need a server checkout and are not run in this sandbox. `npm run build` has not been run on the branch yet.

## Example applications

Not built yet: the case-management and asset-management applications come once the detail page, public form, stages and file column prototypes are in.
