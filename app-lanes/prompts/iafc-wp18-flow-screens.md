# Lane iafc-wp18-flow-screens: build the approved flow screens (nextcloud-vue, then OpenRegister, then integriq), 21 Dec 2026

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it.

Ruben approved the redesigned flow boards on 21 Dec: "lets build them, so that we can use them in integriq to make our jira and github sync".

## The canon
ConductionNL/design-system main, PR #1587 (read its body: the build list).
- **Shared parts** in `screens-src/zuiddrecht/`: OrFlowHeader, OrFlowCanvas, OrFlowPalette (now the picker), OrFlowStep, OrFlowRunStep, OrFlowRunSummary and OrFlowTestRunCard.
- **Boards:** OrFlow, OrFlowAddStep, OrFlowDragStep, OrFlowTriggerWebhook, OrFlowList, OrFlowRun and OrFlowTestRun. Their built previews are in `preview/screens/boards/`.

## State
nextcloud-vue branch `feature/flow-full-canvas` (from development at 83e5728d45), head `26c5c2ecc08`, a single WIP commit, lint clean. No CSS, no tests, no PR.

**Built:**
- **`useFlowStore`:**
  - `redo`, `canRedo` and the redo stack;
  - `stepTarget` and `aimStep()`;
  - `insertStep(type, target)` as one undoable change: between two steps through `splitStepEdge`, after a loose step, or at a canvas point.
- **`utils/flowStepList.splitStepEdge`:** keeps the first half's exit and condition. A join takes the source's place.
- **`utils/flowStepKind`.**
- **`CnFlowStepChip`:** aria-hidden.
- **`CnGraphCanvas`:** an `overlay` slot with `boxOf(id)`.
- **`CnFlowStepPickerModal`:**
  - `docked` and `targetText` props: a left panel with context line, search, kinds nav with counts, and a grid of draggable `<button>` cards;
  - click adds at the target, Enter adds the first match, Esc closes;
  - the dim behind it has `pointer-events: none`.
- **`CnFlowDetail` `floating` prop:**
  - the bottom-right cluster;
  - calm nodes: chip, title, one line, status;
  - "+" on every line and after a loose step;
  - drop on a line or the canvas;
  - the empty state;
  - redo keys.

## 22 Dec, evening: the release exists (coordinator)
nextcloud-vue #3643 (development → beta) is merged, and **`@conduction/nextcloud-vue@2.313.0-beta.1` is on npm (dist-tag `beta`)**, with #3640, #3641, #3645 and #3646.
1. In openregister #16650 (`feature/flow-full-canvas`): set the dependency to `2.313.0-beta.1` (package.json + package-lock.json via `npm install @conduction/nextcloud-vue@2.313.0-beta.1`). Remove any tarball or `file:` reference. Merge main in, `npm run build`, `npm run lint`, and the touched jest specs. Mark the PR ready.
2. The same for integriq #5019, if it pins nextcloud-vue. Otherwise just merge main and mark it ready.
3. Write in each PR body which nc-vue version it needs, and that the browser walkthrough from #3646 passed on Nextcloud 35.
The coordinator merges.

## Remaining, in order

### nextcloud-vue (PR to `development`)
1. **CSS for `.cn-flow-detail--floating`:**
   - the cluster card;
   - the round "+", larger and blue as `--target` and while dragging;
   - node text clamped;
   - the dashed empty card;
   - ports hidden on unselected nodes, except on `:focus-within`;
   - `CnFlowCanvasMessages` as dismissible toasts bottom left.
2. **`CnFlowBoard` `layout: 'full'`:**
   - The canvas fills the content area.
   - Header floating top left: breadcrumb, title, state badge, the switch next to the title, and one meta line.
   - Top right: `CnFlowViewSwitch` as the segmented control, the primary Save, and a More menu: Controleren (`store.check`), Testen, Versies, Kopiëren, Exporteren als JSON (the export API), Delen (`CnFlowSharePanel`) and Verwijderen.
   - No palette column.
   - The inspector floats right, only when a step, a dry-run result or a run is open. It is collapsible, with help behind an info toggle and log lines in `<details>`.
   - The notice becomes a toast. The issued webhook key goes into the trigger's panel.
   - Run view: `CnFlowRunSummary` as a compact strip top left, run-step details floating right, the legend in the cluster.
