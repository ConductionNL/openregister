# Tasks: saved-view-presentation-picker

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 7. -->

## 1. Cross-repo prerequisite

- [x] 1.1 nextcloud-vue ships `CnViewPresentationPicker` (design D-1, D-2) in a minor release, and `CnSaveViewDialog` embeds it. Bump `@conduction/nextcloud-vue` in `package.json` to that release. Verify: the component's own test in nextcloud-vue; `npm run build` here.
      > 5 Dec (or-08): shipped before this pass. The pinned `@conduction/nextcloud-vue` 2.284.0 exports `CnViewPresentationPicker` and its `CnSaveViewDialog` embeds it (read in `dist/esm/components/CnSaveViewDialog/`); nextcloud-vue's `view-presentation-picker` change has all 6 tasks ticked. `npm run build` here is green on it; no bump needed.

## 2. Wiring (REQ-VIEW-PRES-06, REQ-VIEW-PRES-07)

- [x] 2.1 `src/modals/view/EditView.vue`: place `CnViewPresentationPicker` with the view's schema; send `presentation` on save; show a 400 under the named picker (D-4). Verify: `src/modals/view/EditView.spec.js` saves a kanban presentation and renders a refusal.
- [x] 2.2 `src/sidebars/search/SearchSideBar.vue`: the same picker in the save form; `src/store/modules/views.js` sends `presentation` in create and update. Verify: `src/store/modules/views.spec.js` asserts the payload.
      > Built: the search sidebar's save form carries `CnViewPresentationPicker` over the searched schema and sends the chosen `presentation` with the new view (a table by default); a refusal that names a picker path stays in the form under that field and clears on the next choice. The refusal mapping moved to `src/modals/view/presentationErrors.js`, shared with `EditView.vue`. The store already sends `presentation` in create and update; `views.spec.js` asserts both payloads. Tests: `SearchSideBar.saveView.dom.spec.js` (+2: the chosen presentation is saved and reset, a refusal lands under its field).
- [x] 2.3 `src/views/search/SearchIndex.vue`: the header control for the open view (D-3): save on switch for an editor, session-only switch plus "Save as new view" for a reader. Verify: unit test on the switch handler for both cases.
      > Built 5 Dec (or-08): `ViewPresentationSwitch.vue` above the open view (a Presentation button opening `CnViewPresentationPicker` in a dialog). `presentationSwitch.js`: `mayEditView` reads `@self.access` (owner/write/read, then ownership), `switchPresentation` saves through `updateView` for an editor and returns a session presentation for a reader, `newViewFrom` builds the private "Save as new view". `SearchIndex.vue` shows `sessionPresentation` over the view's own and resets it on a view change. The board and the calendar are built on the server, so a reader's switch travels as `_presentation` (JSON) on `GET /api/views/{id}/kanban|calendar`; `ViewService::withSessionPresentation()` validates it as a save would and sets it on an unstored copy. Tests: `presentationSwitch.spec.js` (5), `SearchIndex.handlers.spec.js` (+2), `views.spec.js` (+1), `tests/Unit/Service/ViewServiceSessionPresentationTest.php` (3). One new string, "Save as new view", in all 37 bundles.

## 3. Tests and docs

- [x] 3.1 `tests/e2e/ci/saved-view-presentation-picker.spec.ts`: save a board through the form, see columns; switch to calendar, see dated objects; a refused field stays in the modal; a reader's switch leaves the view unchanged.
      > 5 Dec (or-08, live NC 34 + PostgreSQL 16): 4/4 green. The run also fixed the Presentation button sitting under Nextcloud's navigation toggle (`ViewPresentationSwitch.vue` clears it).
- [x] 3.2 `docs/`: "Show a view as a board or a calendar", with the field rules of D-2.
      > 5 Dec (or-08): `docs/features/views.md`, section "Show a view as a board or a calendar" (the D-2 field table, the editor and reader switch, `_presentation`).
- [x] 3.3 `openspec validate saved-view-presentation-picker --strict`; `@spec` tags on every touched method; set rows `rec-kanban` and `rec-calendar` to built once 3.1 passes.
      > 5 Dec (or-08): rows `rec-kanban` and `rec-calendar` set to built in `openspec/parity/capabilities.json`; `@spec` tags are on the switch, `presentationSwitch.js` and `presentationErrors.js`. Left: the strict validate, the OpenSpec CLI is not installed in this sandbox.
      > 5 Dec (or-11): `openspec validate saved-view-presentation-picker --strict` (OpenSpec 2.3.0) valid, after moving the per-type field list of REQ-VIEW-PRES-06 into its own scenario (the requirement text was over 500 characters).
