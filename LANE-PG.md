> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane PG: portal pages on the shared widget gallery (build, Opus; Ruben approved 7 Dec 2026)

Read first: the specs (merged on development) and the boards (design-system main):
- nextcloud-vue `openspec/changes/shared-widget-gallery`, launchpad `openspec/changes/adopt-shared-widget-gallery`, portaliq `openspec/changes/pages-on-shared-widget-gallery` and `mijn-pages-on-grid`; each change's tasks.md is your work list, in its order;
- boards portaliq/PtSitePage, PtSiteEditMode, PtSiteWidgetGallery, PtSiteDragWidget, PtSiteConfigureWidget, PtSiteEditStates and kvk/PtHomeEdit on identity.conduction.nl/screens (sources in design-system screens-src/). The boards are the UI canon: where the spec and a board differ, the board wins and you amend the spec.

Ruben's decisions (do not reopen them):
- Both page models move onto the shared grid.
- launchpad's gallery becomes shared `CnWidgetPicker`. A click selects a card; 'Widget toevoegen' or a double click places it at the first free spot; a drag places it at the drop.
- `CnAddWidgetModal` configures widgets.
- Edit mode opens in place from the buildiq button in the header's utility row.
- Login-only widgets are greyed on public pages.
- Mijn pages are edited by the page-editor groups.
- Visitors stay GridStack-free and pixel-identical. Custom portal domains cannot edit (REQ-PIE-009).

Order (each step lands as small PRs, one concern each, with tests):
1. **nextcloud-vue:** `CnWidgetPicker` and the drop outline/miniature, the catalogue helper, and `CnBuildiqSquare` in the public entry.
   - **nextcloud-vue development is NEVER merged by you.** Open the PR, verify it (unit tests, lint, build), then write `NEEDS-COORDINATOR MERGE PLEASE nextcloud-vue#<n>`. The coordinator routes it through apps-extra-1b's merge queue, which also cuts the -dev release.
   - Wait for the release before steps 2-4 depend on it, and pin the released version.
2. **launchpad:** adopt `CnWidgetPicker`; every current behaviour and Playwright journey unchanged.
3. **portaliq site pages:**
   - the gallery and modal replace `WidgetPalettePanel` and the inspector;
   - the public widgets are registered in the shared registry (`public: true`, real forms);
   - the buildiq square replaces 'Deze pagina bewerken'.
4. **portaliq Mijn pages:** `portalPageGrid`, conversion per page, the `mijn*` registry widgets, in-place editing with a preview account, and writes checked against the page-editor groups.

Verify each step the way BUILD-BRIEF.md says (the diff check while building, the full suite once before push). For UI steps, also screenshot against the board on a runner (workspace-demo image or measure workflows; the KvK and Zuiddrecht demos have portals). Keep Zuiddrecht's and KvK's live pages pixel-identical for visitors.

After portaliq merges, check that css/site-theme.css braces and comments still balance. Merge your own verified portaliq and launchpad PRs ([skip ci]); NEEDS-COORDINATOR if refused. Generic code, named by what it does. Never add Co-Authored-By or Signed-off-by. Kill processes by PID only. The Lease rule applies. When all four steps are merged and verified, write a short summary line, then DONE as the LAST line.

## ONE PLAN with lane widget-kit-1 (Ruben, 7 Dec 2026, decision on openregister sig-pipeline/state). This section OVERRIDES the order above where they conflict.
apps-extra-1b's lane **widget-kit-1** builds in the same area (brief `WIDGET-KIT.md` on branch `sig-pipeline/state` of ConductionNL/openregister). Ruben ruled ONE plan:
- **widget-kit-1 owns:**
  - the picker in nextcloud-vue: it aligns nextcloud-vue#3246 to the spec #3247 (`CnWidgetPicker`, `CnWidgetDropOutline`, `CnWidgetMiniature`, the registry gallery fields, `widgetCatalogue()`, `CnBuildiqSquare`);
  - `CnPageEditor`, `CnWidgetSettingsModal`, the shared dialogs and the one page JSON;
  - the buildiq adoption.
- **PG (you) owns:**
  - the launchpad adoption of the picker;
  - the portaliq adoption of the picker (site pages: the picker replaces `WidgetPalettePanel`);
  - registering portaliq's public widgets in the shared registry (`public: true`, real forms);
  - the portaliq Mijn pages on the grid.
- **So: do NOT build a picker, a settings modal, a page editor or a page JSON of your own in nextcloud-vue.**
  - Wait for widget-kit-1's components, released as a -dev version, and adopt them.
  - Where portaliq needs a settings modal, use the one widget-kit-1 ships (`CnWidgetSettingsModal`, or `CnAddWidgetModal` until then).
  - For the Mijn grid, store the page in widget-kit-1's one page JSON once it exists.
  - If a nextcloud-vue change is genuinely yours (say, a registry field portaliq needs), lease it first (below) and say so on sig-pipeline/state.

**Lease protocol (mandatory, before ANY nextcloud-vue component or app change):**
1. `git clone -q --depth 1 --single-branch --branch sig-pipeline/state https://github.com/ConductionNL/openregister ~/s`. Read `WIDGET-KIT.md` and `ls ~/s/leases`.
2. If a lease for that component or change exists and has not expired, skip it.
3. Otherwise write `~/s/leases/pg-<topic>.lease` with the lines `holder=lane-PG-<run time>`, `started=<UTC ISO>`, `expires_epoch=<epoch +2h>` and `expires=<UTC ISO +2h>`. Commit `lease: pg-<topic> [skip ci]` and push (on a refused push: pull --rebase, check again, push).
4. Renew it while you work. Delete it when the change is merged or dropped.

**nextcloud-vue merges and releases:** write `MERGE PLEASE nextcloud-vue#<n>` and `RELEASE PLEASE nextcloud-vue` lines in `COORDINATOR-QUEUE.md` on sig-pipeline/state (the laptop coordinator apps-extra-1b dispatches them). Also write NEEDS-COORDINATOR in your own log here, so this coordinator sees it.

**Your first run:**
1. Read WIDGET-KIT.md and the leases.
2. Check the state of nextcloud-vue#3246.
3. Lease and start **portaliq's public-widget registration** (the nl* NL Design widgets, site blocks, intake, form and report into the shared registry with `public: true` and real `Cn*WidgetForm` forms). It does not depend on the picker landing, and nobody else owns it.
4. Then the launchpad and portaliq picker adoption, once #3246 is merged and released.