3. **`CnFlowEditorPage`:** render CnFlowBoard for `layout === 'full'`, and document it.
4. **Unit tests:**
   - `splitStepEdge`: line, split and join;
   - `insertStep`: each target kind, plus redo, and redo cleared by a new edit;
   - the picker: click, Enter, a locked card, kinds and counts;
   - "+" aiming, and drops;
   - the keyboard path;
   - the panel only with a selection;
   - toasts.

   Keep the existing CnFlowStepPicker, CnFlowDetail and flowBoard specs green.
5. Docs, Dutch l10n, and openspec change `flow-full-canvas`.
6. `npm run lint` and the jest folders. Open the PR to development. **No version bump, no publish.** Warn if it passes a few thousand lines.

### OpenRegister (PR to main)
7. In `src/manifest.json`, page `flowDetail`:
   - set `config.layout: "full"`;
   - keep `listMode` and `testPayload`;
   - drop `sidebarComponent: "FlowDetailSidebar"`, and delete that view if nothing else uses it.
8. Remove layout that fights the full canvas in `FlowRunDetail.vue`, `FlowOverview.vue` and `flowPage.scss`.
9. The webhook trigger panel as on OrFlowTriggerWebhook, with its security meaning intact:
   - address plus copy;
   - the key shown once, with "Nieuwe sleutel maken";
   - the signature block;
   - a wrong signature answers 404 with no run;
   - the body is the run input;
   - "Uitvoeren als".
10. **Testing before the nc-vue release:**
    - `npm pack` the nc-vue branch;
    - `npm install <tgz> --no-save` in openregister.

    Never commit a `file:` or tarball dependency. The pin (`2.312.0-dev.132`) gets bumped after the release, which the merge train does. Until then the manifest change must not reach users on an older nc-vue: an unknown layout falls back to cards.

### integriq (PR to main)
11. Make every place integriq shows or links flows (package flows, the source webhook flow, embedded views, manifest flow pages) open the shared `flow` page with `layout: "full"`.

### Browser check
12. If you have a Nextcloud, walk through it:
    - add a step by click, by drag and by keyboard;
    - select a step, collapse the panel;
    - switch to Lijst;
    - open a run.

    Compare with the board previews. Otherwise write "browser walkthrough left for the local pass" in the PRs.

## Traps
- **Nodes are `role="button"`,** so the after-"+" goes through the overlay slot and `EdgeLabelRenderer`, and it only renders once the node has been measured.
- **Drop on a line:** it reads `closest('.vue-flow__edge')` and its `data-id`. Verify that format against @vue-flow/core 1.48, or give CnFlowEdge an explicit drop handler.
- **Line ids** (`edgeId:source:target`) are resolved through `store.canvasEdges` and never written back.
- **Conditions** live on the node's `exits`, and the engine follows `edge.fromExit`. Run screens read `outcome`/`flowRunOutcome(run)`, never raw `status`.
- **The old dialog-mode picker** uses `<li @click>`, which is not keyboard-reachable.

