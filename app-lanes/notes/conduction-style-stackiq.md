# conduction-style-stackiq: findings so far (cc-8, 15 Dec 2026 ~21:50Z)

Page: stackiq `/modules`, manifest page `Modules` (type custom, component `src/views/FacetedCatalogIndexView.vue`, ~1000 lines). Board: audit/design-2026-12-15/conduction/stackiq/board-SkApplications.png.

Why it looks different from the board:
- The view draws its OWN header (`h2.faceted-catalog-index__title` + description) and its own toolbar row (icon-only Saved views NcActions, tertiary "Find duplicates" link, an Actions NcActions for the legacy import, an Export NcActions) ABOVE an embedded `CnIndexPage` that gets `:title` but not `showTitle`, so CnIndexPage's CnPageHeader is visually hidden.
- nextcloud-vue CnIndexPage already carries the board header: `showTitle` + `headerButtons` (`[{action:'export'|'add'|'save-view'|'actions-menu'|<headerActions id>, label, variant, icon, items}]`, see the prop docblock in src/components/CnIndexPage/CnIndexPage.vue on development). With header buttons shown, the actions bar drops its own Views/Actions menus.

Plan (one PR to stackiq main):
1. Remove the view's own `__header` and `__toolbar`; pass `showTitle`, `description` and `headerButtons` to CnIndexPage: "Downloaden" (export menu csv/xlsx, secondary), "Acties" (`actions-menu` with the legacy import, find duplicates, save view, saved views), Add (primary, or EntryWizardAction through `#header-actions`). Keep data-testids `find-duplicates`, `catalog-actions`, `legacy-import-open` (tests/vitest/facetedCatalogFindDuplicates.spec.js, tests/e2e/spec-coverage/record-reconciliation.spec.ts, tests/e2e/docs/screenshots.spec.ts:709 shoots `.faceted-catalog-index__header`).
2. Check that the installed @conduction/nextcloud-vue (^2.312.0-dev.116) has `headerButtons` with `run`/headerActions support; the custom entries (find duplicates href, legacy import modal) may need `headerActions` entries with `type: 'link'` / an emit.
3. GEMMA filter panel with five empty selects and the floating "Default Organisation" badge: needs a render to diagnose (not visible from code).
4. Render before/after: needs a Nextcloud stack with stackiq + openregister (accounts/WORKER.md 'No Nextcloud in this environment?', cov-lane.md stack recipe).

## jc-7, 2026-12-15T22:10:45Z
Done in stackiq#2773 (plan steps 1-2): own header and toolbar removed, CnIndexPage showTitle + description + headerButtons [Download = headerAction stackiq-export-xlsx, actions-menu] + headerActions (save view, saved views, find duplicates href, legacy import, csv/xlsx). Locked nextcloud-vue 2.312.2 has all of it. Left: (a) CnIndexPage has no left-pane slot, so the header sits in the list column right of CnFacetSidebar; a full-width header needs a nextcloud-vue slot; (b) plan step 3 (empty GEMMA selects, org badge) needs a render.
