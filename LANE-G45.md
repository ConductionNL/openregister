> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane G45: transition buttons (nextcloud-vue + dossiq) and the KvK package follow-up
Gaps 4 and 5 are merged. Continue from the hand-off below (written by the local agent before the move to the cloud). Local paths map to your own clones under ~/w/; "STATE.md" means log/G45.md on this branch. Cloud boxes have more memory: run whole-tree lint once before each PR.

# Hand-off lane G45 (Dossiq: Buildiq pages, tabs per case type, transition buttons), 30 Nov 2026

Read first: BUILD-BRIEF.md (this branch) (shared rules). Everything below is on GitHub; no local state is needed.

## State per repo

| repo | branch | last commit | state |
|---|---|---|---|
| ConductionNL/nextcloud-vue | `feat/manifest-routes-follow-the-manifest` | merged as be1f0b7e67 (#2581) | DONE, on development |
| ConductionNL/dossiq | `feat/buildiq-pages-get-routes` | merged as 9abd39e1a9 (#7578) | DONE, on development |
| ConductionNL/dossiq | `feat/case-type-picks-its-tabs` | merged as d3ccb74385 (#7579) | DONE, on development |
| ConductionNL/nextcloud-vue | `feat/transition-header-action` | 8f2691a421 (WIP, pushed, no PR) | code + tests done, spec/docs/PR left |

## Done

1. Gap 4 (Buildiq pages get routes). nextcloud-vue #2581: `syncManifestRoutes(router, manifest, options)` adds routes for pages the router lacks; `holdUnmatchedNavigation(router, ready)` holds a catch-all navigation until `ready`, then retries. Dossiq #7578: `src/utils/manifestRoutes.js` `manifestRouteOptions` + `followManifestPages`, wired in `src/main.js` after `loadPersistedOverrides()`; reads the helpers through the `ncVue` namespace, so it is a no-op until a nextcloud-vue release containing #2581 is in Dossiq's lock.
2. Gap 5 (tabs per case type). Dossiq #7579: `caseType.tabs` (fragment `lib/Settings/register.d/91-case-type-tabs.json`, caseType 1.54.0); CaseDetail `tabsFrom: "@context.caseType.tabs"` (nextcloud-vue tabsFrom is already released); the ten stacked tabs in `src/menu-layout.simple.json` got `id` = their first widget id; CaseTypeDetail has a "Case page" card (`case-type-case-page`, data widget: tabs, sideCards, headerActions, primaryAction), overflow tab "Case page" in the simple structure.
   Tab ids: overview, case-files, case-resident-thread (Contact), case-tasks-card, case-email-panel, case-timeline-panel (History), case-parties-card, case-decisions-panel, case-related-cases-card, case-payment-requests (Fees), case-archival-panel, ai-oversight, plus the domain tabs.
3. Transition header action, code (nextcloud-vue `feat/transition-header-action`, 8f2691a421):
   - `src/composables/useLifecycleTransitions.js`: `pickTransitionMove(actions, {to|transition})`, `transitionActionInputs(move, reason, label)`.
   - `src/components/CnActionButtons/CnActionButtons.vue`: type `transition`. It reads `/apps/openregister/api/objects/{id}/available-actions` once per record, hides the action when its move is not offered and disables it with the guard sentence when the move is `blocked`. It opens `CnTransitionInputDialog` when the move's inputs or `reason` ask for something, then POSTs OpenRegister `/transition` (the stage-click path, so it gets the same Dossiq guards: requiredDocument, role, claim-before-acting via the grants check and CaseActionProvider). Afterwards it shows a toast and sends the `cn:page:refresh` event.
   - `src/components/CnDetailPage/CnDetailPage.vue`: prop `transitionActionsFrom` (`recordTransitionActions`, `declaredHeaderActions`), so `quickActionsFrom` / `primaryActionFrom` can name these ids. Only type `transition` is ever built from record data.
   - `src/schemas/app-manifest-v2.schema.json`: `transition` added to the action type enum; `transition`, `to`, `reason` documented on actions; detail key `transitionActionsFrom`.
   - Tests (green): `tests/components/CnActionButtonsTransition.spec.js`, `tests/composables/pickTransitionMove.spec.js`, `tests/components/CnDetailPageTransitionActionsFrom.spec.js` (plus existing `CnDetailPageHeaderRowFromRecord.spec.js` still green).

## Left (in order)

1. nextcloud-vue `feat/transition-header-action`: run `npx eslint src/components/CnActionButtons/CnActionButtons.vue src/components/CnDetailPage/CnDetailPage.vue src/composables/useLifecycleTransitions.js tests/components/CnActionButtonsTransition.spec.js tests/components/CnDetailPageTransitionActionsFrom.spec.js tests/composables/pickTransitionMove.spec.js` (this was OOM-killed locally, so it has NOT passed yet). Then `npm run build:validators` (the schema changed; check whether `src/utils/validateManifestV2.compiled.js` changes and commit it if so), and `npm run check:docs`.
2. Add OpenSpec change `openspec/changes/transition-header-action/` (proposal, tasks, `specs/transition-header-action/spec.md`). The code's `@spec` tags point at these requirement anchors: `#requirement-a-header-action-can-move-the-record-through-its-lifecycle`, `#requirement-a-transition-action-can-ask-for-a-reason`, `#requirement-a-record-can-declare-its-transition-actions`. Template: `openspec/changes/manifest-routes-follow-the-manifest/`. If an export or docs page is needed (no new public export was added, so `check:docs` should already pass), add it.
3. Open the PR `--base development`, merge with `gh pr merge <n> --admin --squash`. Then a nextcloud-vue release is needed (releases come from `main` and `beta` via semantic-release, not from development). Until a release exists, Dossiq cannot use it.
4. Dossiq PR (after or alongside 3): a fragment `lib/Settings/register.d/92-case-type-transition-actions.json` adding `caseType.transitionActions` (array of objects with `id`, `label`, `to`, `transition`, `reason`, `icon`, `successMessage`; caseType 1.55.0). Add `"transitionActionsFrom": "@context.caseType.transitionActions"` to CaseDetail in `src/manifest.json` (beside `tabsFrom`). Add `transitionActions` to the `case-type-case-page` card's `include`, and update `tests/vitest/caseTypePicksItsTabs.spec.js`, which asserts the include list exactly. Add a PHPUnit schema test like `tests/Unit/Settings/CaseTypeTabsTest.php`. Add nl/en l10n for the new schema title and description (`check:schema-l10n --list`), then `node scripts/build-l10n-js.js`. Once a release exists, bump `@conduction/nextcloud-vue` in package.json and package-lock.json. Also check `tests/vitest/caseTypeHeaderActionsSeed.spec.js`: it fails on any `headerActions`/`primaryAction` id the CaseDetail page does not declare. It must accept ids that the same case type declares in `transitionActions`, or the KvK seed goes red.
5. Follow-up (C1 has finished, so this lane owns it): add the transition buttons to the KvK packages through the generator `scripts/packages/handelsregister/` (kvklib.py and friends) in Dossiq, regenerate, keep its validations green, one small PR. Shape per case type (inschrijving eenmanszaak; status ids from `lib/Settings/packages/handelsregister-inschrijving/case-type.json`):
   ```json
   "transitionActions": [
     { "id": "ask-supplement", "label": "Aanvulling vragen", "to": "f0e3a1aa-dca0-588d-a42f-adecb288ecdb", "reason": { "label": "Welke aanvulling is nodig?", "required": true } },
     { "id": "refuse", "label": "Weigeren (Hrb 5)", "to": "c566f475-228d-5e06-9376-777e5d6eab2e", "reason": { "label": "Grond voor weigering", "required": true } },
     { "id": "confirm-registration", "label": "Inschrijving bevestigen", "to": "1e2ed2cd-a705-58ce-8679-ada3e97ca9e1", "icon": "Check" }
   ],
   "headerActions": ["ask-supplement", "refuse"],
   "primaryAction": "confirm-registration",
   "tabs": ["overview", "case-files", "case-tasks-card", "case-timeline-panel"]
   ```
   `to` is the target statusType id. "Aanvulling vragen" exists from two statuses (In behandeling, Beoordeling), and `to` picks whichever move is open. A move into a final status (Geweigerd, Ingeschreven) also asks for the result (`resultTypeId`), because Dossiq's CaseActionList declares that input. Guards come from the flow (Inschrijven: kvkNummer, datumInschrijving, Identiteitsbewijs document; Weigeren: requiredField + requiredDocument), and a blocked move shows disabled with the guard sentence. For DqZaakJaarrekening use the transitions in `packages/handelsregister-mutaties/flows/kvk-deponering-jaarrekening.json`: "Herinnering sturen", "Deponering registreren" (primary), "Signaal aan het OM verzenden". Status and transition ids are deterministic uuid5 values, generated by kvklib. Append a "FOR C1:" style note to log/G45.md only if someone else still needs the shape.
6. Live pass (one per app): Buildiq add-page deep link, tabs per case type, the transition buttons on an eenmanszaak case (blocked state, reason dialog, claim-first refusal).
7. Ledger: one line per merged PR in log/G45.md (done for #2581, #7578, #7579).

## Decisions taken

- Transitions go through OpenRegister's `/transition` (CaseActionProvider then StatusTransitionService::execute) and not Dossiq's `/api/case/{id}/transition`. That is exactly the stage-click path, so both use the same guards, and OpenRegister's grants check (claim before acting) empties `/available-actions` for a reader who may not write. OpenRegister passes `data` through untouched to the provider, which reads `data.comment` as the move's comment.
- When a move is not offered, its button is hidden. When a move is offered but blocked, its button is disabled and shows the reason.
- Record data may define only `transition` actions. Every other action type still comes only from the page.
- Gap 4 lives in nextcloud-vue, and Dossiq uses it through the namespace (no duplicate code). The hold guard stays installed, so a page saved later in the same session also opens.
- The stacked tab ids are set to their first widget id, which keeps deep links and read state stable.

## Gotchas

- Whole-tree `npm run lint` in nextcloud-vue did not finish in 15 minutes. eslint and the full vitest run were OOM-killed (exit 137) on this box. Lint only the changed files, and run vitest on the affected files with `--pool=forks --maxWorkers=2`.
- caseType schema versions: 1.54.0 is taken by tabs (#7579). Use 1.55.0 or higher, and check for parallel fragments first.
- `tests/vitest/caseTypeSideCardsPerTab.spec.js` asserts the exact list of CaseTypeDetail tabs.
- l10n catalogues are sorted case-insensitively. Rebuild with `node scripts/build-l10n-js.js`, and `npm run test:l10n` must stay OK.
- The diff check needs the hydra script: `git -C <hydra clone> show origin/main:scripts/diff-check.py > /tmp/diff-check.py; python3 -I /tmp/diff-check.py --base origin/development .`

## Commands

```bash
git clone -b feat/transition-header-action https://github.com/ConductionNL/nextcloud-vue && cd nextcloud-vue && npm ci --ignore-scripts
npx jest tests/components/CnActionButtonsTransition.spec.js tests/composables/pickTransitionMove.spec.js tests/components/CnDetailPageTransitionActionsFrom.spec.js tests/components/CnDetailPageHeaderRowFromRecord.spec.js
gh pr create --base development ...; gh pr merge <n> --admin --squash
git clone -b development https://github.com/ConductionNL/dossiq && cd dossiq && npm ci --ignore-scripts && composer install --ignore-platform-req=php-64bit
vendor/bin/phpunit -c phpunit-unit.xml --no-coverage tests/Unit/Settings/
npx vitest run tests/vitest/caseTypePicksItsTabs.spec.js tests/vitest/caseTypeHeaderActions.spec.js tests/vitest/caseTypeHeaderActionsSeed.spec.js
```

## CORRECTION (coordinator, 30 Nov 12:20 UTC): nextcloud-vue PRs go to MAIN
nextcloud-vue develops and releases on `main`; its `development` is 255 commits behind and never released. Any
nextcloud-vue branch of this lane that was cut from development: make a NEW branch from origin/main, cherry-pick your
feature commits onto it (not the development merges), resolve, re-run the touched tests and lint there, PR with
`--base main`. Close the old development-based PR with a comment pointing at the new one. Apps (dossiq etc.) stay on development.
- Specifically: nextcloud-vue #2581 (syncManifestRoutes/holdUnmatchedNavigation) was merged into development and therefore never released. Re-land its commit(s) on main in a new PR first (dossiq #7578 depends on it), then do the transition-header-action branch from main.