## State after cb-8 (2026-12-22T04:53:49Z)
- **nextcloud-vue#3641** (draft → READY queued), branch `feature/flow-full-canvas`, development merged in. Steps 1–6 done: floating CSS, `CnFlowBoard` `layout: 'full'` (floating heading, switch by the title, view switch, Save, More menu with Check / Test / Versions / Copy / Export as JSON / Share / Delete / runs, no palette, inspector only when open with help toggle and folded log, webhook key in the trigger's panel), `useFlowStore.exportFlow()`, `utils/downloadJson`, manifest schema 2.255.0 (`layout: full`), docs, Dutch, openspec change `flow-full-canvas`, tests (flowStepSplit, useFlowStoreInsertStep, CnFlowStepPickerDocked, CnFlowDetailFloating, CnFlowBoardFullLayout, downloadJson). Full jest 26,350 green, lint 0 errors. Drop-on-line verified: @vue-flow/core 1.48.2 puts the raw edge id in the edge group's `data-id`.
- **openregister#16650** (draft), branch `feature/flow-full-canvas` from main: step 7 done (`flowDetail` look board + layout full, FlowDetailSidebar deleted + registry + unit-baseline row). check:manifest passes only on schema 2.255.0, so it stays draft until the nc-vue release and pin bump.
- **integriq#5019** (draft), branch `feature/flow-full-canvas` from main: step 11 done (`FlowDetail` look board + layout full; every flow link already goes through that page). Same schema wait.
- **Left:** step 8 (FlowRunDetail.vue / FlowOverview.vue / flowPage.scss style the separate overview and run pages, not the canvas; judge in a browser before removing anything), step 9 (OrFlowTriggerWebhook panel), step 10 (npm pack test in openregister), step 12 (browser walkthrough). Then RESULTS.md + done.
- cb-8 later (2026-12-22T04:58:20Z): step 10 done. Both openregister#16650 and integriq#5019 were tested against an `npm pack` of the nc-vue branch (`npm run build`, then `npm pack --ignore-scripts`, then `npm install <tgz> --no-save`). check:manifest passes. Full jest in openregister is green (10,634 tests) after one golden snapshot update, pushed as 95e5feff. integriq vitest (3,129) is green.
- **Step 9 scoping (webhook panel):** the key comes from the save response `webhookSecrets` → `store.issuedWebhookSecrets` (useFlowStore.js ~2212), and the board now shows it in the trigger's inspector. The receive route is `POST /api/flows/hooks/{token}[/{path}]` (flowWebhook#receive, routes.php 993-1000). Still missing: a "Nieuwe sleutel maken" action (needs an OR endpoint or a save flag that re-issues; check FlowWebhookController before you build one), the signature block text, "Uitvoeren als", and a test that a wrong signature answers 404 with no run (OR PHP side). Treat it as security work: no suppressions, PHPUnit for the 404 path.
- 2026-12-22T06:27:20Z cb-8: nextcloud-vue#3641 MERGED into development (head c3e25b7cb5, after regenerating the docs partials). openregister#16650 and integriq#5019 now wait on the nc-vue release and pin bump (merge train); then mark them READY.
- 2026-12-22T06:39:34Z cc-8: step 9 done as nextcloud-vue#3642 (to development, non-draft): `CnFlowWebhookPanel` in the full-canvas inspector for `openregister.trigger-webhook` (address + copy, key once, "Nieuwe sleutel maken" = `rotateSecret: true` + save, which the server's existing `FlowWebhookSecrets::stamp/provision` already honours, so no OR endpoint; check headers per authentication method, 404/401 no-run text, run input, Uitvoeren als). The OR 404-no-run path was already under PHPUnit (`FlowWebhookControllerTest`). Left: step 8 and 12 (browser judgement), then RESULTS.md + done once openregister#16650 / integriq#5019 are READY after the nc-vue release.
- 2026-12-22T10:00:47Z cb-8: steps 8 and 12 walked in a real Nextcloud 35 (openregister dev tarball + feature/flow-full-canvas js built against an npm pack of nc-vue #3642's branch). Step 8 verdict: FlowRunDetail.vue, FlowOverview.vue and flowPage.scss only style /flows/:id/overview and /flow-runs/:uuid, which the full canvas never renders; nothing fights it, nothing removed. Step 12 found four layout faults in layout full, fixed in **nextcloud-vue#3646** (to development, non-draft, 3 new tests, flow jest 416 green): nav toggle covered the title, double zoom controls (canvas + cluster; toasts covered the canvas ones), fit zoomed to 200% and ignored the floating chrome (new steps landed under the inspector), list view started under the heading. Checked fine: add by empty card / after-'+' / search+Enter / keyboard (Tab 8x to a card, Enter), select + inspector (help toggle, folded log, close), Canvas/List switch. Left for the local pass (in #3646 body): phone 390 (heading/actions/path overlap, inspector covers all, toasts squeeze to one char wide), real-mouse drag from the picker, run view (no run on the test install). Stack note: php -S has no pretty URLs, so optionsFrom selects (/apps/openregister/api/v1/...) 404 there; not a bug. Lane still waits on: nc-vue release + pin bump, then openregister#16650 and integriq#5019 READY, then RESULTS.md + done.
- 2026-12-23T10:23:28Z cb-8: all three merged: nextcloud-vue#3641, integriq#5019, openregister#16650. The lane still has: step 9 (OrFlowTriggerWebhook panel, scoped above), step 8 (judge FlowRunDetail/FlowOverview/flowPage.scss in a browser), step 12 (browser walkthrough), then RESULTS.md + done.
