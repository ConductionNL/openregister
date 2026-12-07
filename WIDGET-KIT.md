# One page builder for every widget builder (Ruben, 7 Dec 2026)

Ruben: "all widget builders (launchpad, buildiq and portaliq) should reuse the same modals and the same way of building a page."

## What exists today (measured 7 Dec on development)

| app | page/grid editor | add-widget modal | widget settings | other |
|---|---|---|---|---|
| launchpad | `src/views/Views.vue` on `CnDashboardGrid` | `src/modals/WidgetPickerModal.vue` (board LpChooseWidget) | `CnWidgetStyleEditorModal`, `TileEditor`, `CnWidgetEditCog` | `RemoveWidgetDialog`, `WidgetMovePanel`, `RoleLayoutDefaultEditorDialog` |
| buildiq | `src/components/page-editor/GridPageEditor.vue` (+ Dashboard/Index/Detail/... page editors) | `BlockLibraryPanel.vue`, `WidgetPlacementPanel.vue` | `fields/WidgetBuilder.vue`, `schema-editor/WidgetEditor.vue` | `SaveBlockDialog`, `BlockRemapDialog` |
| portaliq | `src/editor/PageGridEditor.vue`, `SiteEditMode.vue`, `views/PageLayoutDesigner.vue` | own | own | `PublishPageDialog`, `PageHistoryDialog`; site widgets `src/site/widgets/nl*` |

Three editors, three pickers, three settings flows, over the same nextcloud-vue widgets (`Cn*Widget` + `Cn*WidgetForm`).

## Target

One kit in nextcloud-vue, used by all three apps, drawn from the boards on design-system (the boards are the UI canon; amend the spec to the board):

1. `CnPageEditor`: edit mode over `CnDashboardGrid`/`CnPageRenderer`: place, move, resize, remove (with the one remove dialog), undo, save, the same toolbar.
2. `CnWidgetPickerModal`: the add-widget modal (launchpad's LpChooseWidget board is the starting point), fed by a widget registry; each app registers its own widgets (portaliq's `nl*` site widgets, buildiq's blocks) with category, icon, description and default size.
3. `CnWidgetSettingsModal`: one settings modal that renders the widget's own `Cn*WidgetForm` plus the shared style tab (`CnWidgetStyleEditorModal` folds into it).
4. Shared dialogs: remove widget, save as block/template, publish, history, reset to the role/default layout, each a `Cn*Dialog` an app can switch on.
5. The page as manifest config: a page is the same JSON (layout + widget instances + settings) in all three apps, so a launchpad dashboard, a buildiq app page and a portaliq site page can be moved between them.

App-specific parts stay in the app only as configuration (which widgets are registered, which dialogs are on, where the page is stored), not as their own modals or editors (Ruben 11 Oct: pages are manifest config over abstract, configurable nc-vue widgets; shared components grow).

## How

- One openspec change in hydra `openspec/changes/` (cross-app), plus one adoption change per app; nextcloud-vue PRs go through the coordinator's merge queue (MERGE PLEASE nextcloud-vue#N), app PRs into development as usual.
- Order: the kit in nextcloud-vue first (picker, settings modal, editor, dialogs, registry), behind the existing components so nothing breaks; then launchpad (closest to the target), then buildiq, then portaliq; delete each app's own editor, picker and dialogs once it uses the kit.
- Board comparison per screen; every new component gets vitest specs and a Playwright test on each app that uses it (COVERAGE-LANE.md rules).
- Never break a stored page: a migration reads each app's existing page format into the shared JSON, with a dry run.

## One plan with lane PG (Ruben, 7 Dec 2026)
The picker follows the spec `openspec/changes/shared-widget-gallery` in nextcloud-vue (#3247, merged): `CnWidgetPicker`, `CnWidgetDropOutline`, `CnWidgetMiniature`, the registry gallery fields and `widgetCatalogue()`, plus `CnBuildiqSquare`. There is one picker, not two: nextcloud-vue#3246 is aligned to that spec. Lane PG (session apps-extra-74) owns the launchpad and portaliq adoption of the picker; widget-kit-1 owns the page editor, the settings modal, the shared dialogs, the one page JSON and the buildiq adoption. Lease every component and app change first.

## One plan with lane PG (Ruben, 7 Dec 2026)
The picker follows the spec `openspec/changes/shared-widget-gallery` in nextcloud-vue (#3247, merged): `CnWidgetPicker`, `CnWidgetDropOutline`, `CnWidgetMiniature`, the registry gallery fields and `widgetCatalogue()`, plus `CnBuildiqSquare`. There is one picker, not two: nextcloud-vue#3246 is aligned to that spec. Lane PG (session apps-extra-74) owns the launchpad and portaliq adoption of the picker; widget-kit-1 owns the page editor, the settings modal, the shared dialogs, the one page JSON and the buildiq adoption. Lease every component and app change first.
