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
