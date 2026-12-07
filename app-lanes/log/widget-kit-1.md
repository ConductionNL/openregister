# widget-kit-1 log (WIDGET-KIT.md)
- 2026-12-07T13:31:41Z PHASE 1 BUILD
- 2026-12-07T13:31:41Z START widget-kit-spec branch app-lane/widget-kit-1/widget-kit-hydra
- 2026-12-07T13:34:27Z PR hydra#824 shared-page-editor-kit (MERGE PLEASE queued)
- 2026-12-07T13:34:27Z START kit-picker branch app-lane/widget-kit-1/widget-kit-nextcloud-vue (catalog, CnWidgetPickerModal, CnRemoveWidgetDialog, cnPage v1)
- 2026-12-07T13:39:41Z PR nextcloud-vue#3246 kit part 1 (picker, remove dialog, catalog, cnPage v1) MERGE PLEASE queued; tasks 1.1-1.4 of hydra shared-page-editor-kit
- 2026-12-07T13:42:56Z nextcloud-vue#3246 grew: picker sections/detail/preview/drag/Enter hook, remove dialog superset of launchpad's (children, Remove with N tiles)
- 2026-12-07T13:42:56Z START launchpad-remove-dialog branch app-lane/widget-kit-1/widget-kit-launchpad (Views.vue uses CnRemoveWidgetDialog, own dialog deleted, e2e ids updated). WAITS: nextcloud-vue#3246 merged + next -dev, then npm i @conduction/nextcloud-vue@dev, vitest, e2e remove-widget-asks-first, PR, merge
- 2026-12-07T13:46:31Z PR launchpad#3767 (remove dialog -> CnRemoveWidgetDialog): vitest 539 green against a local build of nextcloud-vue#3246; NOT merged, waits for #3246 in @dev + lockfile bump + e2e remove-widget-asks-first
- 2026-12-07T13:46:31Z NOTE launchpad development: npm ci fails, package-lock out of sync (@noble/hashes 2.5.0 missing) after dependabot #3001
